<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EcoPharmaRedesigner\E2E;

use AgenticAi\Ch01\EcoPharmaRedesigner\Gemini\GeminiModel;
use AgenticAi\Ch01\EcoPharmaRedesigner\Pipeline;
use AgenticAi\Tests\Ch01\EcoPharmaRedesigner\Fixtures;
use Gemini\Factory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Fixtures.php';

/**
 * One real Gemini run of the whole pipeline. Excluded from every default run
 * (phpunit.xml excludes the `live` group) and skipped cleanly unless both
 * RUN_LIVE_TESTS=1 and a Google key are set. Asserts shape only, never content.
 */
#[Group('live')]
final class LiveSmokeTest extends TestCase
{
    public function testTheThreeAgentsRunAgainstRealGemini(): void
    {
        $key = getenv('GOOGLE_API_KEY') ?: (getenv('GEMINI_API_KEY') ?: '');
        if (getenv('RUN_LIVE_TESTS') !== '1' || $key === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and GOOGLE_API_KEY to run the live smoke test.');
        }

        $fixtures = new Fixtures();
        $pipeline = new Pipeline(new GeminiModel((new Factory())->withApiKey($key)->make()));

        $context = $pipeline->runVisionAgent((string) file_get_contents($fixtures->image()), 'Amoxicillin 500mg.');
        $proposals = $pipeline->runEsgAgent($context);
        $report = $pipeline->runAuditorAgent($context, $proposals);

        self::assertNotSame([], $proposals->proposedAlternatives);
        self::assertNotSame('', $report->approvedRedesign->material);
    }
}
