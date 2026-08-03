<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\Anthropic\CannedMessages;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageResponse;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ScriptedClient;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';

/**
 * The two guard rails from `tests/loop.test.ts` — the iteration ceiling and the
 * ACI boundary — plus message accumulation.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class LoopLimitsTest extends TestCase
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

    public function testItStopsAtTheCeilingAndReturnsABestEffortAnswer(): void
    {
        $answer = $this->loop($this->ceilingScript('Best effort answer given limited iterations.'))
            ->run('t-ceiling', 'Hard question', new LoopConfig());

        self::assertSame('Best effort answer given limited iterations.', $answer);
        self::assertTrue($this->trace->hasTag('CEILING'));
    }

    public function testItPersistsIterAtTheCeilingValue(): void
    {
        $this->loop($this->ceilingScript('Best effort.'))->run('t-ceiling-iter', 'Question', new LoopConfig());

        self::assertSame(LoopConfig::MAX_ITER, $this->store->load('t-ceiling-iter')->iter());
    }

    public function testTheCeilingTurnIsSentWithoutTools(): void
    {
        $client = new ScriptedClient($this->ceilingScript('Best effort.'));
        $this->loop($client)->run('t-ceiling-tools', 'Question', new LoopConfig());

        $calls = $client->calls();

        self::assertNotSame([], $calls[0]->tools, 'the loop turns offer the tool');
        self::assertSame([], $calls[count($calls) - 1]->tools, 'the ceiling turn does not');
        self::assertSame(Loop::CEILING_PROMPT, $calls[count($calls) - 1]->messages[count($calls[count($calls) - 1]->messages) - 1]['content']);
    }

    public function testItRefusesAToolCallWithATooShortQuery(): void
    {
        $this->expectException(InvalidToolInputException::class);

        $this->loop([$this->canned->toolUse('tu_bad', ['query' => 'ab'])])
            ->run('t-aci-short', 'Some question', new LoopConfig());
    }

    public function testItRefusesAToolCallWithNoQueryField(): void
    {
        $this->expectException(InvalidToolInputException::class);

        $this->loop([$this->canned->toolUse('tu_no_query', [])])
            ->run('t-aci-missing', 'Question', new LoopConfig());
    }

    public function testItStartsTheTranscriptWithTheUserGoal(): void
    {
        $this->loop([$this->canned->text('Hi')])->run('t-start-msg', 'The question', new LoopConfig());

        self::assertSame(
            ['role' => 'user', 'content' => 'The question'],
            $this->store->load('t-start-msg')->messages()[0],
        );
    }

    public function testTheFinalMessageIsFromTheAssistant(): void
    {
        $this->loop([$this->canned->text('Final answer')])->run('t-last-msg', 'Anything', new LoopConfig());

        $messages = $this->store->load('t-last-msg')->messages();

        self::assertSame('assistant', $messages[count($messages) - 1]['role']);
    }

    public function testTheRequestCarriesTheTypeScriptModelAndTokenBudget(): void
    {
        $client = new ScriptedClient([$this->canned->text('ok')]);
        $this->loop($client)->run('t-request-shape', 'Anything', new LoopConfig());

        $payload = $client->calls()[0]->toArray();

        self::assertSame('claude-sonnet-4-6', $payload['model']);
        self::assertSame(1024, $payload['max_tokens']);
        self::assertSame('web_search', $client->calls()[0]->tools[0]['name']);
    }

    /**
     * MAX_ITER tool turns, then one best-effort answer.
     *
     * @return list<MessageResponse>
     */
    private function ceilingScript(string $finalAnswer): array
    {
        $script = [];
        for ($i = 0; $i < LoopConfig::MAX_ITER; $i++) {
            $script[] = $this->canned->toolUse("tu_ceil_{$i}", ['query' => "search query {$i}"]);
        }
        $script[] = $this->canned->text($finalAnswer);

        return $script;
    }

    /** @param list<MessageResponse>|ScriptedClient $script */
    private function loop(array|ScriptedClient $script): Loop
    {
        $client = $script instanceof ScriptedClient ? $script : new ScriptedClient($script);

        return new Loop($client, $this->store, new WebSearchTool(latencyMicroseconds: 0), $this->trace);
    }
}
