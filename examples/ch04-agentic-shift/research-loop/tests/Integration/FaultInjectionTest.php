<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Integration;

use AgenticAi\Ch04\ResearchLoop\Anthropic\OfflineClient;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Tests\Ch04\ResearchLoop\Support\FaultClient;
use AgenticAi\Tests\Ch04\ResearchLoop\Support\FaultSchedule;
use AgenticAi\Tests\Ch04\ResearchLoop\TempDir;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../TempDir.php';
require_once __DIR__ . '/../Support/FaultClient.php';

/**
 * Fault injection: one scheduled fault on the first model call, then `ok`.
 * Each test pins what the loop does today, not what it should do.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) a test that wires up the example's whole
 * object graph exceeds a *production* coupling budget by construction; the
 * limit is enforced without exception on src/ and bin/.
 */
final class FaultInjectionTest extends TestCase
{
    private const string THREAD = 't-fault';

    private TempDir $temp;

    private string $dir;

    private CheckpointStore $store;

    private RecordedTrace $trace;

    protected function setUp(): void
    {
        $this->temp = new TempDir();
        $this->dir = $this->temp->make(self::class . $this->name());
        $this->store = new CheckpointStore($this->dir);
        $this->trace = new RecordedTrace();
    }

    protected function tearDown(): void
    {
        $this->temp->remove($this->dir);
    }

    public function testAFailedProviderCallReachesTheCallerAndNothingIsSaved(): void
    {
        $client = new FaultClient(['call_error']);

        $error = $this->failureOf($client);

        self::assertInstanceOf(InternalServerException::class, $error);
        self::assertSame(1, $client->callCount());
        self::assertFileDoesNotExist($this->store->path(self::THREAD));
    }

    public function testATimeoutReachesTheCallerAndIsNotRetried(): void
    {
        $client = new FaultClient(['timeout']);

        $error = $this->failureOf($client);

        self::assertInstanceOf(APITimeoutException::class, $error);
        self::assertSame(1, $client->callCount());
    }

    public function testARateLimitReachesTheCallerWithItsRetryDelayAndIsNotRetried(): void
    {
        $client = new FaultClient(['rate_limit']);

        $error = $this->failureOf($client);

        self::assertInstanceOf(RateLimitException::class, $error);
        self::assertSame(429, $error->status);
        self::assertSame('1', $error->response?->getHeaderLine('retry-after'));
        self::assertSame(1, $client->callCount());
    }

    public function testAReplyCutOffByTheTokenLimitIsReturnedAsTheFinalAnswer(): void
    {
        $client = new FaultClient(['truncated']);

        $answer = $this->answerFrom($client);

        self::assertStringStartsWith($answer, OfflineClient::ANSWER);
        self::assertNotSame(OfflineClient::ANSWER, $answer);
        self::assertSame(1, $client->callCount());
    }

    public function testAReplyWithNoUsableContentBlockEndsTheRunWithAnEmptyAnswer(): void
    {
        $client = new FaultClient(['invalid_json']);

        self::assertSame('', $this->answerFrom($client));
        self::assertSame(1, $client->callCount());
    }

    public function testAToolCallWithAWronglyTypedQueryIsRefusedAndTheErrorReachesTheCaller(): void
    {
        $client = new FaultClient(['wrong_shape']);

        $error = $this->failureOf($client);

        self::assertInstanceOf(InvalidToolInputException::class, $error);
        self::assertSame(1, $client->callCount());
    }

    public function testAnEmptyReplyEndsTheRunWithAnEmptyAnswerThatIsSavedAndReplayed(): void
    {
        $client = new FaultClient(['empty']);

        self::assertSame('', $this->answerFrom($client));
        self::assertSame('', $this->answerFrom($client), 'the saved empty answer is replayed');
        self::assertSame(1, $client->callCount(), 'the replay does not call the model');
        self::assertTrue($this->trace->hasTag('CACHED'));
    }

    public function testANoisyReplyIsReturnedVerbatimWithItsProseAndCodeFence(): void
    {
        $client = new FaultClient(['noisy']);

        $answer = $this->answerFrom($client);

        self::assertStringContainsString(OfflineClient::ANSWER, $answer);
        self::assertStringStartsWith('Sure, here is the answer:', $answer);
        self::assertStringContainsString('```', $answer);
    }

    public function testAFailureOnALaterCallKeepsTheEarlierStepsAndARerunResumesFromThem(): void
    {
        $failing = new FaultClient(['ok', 'call_error']);

        $error = $this->failureOf($failing);

        self::assertInstanceOf(InternalServerException::class, $error);
        self::assertSame(1, $this->store->load(self::THREAD)->iter());

        $answer = $this->answerFrom(new FaultClient([]));

        self::assertSame(OfflineClient::ANSWER, $answer);
        self::assertTrue($this->trace->hasTag('RESUME'));
    }

    public function testASeedGivesTheSameScheduleEveryTime(): void
    {
        $first = FaultSchedule::seeded(7, 40, 0.3);

        self::assertSame($first, FaultSchedule::seeded(7, 40, 0.3));
        self::assertNotSame($first, FaultSchedule::seeded(8, 40, 0.3));
        self::assertSame(
            ['ok', 'noisy', 'invalid_json', 'ok', 'ok', 'truncated', 'ok', 'timeout', 'empty', 'noisy'],
            FaultSchedule::seeded(1, 10, 0.5),
        );
    }

    private function answerFrom(FaultClient $client): string
    {
        return $this->loop($client)->run(self::THREAD, 'A question', new LoopConfig());
    }

    private function failureOf(FaultClient $client): \Throwable
    {
        try {
            $this->answerFrom($client);
        } catch (\Throwable $error) {
            return $error;
        }

        self::fail('the loop returned an answer; an error was expected');
    }

    private function loop(FaultClient $client): Loop
    {
        return new Loop($client, $this->store, new WebSearchTool(latencyMicroseconds: 0), $this->trace);
    }
}
