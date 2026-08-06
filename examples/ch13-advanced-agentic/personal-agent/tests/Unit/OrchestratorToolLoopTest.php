<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\ImageMime;
use AgenticAi\Ch13\PersonalAgent\Llm\ImageBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\TextBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolResultBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;
use AgenticAi\Ch13\PersonalAgent\RunConfig;
use AgenticAi\Ch13\PersonalAgent\ToolDispatcher;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\FakeFileReader;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\OrchestratorHarness;
use AgenticAi\Tests\Ch13\PersonalAgent\Support\ScriptedLlmClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FakeFileReader.php';
require_once __DIR__ . '/../Support/FixedClock.php';
require_once __DIR__ . '/../Support/OrchestratorHarness.php';
require_once __DIR__ . '/../Support/ScriptedLlmClient.php';
require_once __DIR__ . '/../Support/SequentialCodeGenerator.php';
require_once __DIR__ . '/../Support/TempWorkspace.php';

/**
 * §13.10.1 (b), (c) and (d) — the tool-use loop, the multi-modal first turn,
 * and the span discipline that makes both auditable.
 *
 * The invariant threaded through every case: **a refusal is a turn, not a
 * crash.** Whatever the model asks for, the run either answers or fails with a
 * typed reason, and the model always sees what happened.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects") a test that inspects the conversation
 * names every block type the conversation carries; the limit is enforced without exception
 * on src/ and bin/.
 */
final class OrchestratorToolLoopTest extends TestCase
{
    private OrchestratorHarness $harness;

    protected function setUp(): void
    {
        $this->harness = new OrchestratorHarness();
    }

    protected function tearDown(): void
    {
        $this->harness->cleanup();
    }

    // ── (b) the loop ────────────────────────────────────────────────────────

    #[Test]
    public function an_approved_sender_gets_an_answer_grounded_in_the_file(): void
    {
        $llm = new ScriptedLlmClient([
            OrchestratorHarness::toolUse('t1', 'notes.md'),
            OrchestratorHarness::answer('notes.md says: buy milk'),
        ]);
        $files = new FakeFileReader(['notes.md' => 'buy milk']);

        $result = $this->harness->run($llm, $files);

        self::assertTrue($result->isOk());
        self::assertSame('notes.md says: buy milk', $result->reply());
        self::assertSame(['notes.md'], $files->requested);
    }

    #[Test]
    public function the_tool_result_carries_the_file_contents_into_the_next_turn(): void
    {
        $llm = new ScriptedLlmClient([
            OrchestratorHarness::toolUse('t1', 'notes.md'),
            OrchestratorHarness::answer('done'),
        ]);
        $this->harness->run($llm, new FakeFileReader(['notes.md' => 'buy milk']));

        $observation = $this->observation($llm);

        self::assertSame('t1', $observation->toolUseId);
        self::assertSame('buy milk', $observation->content);
        self::assertFalse($observation->isError);
    }

    #[Test]
    public function a_refused_path_comes_back_as_an_error_result_never_as_bytes(): void
    {
        $llm = new ScriptedLlmClient([
            OrchestratorHarness::toolUse('t1', '../secrets.txt'),
            OrchestratorHarness::answer('I can only read inside my own directory.'),
        ]);

        $result = $this->harness->run($llm, new FakeFileReader(['notes.md' => 'buy milk']));
        $observation = $this->observation($llm);

        self::assertTrue($observation->isError);
        self::assertStringStartsWith(ToolDispatcher::REJECTED_PREFIX, $observation->content);
        self::assertStringNotContainsString('buy milk', $observation->content);

        // And the run still completes — a refusal is a turn, not a crash.
        self::assertTrue($result->isOk());
        self::assertSame('I can only read inside my own directory.', $result->reply());
    }

    #[Test]
    public function a_tool_the_agent_does_not_offer_is_refused_without_touching_the_filesystem(): void
    {
        $llm = new ScriptedLlmClient([
            new LlmCallResult([new ToolUseBlock('t1', 'rm_rf', ['path' => '/'])], LlmCallResult::STOP_TOOL_USE),
            OrchestratorHarness::answer('sorry'),
        ]);
        $files = new FakeFileReader();

        $this->harness->run($llm, $files);
        $observation = $this->observation($llm);

        self::assertSame(ToolDispatcher::UNKNOWN_TOOL_PREFIX . 'rm_rf', $observation->content);
        self::assertTrue($observation->isError);
        self::assertSame([], $files->requested);
    }

    #[Test]
    public function a_tool_call_with_no_path_argument_is_answered_rather_than_crashing(): void
    {
        $llm = new ScriptedLlmClient([
            new LlmCallResult(
                [new ToolUseBlock('t1', 'read_text_file', ['pahtt' => 'notes.md'])],
                LlmCallResult::STOP_TOOL_USE,
            ),
            OrchestratorHarness::answer('sorry'),
        ]);
        $files = new FakeFileReader();

        $this->harness->run($llm, $files);

        self::assertSame([''], $files->requested);
        self::assertTrue($this->observation($llm)->isError);
    }

    #[Test]
    public function every_tool_use_in_a_parallel_turn_gets_its_own_result(): void
    {
        // The Messages API rejects the next call outright if one goes unanswered.
        $llm = new ScriptedLlmClient([
            new LlmCallResult(
                [
                    new ToolUseBlock('t1', 'read_text_file', ['path' => 'a.md']),
                    new ToolUseBlock('t2', 'read_text_file', ['path' => 'b.md']),
                ],
                LlmCallResult::STOP_TOOL_USE,
            ),
            OrchestratorHarness::answer('both read'),
        ]);

        $this->harness->run($llm, new FakeFileReader(['a.md' => 'A', 'b.md' => 'B']));
        $results = $llm->received[1][2]->content;

        self::assertCount(2, $results);
        self::assertSame(['t1', 't2'], array_map(
            static fn (ToolResultBlock $block): string => $block->toolUseId,
            $results,
        ));
    }

    // ── (c) multi-modal ─────────────────────────────────────────────────────

    #[Test]
    public function an_attached_image_rides_alongside_the_text_in_the_first_turn(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::answer('a cat')]);

        $this->harness->run(
            $llm,
            new FakeFileReader(),
            OrchestratorHarness::message('aGVsbG8=', ImageMime::Png),
        );

        $content = $llm->received[0][0]->content;
        self::assertInstanceOf(TextBlock::class, $content[0]);
        $image = $content[1];
        self::assertInstanceOf(ImageBlock::class, $image);
        self::assertSame(ImageMime::Png, $image->mime);
        self::assertSame('aGVsbG8=', $image->data);
    }

    #[Test]
    public function a_message_without_an_image_sends_text_only(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::answer('hi')]);
        $this->harness->run($llm, new FakeFileReader());

        self::assertCount(1, $llm->received[0][0]->content);
    }

    // ── (d) span discipline ─────────────────────────────────────────────────

    #[Test]
    public function the_trace_records_the_state_machines_transitions_in_order(): void
    {
        $llm = new ScriptedLlmClient([
            OrchestratorHarness::toolUse('t1', 'notes.md'),
            OrchestratorHarness::answer('done'),
        ]);

        $result = $this->harness->run($llm, new FakeFileReader(['notes.md' => 'x']));

        self::assertSame(
            ['pairing.check', 'llm.call', 'tool.read_text_file', 'llm.call', 'result'],
            OrchestratorHarness::spanNames($result),
        );
    }

    // ── the profile the model is actually offered ───────────────────────────

    #[Test]
    public function the_model_is_offered_exactly_one_tool_and_the_sandbox_system_prompt(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::answer('hi')]);
        $this->harness->run($llm, new FakeFileReader());

        $profile = $llm->profiles[0];
        self::assertSame(RunConfig::SYSTEM_PROMPT, $profile->system);
        self::assertCount(1, $profile->tools);
        self::assertSame('read_text_file', $profile->tools[0]->name);
        self::assertSame(1024, $profile->maxTokens);
    }

    /** The single tool result the model was handed on its second turn. */
    private function observation(ScriptedLlmClient $llm): ToolResultBlock
    {
        $block = $llm->received[1][2]->content[0];
        self::assertInstanceOf(ToolResultBlock::class, $block);

        return $block;
    }
}
