<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Anthropic\CannedMessages;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageResponse;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ScriptedClient;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * Golden paths from `tests/loop.test.ts`: answer on the first turn, one
 * search then answer, and multiple searches (sequential and parallel).
 *
 * No API key required — the client is a {@see ScriptedClient} primed with
 * canned turns, the PHP twin of the TypeScript `mockClient([...])`.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class LoopGoldenPathTest extends TestCase
{
    private TempDir $temp;

    private string $dir;

    private CheckpointStore $store;

    private CannedMessages $canned;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(static::class . $this->name());
        $this->store = new CheckpointStore($this->dir);
        $this->canned = new CannedMessages();
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
    }

    public function testItReturnsTheAnswerWhenTheModelAnswersOnTheFirstTurn(): void
    {
        $answer = $this->loop([$this->canned->text('The answer is 42.')])
            ->run('t-immediate', 'What is 6 x 7?', new LoopConfig());

        self::assertSame('The answer is 42.', $answer);
    }

    public function testItCreatesACheckpointFileAfterAnswering(): void
    {
        $this->loop([$this->canned->text('Done.')])->run('t-ck-created', 'Hello', new LoopConfig());

        self::assertNotSame([], $this->store->load('t-ck-created')->messages());
    }

    public function testItLeavesIterAtZeroWhenNoToolCallWasMade(): void
    {
        $this->loop([$this->canned->text('No search needed.')])->run('t-iter-zero', 'Simple?', new LoopConfig());

        self::assertSame(0, $this->store->load('t-iter-zero')->iter());
    }

    public function testItReturnsTheFinalAnswerAfterOneSearch(): void
    {
        $answer = $this->loop([
            $this->canned->toolUse('tu_1', ['query' => 'EU AI Act GPAI timeline']),
            $this->canned->text('The enforcement starts in August 2025.'),
        ])->run('t-one-tool', 'EU AI Act?', new LoopConfig());

        self::assertStringContainsString('August 2025', $answer);
    }

    public function testItIncrementsIterToOneAfterOneToolCall(): void
    {
        $this->loop([
            $this->canned->toolUse('tu_2', ['query' => 'some query']),
            $this->canned->text('Answer after search.'),
        ])->run('t-iter-one', 'Question', new LoopConfig());

        self::assertSame(1, $this->store->load('t-iter-one')->iter());
    }

    public function testItAppendsToolResultsInTheAnthropicFormat(): void
    {
        $this->loop([
            $this->canned->toolUse('tu_3', ['query' => 'test query here']),
            $this->canned->text('Done.'),
        ])->run('t-msg-format', 'Anything', new LoopConfig());

        $results = $this->toolResultBlocks($this->store->load('t-msg-format')->messages());

        self::assertCount(1, $results);
        self::assertSame('tu_3', $results[0]['tool_use_id']);
    }

    public function testItHandlesTwoSequentialSearchesBeforeAnswering(): void
    {
        $answer = $this->loop([
            $this->canned->toolUse('tu_a', ['query' => 'first search query']),
            $this->canned->toolUse('tu_b', ['query' => 'second search query']),
            $this->canned->text('Synthesized answer.'),
        ])->run('t-two-tools', 'Complex question', new LoopConfig());

        self::assertSame('Synthesized answer.', $answer);
        self::assertSame(2, $this->store->load('t-two-tools')->iter());
    }

    public function testItHandlesTwoToolUseBlocksInASingleTurn(): void
    {
        // The real model can return several tool_use blocks in one turn; each
        // must receive its own tool_result inside the SAME user message.
        $answer = $this->loop([
            $this->canned->parallelToolUse('tu_p1', 'tu_p2', 'parallel query one', 'parallel query two'),
            $this->canned->text('Combined answer from both searches.'),
        ])->run('t-parallel', 'Multi-part question', new LoopConfig());

        $checkpoint = $this->store->load('t-parallel');

        self::assertSame('Combined answer from both searches.', $answer);
        self::assertSame(1, $checkpoint->iter(), 'one iteration consumed both tool calls');
        self::assertCount(2, $this->toolResultBlocks($checkpoint->messages()));
    }

    /** @param list<MessageResponse> $script */
    private function loop(array $script): Loop
    {
        return new Loop(
            new ScriptedClient($script),
            $this->store,
            new WebSearchTool(latencyMicroseconds: 0),
            new RecordedTrace(),
        );
    }

    /**
     * @param  list<array{role: string, content: string|list<array<string, mixed>>}> $messages
     * @return list<array<string, mixed>>
     */
    private function toolResultBlocks(array $messages): array
    {
        $results = [];
        foreach ($messages as $message) {
            if ($message['role'] !== 'user' || is_string($message['content'])) {
                continue;
            }
            foreach ($message['content'] as $block) {
                if (($block['type'] ?? null) === 'tool_result') {
                    $results[] = $block;
                }
            }
        }

        return $results;
    }
}
