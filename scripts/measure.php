<?php

declare(strict_types=1);

/**
 * Fault-injection measurements for the two examples with a fault stub.
 *
 * Usage: php scripts/measure.php [YYYY-MM-DD]
 *
 * Runs each example 50 times per row with a scheduled fault stub (no network,
 * no API key, no sleeping) and writes results/<date>.md. The counts are
 * deterministic; only the run time varies from machine to machine.
 */

use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\RecordedTrace;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;
use AgenticAi\Ch07\ValidationReasoningLoop\LlmProposer;
use AgenticAi\Ch07\ValidationReasoningLoop\LoopSuccess;
use AgenticAi\Tests\Ch04\ResearchLoop\Support\FaultClient;
use AgenticAi\Tests\Ch04\ResearchLoop\Support\FaultSchedule;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\FaultLlm;
use AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support\LoopHarness;

const RUNS = 50;
const MIXED_RATE = 0.3;
const SCHEDULE_LENGTH = 12;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$ch04 = $root . '/examples/ch04-agentic-shift/research-loop/tests';
$ch07 = $root . '/examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/tests';
require_once $ch04 . '/Support/FaultClient.php';
require_once $ch07 . '/Support/LoopHarness.php';
require_once $ch07 . '/Support/FaultLlm.php';

/**
 * One run of the research loop. Returns whether it ended with an answer and how
 * many model calls it made.
 *
 * @param  list<string>                    $schedule
 * @return array{ok: bool, calls: int}
 */
function runResearchLoop(array $schedule, int $run): array
{
    $dir = sys_get_temp_dir() . '/fault-measure-ch04-' . getmypid() . '-' . $run;
    $client = new FaultClient($schedule);
    $loop = new Loop($client, new CheckpointStore($dir), new WebSearchTool(latencyMicroseconds: 0), new RecordedTrace());

    try {
        $answer = $loop->run('measure', 'A question', new LoopConfig());
        $ok = trim($answer) !== '';
    } catch (Throwable) {
        $ok = false;
    }
    removeDirectory($dir);

    return ['ok' => $ok, 'calls' => $client->callCount()];
}

/**
 * One run of the validation reasoning loop.
 *
 * @param  list<string>                    $schedule
 * @return array{ok: bool, calls: int}
 */
function runReasoningLoop(array $schedule, int $run): array
{
    $harness = new LoopHarness();
    $llm = new FaultLlm($schedule);

    try {
        $ok = $harness->loop(new LlmProposer($llm))->run('measure goal') instanceof LoopSuccess;
    } catch (Throwable) {
        $ok = false;
    }
    $harness->remove();

    return ['ok' => $ok, 'calls' => $llm->callCount()];
}

function removeDirectory(string $path): void
{
    foreach (glob($path . '/*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($path)) {
        rmdir($path);
    }
}

/** @param list<float> $values */
function median(array $values): float
{
    sort($values);
    $middle = intdiv(count($values), 2);

    return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}

/**
 * The schedules measured for one row: the same single schedule 50 times, or one
 * seeded schedule per run for the mixed row.
 *
 * @return list<list<string>>
 */
function schedulesFor(string $row): array
{
    $schedules = [];
    for ($seed = 1; $seed <= RUNS; $seed++) {
        $schedules[] = match ($row) {
            'none' => [],
            'mixed 30 %' => FaultSchedule::seeded($seed, SCHEDULE_LENGTH, MIXED_RATE),
            default => [$row],
        };
    }

    return $schedules;
}

/**
 * @param callable(list<string>, int): array{ok: bool, calls: int} $runner
 */
function measureRow(string $example, string $row, callable $runner): string
{
    $answered = 0;
    $calls = 0;
    $times = [];
    foreach (schedulesFor($row) as $index => $schedule) {
        $start = hrtime(true);
        $result = $runner($schedule, $index);
        $times[] = (hrtime(true) - $start) / 1_000_000;
        $answered += $result['ok'] ? 1 : 0;
        $calls += $result['calls'];
    }

    return sprintf(
        '| %s | %s | %d | %d | %.2f | %.2f |',
        $example,
        $row,
        RUNS,
        $answered,
        $calls / RUNS,
        median($times),
    );
}

$date = $argv[1] ?? date('Y-m-d');
$rows = ['none', ...FaultSchedule::FAULTS, 'mixed 30 %'];
$examples = [
    'research-loop' => runResearchLoop(...),
    'validation-reasoning-loop' => runReasoningLoop(...),
];

$lines = [
    '# Fault-injection measurements',
    '',
    "As of {$date}. Seeded runs with the fault stub; no network, no API key. Command: `php scripts/measure.php`.",
    'Run times are indicative: one laptop, not under fixed measurement conditions.',
    '',
    '| Example | Fault | Runs | Finished with an answer | Model calls per run (mean) | Run time per run, ms (median) |',
    '| ------- | ----- | ---- | ----------------------- | -------------------------- | ----------------------------- |',
];
foreach ($examples as $name => $runner) {
    foreach ($rows as $row) {
        $lines[] = measureRow($name, $row, $runner);
    }
}
$lines[] = '';
$lines[] = '"Finished with an answer" counts runs that ended with a normal result (no exception, no failure result) '
    . 'whose answer text is not empty after trimming. A cut-off answer still counts; an empty string does not.';

if (!is_dir($root . '/results')) {
    mkdir($root . '/results', 0o775, true);
}
$path = "{$root}/results/{$date}.md";
file_put_contents($path, implode("\n", $lines) . "\n");
echo implode("\n", $lines), "\n\nWritten: {$path}\n";
