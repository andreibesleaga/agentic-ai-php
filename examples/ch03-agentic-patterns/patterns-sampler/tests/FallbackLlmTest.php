<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch03\PatternsSampler;

use AgenticAi\Ch03\PatternsSampler\FallbackLlm;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\MockLlm;
use PHPUnit\Framework\TestCase;

/**
 * Arm 3 of the offline-fallback seam: a key is present but the live call
 * fails. The demo continues from its own script, aligned with the calls
 * already answered live, and says so once on the log stream.
 */
final class FallbackLlmTest extends TestCase
{
    /**
     * A stand-in live client that answers `$successes` calls, then throws: a
     * drained {@see MockLlm} raises a RuntimeException, like a dropped connection.
     */
    private function failingAfter(int $successes): Llm
    {
        return new MockLlm(array_slice(['live-1', 'live-2', 'live-3'], 0, $successes));
    }

    /** @return resource */
    private static function memoryLog()
    {
        $log = fopen('php://memory', 'w+');
        self::assertIsResource($log);

        return $log;
    }

    private static function logText(mixed $log): string
    {
        self::assertIsResource($log);
        rewind($log);

        return (string) stream_get_contents($log);
    }

    public function testAFailureOnTheFirstCallAnswersTheWholeRunFromTheScript(): void
    {
        $log = self::memoryLog();
        $llm = new FallbackLlm($this->failingAfter(0), ['s1', 's2'], $log);

        self::assertTrue($llm->isLive());
        self::assertSame('s1', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertSame('s2', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertFalse($llm->isLive());
        self::assertSame("live call failed (RuntimeException); continuing offline\n", self::logText($log));
    }

    public function testAFailureMidRunContinuesFromTheMatchingScriptEntry(): void
    {
        $log = self::memoryLog();
        $llm = new FallbackLlm($this->failingAfter(1), ['s1', 's2', 's3'], $log);

        self::assertSame('live-1', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertSame('s2', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertSame('s3', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertSame(1, substr_count(self::logText($log), 'continuing offline'));
    }

    public function testSuccessfulLiveCallsPassThroughUntouched(): void
    {
        $log = self::memoryLog();
        $llm = new FallbackLlm($this->failingAfter(3), ['s1', 's2'], $log);

        self::assertSame('live-1', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertSame('live-2', $llm->complete(new LlmRequest(system: 'sys', user: 'user'))->text);
        self::assertTrue($llm->isLive());
        self::assertSame('', self::logText($log));
    }
}
