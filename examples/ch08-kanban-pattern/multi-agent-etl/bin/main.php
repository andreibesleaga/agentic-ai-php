<?php

declare(strict_types=1);

/**
 * Ch08 multi-agent-etl demo — the PHP analogue of the TypeScript original's
 * `src/index.ts`.
 *
 *   php examples/ch08-kanban-pattern/multi-agent-etl/bin/main.php
 *
 * Four agents, four cards, one Human-in-the-Loop pause. With no OPENAI_API_KEY
 * set, every agent runs against the deterministic fixture-parsing provider in
 * `src/Llm/FixtureProvider.php`: the board, the BLOCKED → validate → resume cycle
 * and the reconciliation arithmetic are real, the "extraction" is not. Set a key
 * and the identical pipeline calls OpenAI instead.
 *
 * Like the TypeScript original, this exits non-zero when the pipeline produces no
 * payload — a silent exit 0 on an empty result is how broken ETL reaches
 * production.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch08\MultiAgentEtl\Board\BoardPresenter;
use AgenticAi\Ch08\MultiAgentEtl\Console\StdoutOutput;
use AgenticAi\Ch08\MultiAgentEtl\EtlPipeline;
use AgenticAi\Ch08\MultiAgentEtl\EtlTeam;
use AgenticAi\Ch08\MultiAgentEtl\Hitl\AutoApprover;
use AgenticAi\Ch08\MultiAgentEtl\Llm\ProviderFactory;
use AgenticAi\Ch08\MultiAgentEtl\Workflow\EtlWorkflowFactory;

const SAMPLES_DIR = __DIR__ . '/../samples';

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

/** @var array<string, string> $env */
$env = array_filter(
    array_map(strval(...), getenv()),
    static fn (string $value): bool => $value !== ''
);

$providers = ProviderFactory::fromEnvironment($env);
$output = new StdoutOutput();

$pipeline = new EtlPipeline(
    new EtlWorkflowFactory(new EtlTeam($providers, SAMPLES_DIR)),
    new AutoApprover($output),
);

$mode = $providers->isLive() ? 'live' : 'offline';
$output->line("Starting Extract, Transform, Load (ETL) pipeline... ({$mode})");

$result = $pipeline->run();

$output->line('');
$output->line((new BoardPresenter())->render(EtlPipeline::TEAM_NAME, $result->board));
$output->line('');
$output->line('--- ETL Pipeline Execution Complete ---');
$output->line("Final Database Payload:\n" . $result->payload());

if ($result->error !== null) {
    fwrite(STDERR, '--- ETL Pipeline Failed --- ' . $result->error . PHP_EOL);
}

$code = $result->exitCode();
if ($code !== 0) {
    fwrite(
        STDERR,
        '--- ETL Pipeline did NOT produce a payload (workflow status: '
        . $result->status()->value . ') ---' . PHP_EOL
    );
}

exit($code);
