<?php

declare(strict_types=1);

/**
 * Ch04 research-loop runner.
 *
 *   php examples/ch04-agentic-shift/research-loop/bin/main.php
 *   php examples/ch04-agentic-shift/research-loop/bin/main.php "Why ReAct?"
 *   THREAD_ID=<previous-id> php examples/ch04-agentic-shift/research-loop/bin/main.php "..."
 *
 * With no ANTHROPIC_API_KEY set the loop runs against the deterministic offline
 * client in src/Anthropic/OfflineClient.php, walks the full Thought -> Act ->
 * Observe -> Answer path, and always exits 0.
 *
 * This file is the edge: every environment read and every collaborator is built
 * here, so nothing under src/ touches getenv() or decides where files live.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch04\ResearchLoop\Anthropic\ClientFactory;
use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\ConsoleTrace;
use AgenticAi\Ch04\ResearchLoop\DotEnv;
use AgenticAi\Ch04\ResearchLoop\Loop;
use AgenticAi\Ch04\ResearchLoop\LoopConfig;
use AgenticAi\Ch04\ResearchLoop\SystemClock;
use AgenticAi\Ch04\ResearchLoop\WebSearchTool;

const DEFAULT_QUESTION = "What is the current status of the EU AI Act's GPAI enforcement timeline?";
const RULE_WIDTH = 61;

$env = new DotEnv();
$env->load(__DIR__ . '/../.env');

// A stable thread id lets you resume the same session across restarts;
// generated per run when unset (the TypeScript original uses randomUUID()).
$threadId = $env->get('THREAD_ID', bin2hex(random_bytes(8)));

$client = (new ClientFactory())->make();
$store = new CheckpointStore($env->get('CHECKPOINT_DIR', __DIR__ . '/../checkpoints'));
$config = new LoopConfig($env->get('ANTHROPIC_MODEL', $env->get('MODEL', LoopConfig::DEFAULT_MODEL)));
$loop = new Loop($client, $store, new WebSearchTool(), new ConsoleTrace(new SystemClock()));

echo "\nresearch-loop  thread={$threadId}\n";
echo '   mode: ' . ($client->isLive() ? "live ({$config->model})" : 'offline (deterministic client)') . "\n\n";

$answer = $loop->run($threadId, $argv[1] ?? DEFAULT_QUESTION, $config);

echo "\n── Final Answer " . str_repeat('─', RULE_WIDTH - 15) . "\n\n";
echo $answer . "\n";
echo "\n" . str_repeat('─', RULE_WIDTH) . "\n\n";

exit(0);
