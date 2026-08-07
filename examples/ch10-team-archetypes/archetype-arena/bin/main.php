<?php

/**
 * Entry point.
 *
 *   php bin/main.php                # default: compare all four
 *   php bin/main.php hierarchical   # run one archetype with a readable trace
 *   php bin/main.php consensus | roundrobin | blackboard | compare
 *
 * Offline by default (deterministic MockLlm); set OPENROUTER_API_KEY to run live.
 */

declare(strict_types=1);

use Dotenv\Dotenv;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch10\ArchetypeArena\ArchetypeResult;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Blackboard;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Consensus;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Hierarchical;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\RoundRobin;
use AgenticAi\Ch10\ArchetypeArena\Compare;
use AgenticAi\Ch10\ArchetypeArena\LlmFactory;
use AgenticAi\Ch10\ArchetypeArena\MetricsCollector;
use AgenticAi\Ch10\ArchetypeArena\SystemClock;
use AgenticAi\Ch10\ArchetypeArena\Tickets;
use AgenticAi\Ch10\ArchetypeArena\Trace;

// Local dev convenience only: load .env if present and phpdotenv is available.
$envDir = dirname(__DIR__);
if (is_readable($envDir . '/.env') && class_exists(Dotenv::class)) {
    Dotenv::createImmutable($envDir)->safeLoad();
}

/**
 * @param list<array{key:string,name:string,script:callable():list<string>,run:callable}> $specs
 * @return array{key:string,name:string,script:callable():list<string>,run:callable}|null
 */
function archetypeArenaFindSpec(array $specs, string $mode): ?array
{
    foreach ($specs as $spec) {
        if ($spec['key'] === $mode) {
            return $spec;
        }
    }

    return null;
}

function archetypeArenaPrintRun(ArchetypeResult $result): void
{
    echo "\n=== {$result->name} ===\n";
    foreach ($result->resolutions as $r) {
        echo "  {$r->ticketId}  [{$r->category}/p{$r->priority}]  by {$r->handledBy}\n";
        echo "       {$r->draftReply}\n";
    }
    if ($result->unclaimed !== []) {
        echo '  unclaimed: ' . implode(', ', $result->unclaimed) . "\n";
    }
    echo "\n";
    echo Compare::renderTable([$result]) . "\n";
}

$mode = strtolower($argv[1] ?? 'compare');
Trace::reset();
$clock = new SystemClock();

if ($mode === 'compare') {
    $liveKey = getenv('OPENROUTER_API_KEY');
    $live = (is_string($liveKey) && $liveKey !== '') || !empty($_ENV['OPENROUTER_API_KEY'] ?? null);
    echo 'archetype-arena — ' . ($live ? 'LIVE (OpenRouter)' : 'offline (MockLlm)') . "\n\n";
    Compare::run($clock);
    exit(0);
}

$specs = [
    ['key' => 'hierarchical', 'name' => 'hierarchical', 'script' => Hierarchical::script(...), 'run' => Hierarchical::run(...)],
    ['key' => 'consensus', 'name' => 'consensus', 'script' => Consensus::script(...), 'run' => Consensus::run(...)],
    ['key' => 'roundrobin', 'name' => 'round-robin', 'script' => RoundRobin::script(...), 'run' => RoundRobin::run(...)],
    ['key' => 'blackboard', 'name' => 'blackboard', 'script' => Blackboard::script(...), 'run' => Blackboard::run(...)],
];

$spec = archetypeArenaFindSpec($specs, $mode);
if ($spec === null) {
    $keys = implode(', ', array_map(static fn (array $s): string => $s['key'], $specs));
    fwrite(STDERR, "Unknown mode \"{$mode}\". Use one of: {$keys}, compare.\n");
    exit(1);
}

$llm = LlmFactory::make(($spec['script'])());
$metrics = new MetricsCollector($spec['name'], $clock);
$result = ($spec['run'])($llm, Tickets::all(), $metrics);
archetypeArenaPrintRun($result);
exit(0);
