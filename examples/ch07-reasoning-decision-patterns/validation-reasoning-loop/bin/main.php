<?php

declare(strict_types=1);

/**
 * Ch07 validation-reasoning-loop demo — the PHP analogue of the TypeScript
 * original's `src/index.ts`.
 *
 *   php examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/bin/main.php
 *   php .../bin/main.php "Summarise the Outer Space Treaty in one paragraph."
 *
 * Runs the §7.8 flow end to end: the loop rejects the first plan at the schema
 * gate, the second at the meta-cognitive score gate, admits the third, executes
 * each step, and prints the trace. Any failure is written into the (vendored)
 * Chapter 6 Experience Buffer with a verbalised reflection.
 *
 * With no OPENROUTER_API_KEY set the scripted proposer runs and the whole demo
 * is deterministic — no network, no key, no cost, always exits 0.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch07\ValidationReasoningLoop\ExperienceBuffer;
use AgenticAi\Ch07\ValidationReasoningLoop\LlmFactory;
use AgenticAi\Ch07\ValidationReasoningLoop\LlmProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSettings;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSuccess;
use AgenticAi\Ch07\ValidationReasoningLoop\MockTools;
use AgenticAi\Ch07\ValidationReasoningLoop\NativeRandomizer;
use AgenticAi\Ch07\ValidationReasoningLoop\PlanGate;
use AgenticAi\Ch07\ValidationReasoningLoop\ReasoningLoop;
use AgenticAi\Ch07\ValidationReasoningLoop\ReflectionWriter;
use AgenticAi\Ch07\ValidationReasoningLoop\ScriptedProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\StepExecutor;

const DEFAULT_GOAL = 'Draft a one-paragraph briefing about the Vienna Convention.';
const BUFFER_CAPACITY = 64;
const SEED = 7011;

// Load a local .env if present (live mode); never required offline.
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim($value));
        }
    }
}

$goal = $argv[1] ?? DEFAULT_GOAL;

$directory = sys_get_temp_dir() . '/ch07-loop-' . bin2hex(random_bytes(6));
mkdir($directory, 0o777, true);
$buffer = new ExperienceBuffer(BUFFER_CAPACITY, $directory . '/buffer.json', new NativeRandomizer(SEED));

$llm = (new LlmFactory())->make();
$proposer = $llm->isLive() ? new LlmProposer($llm) : new ScriptedProposer();
$settings = new LoopSettings(required: MockTools::REQUIRED_TOOLS);

$loop = new ReasoningLoop(
    $proposer,
    new PlanGate($settings),
    new StepExecutor(new MockTools(), new ReflectionWriter($buffer, $settings->clock)),
    $settings,
);

$mode = $llm->isLive() ? 'OpenRouter LLM' : 'scripted (no API key)';
echo "\nValidation Reasoning Loop — proposer: {$mode}\n\n";
echo "Goal: {$goal}\n\n";

$result = $loop->run($goal);

echo 'Loop iterations: ' . $result->iterations() . "\n";

if ($result instanceof LoopSuccess) {
    echo 'Plan accepted (' . count($result->plan->steps) . " steps):\n";
    foreach ($result->plan->steps as $index => $step) {
        $args = json_encode($step->args, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        echo '  ' . ($index + 1) . ". {$step->tool}({$args}) — evidence: " . implode(', ', $step->evidence) . "\n";
        echo '     result: ' . json_encode($result->results[$index], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }
} else {
    echo "Loop failed: {$result->iterations()} iterations\n";
}

echo "\nExperience Buffer reflections written (" . $buffer->size() . "):\n";
foreach ($buffer->list() as $experience) {
    printf(
        "  - %s priority=%.2f — %s\n",
        $experience->outcome->value,
        $experience->priority,
        $experience->reflection ?? '(no reflection)',
    );
}

exit(0);
