<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\FailureReason;
use AgenticAi\Ch13\PersonalAgent\PairingGate;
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
 * §13.10.1 (a) — the pairing gate, which is the first thing that happens to any
 * message and the cheapest.
 *
 * "Zero LLM calls" is asserted here rather than inferred, which is the whole
 * reason the collaborators are stand-ins: a stranger who finds the bot must not
 * be able to spend the operator's money.
 */
final class OrchestratorPairingTest extends TestCase
{
    private OrchestratorHarness $harness;

    protected function setUp(): void
    {
        $this->harness = new OrchestratorHarness(approved: false);
    }

    protected function tearDown(): void
    {
        $this->harness->cleanup();
    }

    #[Test]
    public function an_unapproved_sender_is_refused_before_any_model_or_file_call(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::answer('should never be reached')]);
        $files = new FakeFileReader(['notes.md' => 'secret']);

        $result = $this->harness->run($llm, $files);

        self::assertFalse($result->isOk());
        self::assertSame(FailureReason::PairingRequired, $result->reason);
        self::assertStringContainsString('Pairing required', (string) $result->detail);
        self::assertSame(0, $llm->calls(), 'no tokens are spent on an unapproved sender');
        self::assertSame([], $files->requested, 'and nothing is read on their behalf');
    }

    #[Test]
    public function the_refusal_tells_the_operator_exactly_how_to_approve(): void
    {
        $result = $this->harness->run(
            new ScriptedLlmClient([OrchestratorHarness::answer('x')]),
            new FakeFileReader(),
        );

        self::assertStringContainsString(
            PairingGate::PAIR_CLI . ' approve telegram user-1',
            (string) $result->detail,
        );
        self::assertStringContainsString(
            PairingGate::PAIR_CLI . ' approve-code CODE01',
            (string) $result->detail,
        );
    }

    #[Test]
    public function the_reply_a_channel_prints_names_the_reason_and_the_detail(): void
    {
        $result = $this->harness->run(
            new ScriptedLlmClient([OrchestratorHarness::answer('x')]),
            new FakeFileReader(),
        );

        self::assertStringStartsWith('Sorry — pairing_required. Pairing required.', $result->reply());
    }

    #[Test]
    public function a_refused_run_still_carries_its_trace(): void
    {
        $result = $this->harness->run(
            new ScriptedLlmClient([OrchestratorHarness::answer('x')]),
            new FakeFileReader(),
        );

        self::assertSame(['pairing.check', 'pairing.request'], OrchestratorHarness::spanNames($result));
    }

    #[Test]
    public function asking_twice_hands_back_the_same_code_rather_than_minting_another(): void
    {
        $llm = new ScriptedLlmClient([OrchestratorHarness::answer('x')]);

        $first = $this->harness->run($llm, new FakeFileReader());
        $second = $this->harness->run($llm, new FakeFileReader());

        self::assertSame($first->detail, $second->detail);
    }
}
