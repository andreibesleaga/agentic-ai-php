<?php

declare(strict_types=1);

/**
 * Ch14 §14.9 — CLI entry point. Port of the TypeScript `src/index.ts`.
 *
 *   php examples/ch14-observability-testing-economics/observable-agent/bin/main.php
 *   php .../bin/main.php "List three primes under 20. End with FINAL: <list>."
 *
 * Exit code mirrors the TypeScript original: 0 when the Result is ok, 1 when a
 * guardrail tripped or the verifier rejected, 99 on an unexpected error.
 *
 * Offline by default: with no OPENROUTER_API_KEY both the loop and the
 * verifier get deterministic stubs, so this runs with no key, no network and
 * no cost. Spans still print — the trace is the point of the chapter.
 *
 * Tracing is the real `open-telemetry/sdk`, exported through this example's
 * own console exporter. Setting OTEL_EXPORTER_OTLP_ENDPOINT prints a note
 * rather than shipping spans: OTLP lives in a separate package
 * (`open-telemetry/exporter-otlp`) which this repo does not require, and an
 * example may not add a root dependency. See the README.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch14\ObservableAgent\AgentFactory;
use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\MonotonicClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;

// Load a local .env if present (live mode); never required offline.
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name !== '' && getenv($name) === false) {
            putenv("{$name}={$value}");
        }
    }
}

const DEFAULT_GOAL = 'What is 2 + 2? Reply with one short sentence ending in FINAL: <answer>.';

$goal = trim(implode(' ', array_slice($argv, 1)));
if ($goal === '') {
    $goal = DEFAULT_GOAL;
}

$config = new Config();
$live = $config->apiKey() !== null;

echo "[trace] open-telemetry/sdk + a simple span processor: spans print as they end, innermost first.\n";
if ((string) getenv('OTEL_EXPORTER_OTLP_ENDPOINT') !== '') {
    echo "[trace] OTEL_EXPORTER_OTLP_ENDPOINT is set, but open-telemetry/exporter-otlp is not\n"
        . "        installed here, so spans stay on the console. See the README.\n";
}
echo '[mode]  ' . ($live ? 'LIVE via OpenRouter' : 'offline deterministic stubs') . "\n";
echo '[loop]  ' . ($live ? $config->primaryModel() : 'offline stub')
    . ' | [verifier] ' . ($live ? $config->verifierModel() : 'offline stub')
    . " (different family on purpose - see §14.6.2)\n\n";

$clock = new MonotonicClock();
$tracer = new Tracer($clock);

try {
    $startedMs = $clock->nowMs();
    $result = (new AgentFactory())->make($tracer, $clock)->run($goal);
    $elapsedMs = $clock->nowMs() - $startedMs;
} catch (\Throwable $error) {
    fwrite(STDERR, 'Unexpected error: ' . $error->getMessage() . "\n");
    exit(99);
}

// Flush and close the pipeline. A no-op for the console exporter; the
// difference between a trace and a lost trace once it points at a collector.
$tracer->shutdown();

$json = json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
echo "\n--- result ---\n" . ($json === false ? '{}' : $json) . "\n";
printf("elapsed: %.1f ms\n", $elapsedMs);
printf("spans:   %d\n", count($tracer->spans()));

exit($result->ok ? 0 : 1);
