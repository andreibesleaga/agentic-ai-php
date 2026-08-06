<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch08\MultiAgentEtl\E2E;

use AgenticAi\Ch08\MultiAgentEtl\Board\WorkflowStatus;
use AgenticAi\Tests\Ch08\MultiAgentEtl\Support\PipelineHarness;

use function getenv;
use function is_string;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/PipelineHarness.php';

/**
 * The live path, opt-in and excluded from the default run.
 *
 *   RUN_LIVE_TESTS=1 OPENAI_API_KEY=sk-… vendor/bin/phpunit --group live --testsuite ch08
 *
 * It asserts the pipeline *shape* — the board still blocks on a human and still
 * finishes — not the model's wording, which no test can pin.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    public function testTheRealPipelineStillBlocksOnAHumanAndThenFinishes(): void
    {
        $key = getenv('OPENAI_API_KEY');
        if (getenv('RUN_LIVE_TESTS') === false || !is_string($key) || $key === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS and OPENAI_API_KEY to run the live smoke test.');
        }

        $harness = new PipelineHarness(['OPENAI_API_KEY' => $key]);
        self::assertTrue($harness->providers->isLive());

        $result = $harness->pipeline()->run();

        self::assertSame(WorkflowStatus::FINISHED, $result->status());
        self::assertSame(0, $result->exitCode());
        self::assertStringContainsString(
            ' Mandatory Human Intervention required for: ',
            $harness->output->text()
        );
    }
}
