<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch10\ArchetypeArena\E2E;

use AgenticAi\Ch10\ArchetypeArena\Archetypes\Hierarchical;
use AgenticAi\Ch10\ArchetypeArena\MetricsCollector;
use AgenticAi\Ch10\ArchetypeArena\OpenRouterLlm;
use AgenticAi\Ch10\ArchetypeArena\SystemClock;
use AgenticAi\Ch10\ArchetypeArena\Ticket;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Live smoke test: hierarchical over T1 only, against real OpenRouter.
 * Skipped cleanly unless both RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY are
 * set — never run by the default (keyless, offline) `ch10` suite, which
 * excludes the `live` group (see phpunit.xml).
 */
#[Group('live')]
final class SmokeTest extends TestCase
{
    public function testHierarchicalOverT1Live(): void
    {
        $runLive = getenv('RUN_LIVE_TESTS');
        $apiKey = getenv('OPENROUTER_API_KEY') ?: ($_ENV['OPENROUTER_API_KEY'] ?? null);

        if ($runLive !== '1' || !is_string($apiKey) || $apiKey === '') {
            self::markTestSkipped('Set RUN_LIVE_TESTS=1 and OPENROUTER_API_KEY to run this live smoke test.');
        }

        $llm = new OpenRouterLlm($apiKey);
        $metrics = new MetricsCollector('hierarchical-smoke', new SystemClock());
        $tickets = [new Ticket('T1', "I forgot my password, can't log in.")];

        $result = Hierarchical::run($llm, $tickets, $metrics);

        self::assertNotEmpty($result->resolutions);
        self::assertNotSame('', $result->resolutions[0]->draftReply);
        self::assertGreaterThan(0, $result->metrics->totalTokens);
    }
}
