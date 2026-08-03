<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\E2E;

use AgenticAi\Ch07\ValidationReasoningLoop\LlmFactory;
use AgenticAi\Ch07\ValidationReasoningLoop\LlmProposer;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\LoopHarness;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/LoopHarness.php';

/**
 * One real OpenRouter call through the plan proposer.
 *
 * Excluded by default — `phpunit.xml` excludes the `live` group — and skipped
 * cleanly unless both `RUN_LIVE_TESTS=1` and `OPENROUTER_API_KEY` are set:
 *
 *   RUN_LIVE_TESTS=1 OPENROUTER_API_KEY=sk-or-... \
 *     php vendor/bin/phpunit --testsuite ch07 --group live
 *
 * It asserts shape and termination only, never model quality: a live model may
 * legitimately propose a plan that the gates refuse, and the interesting claim
 * is that the loop still terminates inside its ceiling and says why.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    private const string GOAL = 'Draft a one-paragraph briefing about the Vienna Convention.';

    private function requireLive(): LlmProposer
    {
        $runLive = getenv('RUN_LIVE_TESTS');
        $apiKey = getenv('OPENROUTER_API_KEY') ?: null;

        if ($runLive !== '1' || $apiKey === null || $apiKey === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY to run this live smoke test.');
        }

        $llm = (new LlmFactory())->make();
        self::assertTrue($llm->isLive());

        return new LlmProposer($llm);
    }

    public function testTheLiveProposerReturnsAPlanShapedObject(): void
    {
        $candidate = $this->requireLive()->propose(self::GOAL, null);

        self::assertIsArray($candidate);
        // Shape only — the schema gate is what judges it, not this test.
        self::assertArrayHasKey('steps', $candidate);
    }

    public function testTheLoopTerminatesInsideItsCeilingAgainstALiveProposer(): void
    {
        $proposer = $this->requireLive();
        $harness = new LoopHarness('live.json');

        try {
            $result = $harness->loop($proposer)->run(self::GOAL);

            self::assertGreaterThanOrEqual(1, $result->iterations());
            self::assertLessThanOrEqual(5, $result->iterations());
            if (!$result->isOk()) {
                self::assertGreaterThanOrEqual(1, $harness->buffer->size(), 'a failure must leave a reflection');
            }
        } finally {
            $harness->remove();
        }
    }
}
