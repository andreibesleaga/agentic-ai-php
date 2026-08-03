<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Anthropic\CannedMessages;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ScriptedClient;
use AgenticAi\Ch04\ResearchLoop\Checkpoint;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * Port of the `runLoop — checkpoint resume` block in `tests/loop.test.ts`:
 * write, kill, resume. The invariant that matters is that a finished session
 * replays without ever calling the model again.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class LoopResumeTest extends TestCase
{
    private TempDir $temp;

    private string $dir;

    private CheckpointStore $store;

    private CannedMessages $canned;

    private RecordedTrace $trace;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(static::class . $this->name());
        $this->store = new CheckpointStore($this->dir);
        $this->canned = new CannedMessages();
        $this->trace = new RecordedTrace();
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
    }

    public function testItResumesWithoutReplayingEarlierMessages(): void
    {
        $this->store->save(new Checkpoint('t-resume', [
            ['role' => 'user', 'content' => 'Original question'],
            ['role' => 'assistant', 'content' => [
                ['type' => 'tool_use', 'id' => 'tu_old', 'name' => 'web_search', 'input' => ['query' => 'prior search']],
            ]],
            ['role' => 'user', 'content' => [
                ['type' => 'tool_result', 'tool_use_id' => 'tu_old', 'content' => 'prior result'],
            ]],
        ], 1));

        $client = new ScriptedClient([$this->canned->text('Resumed answer.')]);
        $answer = $this->loop($client)->run('t-resume', 'Original question', new LoopConfig());

        self::assertSame('Resumed answer.', $answer);
        self::assertSame(1, $client->callCount(), 'resumed, not replayed');

        // The key invariant: the goal is not pushed a second time.
        $sent = $client->calls()[0]->messages;
        self::assertSame(['role' => 'user', 'content' => 'Original question'], $sent[0]);
        self::assertCount(1, array_filter(
            $sent,
            static fn (array $m): bool => $m['role'] === 'user' && $m['content'] === 'Original question',
        ));
    }

    public function testItReturnsTheCachedAnswerWhenTheSessionAlreadyEnded(): void
    {
        $this->store->save(new Checkpoint('t-cached', [
            ['role' => 'user', 'content' => 'Original question'],
            ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Cached answer text.']]],
        ], 0));

        // An empty script: any model call at all would throw.
        $client = new ScriptedClient([]);
        $answer = $this->loop($client)->run('t-cached', 'Original question', new LoopConfig());

        self::assertSame('Cached answer text.', $answer);
        self::assertSame(0, $client->callCount());
        self::assertTrue($this->trace->hasTag('CACHED'));
    }

    public function testItContinuesWhenTheCheckpointEndsWithAPendingToolUse(): void
    {
        $this->store->save(new Checkpoint('t-pending', [
            ['role' => 'user', 'content' => 'Question'],
            ['role' => 'assistant', 'content' => [
                ['type' => 'tool_use', 'id' => 'tu_p', 'name' => 'web_search', 'input' => ['query' => 'query here']],
            ]],
            ['role' => 'user', 'content' => [
                ['type' => 'tool_result', 'tool_use_id' => 'tu_p', 'content' => 'some result'],
            ]],
        ], 1));

        $client = new ScriptedClient([$this->canned->text('Continued answer.')]);
        $answer = $this->loop($client)->run('t-pending', 'Question', new LoopConfig());

        self::assertSame('Continued answer.', $answer);
        self::assertSame(1, $client->callCount());
    }

    public function testItDoesNotPushTheUserGoalAgainWhenResuming(): void
    {
        $this->store->save(new Checkpoint('t-no-double-push', [
            ['role' => 'user', 'content' => 'Already there'],
        ], 0));

        $this->loop(new ScriptedClient([$this->canned->text('OK')]))
            ->run('t-no-double-push', 'Already there', new LoopConfig());

        $userMessages = array_filter(
            $this->store->load('t-no-double-push')->messages(),
            static fn (array $m): bool => $m['role'] === 'user',
        );

        self::assertCount(1, $userMessages);
        self::assertTrue($this->trace->hasTag('RESUME'));
    }

    /** @param ScriptedClient $client */
    private function loop(ScriptedClient $client): Loop
    {
        return new Loop($client, $this->store, new WebSearchTool(latencyMicroseconds: 0), $this->trace);
    }
}
