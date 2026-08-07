<?php

declare(strict_types=1);

use AgenticAi\Ch03\PatternsSampler\LlmFactory;

/**
 * Ch03 patterns-sampler runner.
 *
 *   php bin/main.php        runs all 8 demos in order
 *   php bin/main.php 06     runs only demo 06 (Evaluator-Optimizer)
 *
 * Offline by default (MockLlm, no network, no cost). Set OPENROUTER_API_KEY
 * (see .env.example) to run live against OpenRouter instead -- identical code,
 * identical trace shape.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch03\PatternsSampler\Patterns\DynamicRouting;
use AgenticAi\Ch03\PatternsSampler\Patterns\EvaluatorOptimizer;
use AgenticAi\Ch03\PatternsSampler\Patterns\FiveStepLoop;
use AgenticAi\Ch03\PatternsSampler\Patterns\HandoffSwarm;
use AgenticAi\Ch03\PatternsSampler\Patterns\Pattern;
use AgenticAi\Ch03\PatternsSampler\Patterns\PlanningDag;
use AgenticAi\Ch03\PatternsSampler\Patterns\Reflection;
use AgenticAi\Ch03\PatternsSampler\Patterns\SupervisorTeam;
use AgenticAi\Ch03\PatternsSampler\Patterns\ToolUse;

// Load a local .env if present (live mode); never required offline.
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$value}");
        }
    }
}

/** @var array<string,class-string<Pattern>> $demos */
$demos = [
    '01' => FiveStepLoop::class,
    '02' => Reflection::class,
    '03' => ToolUse::class,
    '04' => PlanningDag::class,
    '05' => SupervisorTeam::class,
    '06' => EvaluatorOptimizer::class,
    '07' => DynamicRouting::class,
    '08' => HandoffSwarm::class,
];

/** @param class-string<Pattern> $class */
function runDemo(string $number, string $class): void
{
    echo str_repeat('=', 72) . "\n";
    echo "Demo {$number}\n";
    echo str_repeat('=', 72) . "\n";

    $llm = LlmFactory::make($class::script());
    echo '(mode: ' . ($llm->isLive() ? 'LIVE via OpenRouter' : 'offline MockLlm') . ")\n\n";

    $instance = new $class();
    $result = $instance->run($llm);

    echo "\n" . $result['title'] . "\n";
    echo "  summary: {$result['summary']}\n";
    echo "  calls:   {$result['calls']}\n\n";
}

$requested = $argv[1] ?? null;

if ($requested !== null) {
    $key = str_pad($requested, 2, '0', STR_PAD_LEFT);
    if (!isset($demos[$key])) {
        fwrite(STDERR, "Unknown demo \"{$requested}\". Valid: " . implode(', ', array_keys($demos)) . "\n");
        exit(1);
    }
    runDemo($key, $demos[$key]);
    exit(0);
}

foreach ($demos as $number => $class) {
    runDemo($number, $class);
}

exit(0);
