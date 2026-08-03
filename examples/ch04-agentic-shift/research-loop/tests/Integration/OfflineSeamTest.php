<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Integration;

use AgenticAi\Ch04\ResearchLoop\Anthropic\CannedMessages;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ClientFactory;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageRequest;
use AgenticAi\Ch04\ResearchLoop\Anthropic\MessageResponse;
use AgenticAi\Ch04\ResearchLoop\Anthropic\OfflineClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\SafeClient;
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
 * The three-arm LLM seam:
 *   key absent            -> deterministic offline trace
 *   key present, call ok  -> the real client
 *   key present, call dies-> the SAME deterministic trace, never a crash
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class OfflineSeamTest extends TestCase
{
    private TempDir $temp;

    private string $dir;

    private ?string $previousKey = null;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(static::class . $this->name());
        $existing = getenv(ClientFactory::API_KEY_VAR);
        $this->previousKey = $existing === false ? null : $existing;
        putenv(ClientFactory::API_KEY_VAR);
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
        if ($this->previousKey === null) {
            putenv(ClientFactory::API_KEY_VAR);

            return;
        }
        putenv(ClientFactory::API_KEY_VAR . '=' . $this->previousKey);
    }

    public function testTheFactoryPicksTheOfflineClientWithoutAKey(): void
    {
        $client = (new ClientFactory())->make();

        self::assertInstanceOf(OfflineClient::class, $client);
        self::assertFalse($client->isLive());
    }

    public function testTheFactoryPicksTheSafeClientWhenAKeyIsSet(): void
    {
        putenv(ClientFactory::API_KEY_VAR . '=sk-ant-test');

        $client = (new ClientFactory())->make();

        self::assertInstanceOf(SafeClient::class, $client);
        self::assertTrue($client->isLive());
    }

    public function testTheOfflineClientAsksForOneSearchThenAnswers(): void
    {
        $client = new OfflineClient();
        $tools = [(new WebSearchTool())->definition()];

        $first = $client->create(new MessageRequest('m', 1, [], $tools));
        $second = $client->create(new MessageRequest('m', 1, [], $tools));

        self::assertTrue($first->isToolUse());
        self::assertSame(OfflineClient::QUERY, $first->content->toolUses()[0]->input['query']);
        self::assertSame(OfflineClient::ANSWER, $second->content->text());
    }

    public function testTheOfflineClientAnswersDirectlyWhenNoToolsAreOffered(): void
    {
        $response = (new OfflineClient())->create(new MessageRequest('m', 1, []));

        self::assertSame(OfflineClient::ANSWER, $response->content->text());
        self::assertFalse($response->isToolUse());
    }

    public function testTheOfflineClientDrivesTheWholeLoopToAnAnswer(): void
    {
        $trace = new RecordedTrace();
        $loop = new Loop(
            new OfflineClient(),
            new CheckpointStore($this->dir),
            new WebSearchTool(latencyMicroseconds: 0),
            $trace,
        );

        $answer = $loop->run('offline-e2e', 'What is the EU AI Act timeline?', new LoopConfig());

        self::assertSame(OfflineClient::ANSWER, $answer);
        self::assertSame(['USER', 'THOUGHT', 'OBSERVE', 'ANSWER'], $trace->tags());
    }

    public function testTheSafeClientReturnsTheLiveAnswerWhenTheCallSucceeds(): void
    {
        $live = new ScriptedClient([$this->response('live answer')]);
        $safe = new SafeClient($live, new OfflineClient());

        self::assertSame('live answer', $safe->create(new MessageRequest('m', 1, []))->content->text());
    }

    public function testTheSafeClientFallsBackToTheSameDeterministicOutputWhenTheCallThrows(): void
    {
        // An empty script throws on the first call — a stand-in for an expired
        // key, a proxy, or a dropped connection.
        $safe = new SafeClient(new ScriptedClient([]), new OfflineClient());

        $response = $safe->create(new MessageRequest('m', 1, []));

        self::assertSame(OfflineClient::ANSWER, $response->content->text());
    }

    public function testAFailingLiveClientStillCompletesTheWholeLoop(): void
    {
        $loop = new Loop(
            new SafeClient(new ScriptedClient([]), new OfflineClient()),
            new CheckpointStore($this->dir),
            new WebSearchTool(latencyMicroseconds: 0),
            new RecordedTrace(),
        );

        self::assertSame(OfflineClient::ANSWER, $loop->run('safe-e2e', 'Anything', new LoopConfig()));
    }

    private function response(string $text): MessageResponse
    {
        return (new CannedMessages())->text($text);
    }
}
