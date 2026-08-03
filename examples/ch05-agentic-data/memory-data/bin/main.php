<?php

declare(strict_types=1);

/**
 * Chapter 5: The Agentic Data Stack — demo runner.
 *
 * Demonstrates three patterns from ch05 in one end-to-end pipeline:
 *
 *   §5.2  Ingestion  — the NormalizedIngestionResult contract
 *   §5.3  Validation — the dual-validator boundary (LLM edge + telemetry firehose)
 *   §5.4  Memory     — HybridMemoryVault with alpha/beta/gamma scoring
 *
 *   php examples/ch05-agentic-data/memory-data/bin/main.php
 *
 * Offline by default: no key, no network, no cost, byte-identical output on
 * every run. Set OPENAI_API_KEY (see .env.example) to run the same code live.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

use AgenticAi\Ch05\MemoryData\Agent\ResearchAgent;
use AgenticAi\Ch05\MemoryData\Ingestion\TopicIngestor;
use AgenticAi\Ch05\MemoryData\Llm\LlmFactory;
use AgenticAi\Ch05\MemoryData\Memory\HybridMemoryVault;
use AgenticAi\Ch05\MemoryData\SystemClock;
use AgenticAi\Ch05\MemoryData\Validation\FastTelemetryValidator;
use AgenticAi\Ch05\MemoryData\Validation\TelemetryIngestor;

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

const RESEARCH_TOPICS = [
    'vector databases and semantic search',
    'schema validation in LLM pipelines',
    'knowledge graphs for agentic reasoning',
];

const RETRIEVAL_QUERY = 'hybrid memory scoring with recency decay';

$clock = new SystemClock();
$llm = (new LlmFactory())->make();
$ingestor = new TelemetryIngestor(new FastTelemetryValidator());
$agent = new ResearchAgent($llm, new TopicIngestor($clock), $ingestor, $clock);
$vault = new HybridMemoryVault($clock);

echo str_repeat('=', 60) . "\n";
echo "  Chapter 5: The Agentic Data Stack\n";
echo str_repeat('=', 60) . "\n";
echo '  Lane: ' . ($llm->isLive() ? 'LIVE via OpenAI' : 'offline deterministic') . "\n\n";

// ---------------------------------------------------------------
// Phase 1: research, validate, store (§5.2 + §5.3 + §5.4 storage)
// ---------------------------------------------------------------
echo "PHASE 1: Research, Validate & Store\n";
echo str_repeat('-', 40) . "\n";

foreach (RESEARCH_TOPICS as $topic) {
    echo "\n[Researching] \"{$topic}\"...\n";

    $result = $agent->research($topic);
    $brief = $result->brief();

    echo "  Source ID  : {$result->ingestion->source->id}\n";
    echo '  Type       : ' . $result->ingestion->source->contentType->value . "\n";
    echo '  Category   : ' . $brief->classification->category->value . "\n";
    echo '  Confidence : ' . number_format($brief->classification->confidenceScore, 2) . "\n";
    echo "  Summary    : {$brief->summary}\n";
    echo "  Key Points :\n";
    foreach ($brief->keyPoints as $point) {
        echo "    - {$point}\n";
    }

    $completed = $result->completionEvent();
    if ($completed !== null) {
        echo '  Telemetry  : ' . $completed->eventType->value
            . ' | tokens=' . (int) $completed->metrics->tokensGenerated
            . ' | latency=' . number_format($completed->metrics->latencyMs, 0) . "ms\n";
    }

    $importance = (int) round($brief->classification->confidenceScore * HybridMemoryVault::MAX_IMPORTANCE);
    $memoryId = $vault->store("{$brief->topic}: {$brief->summary}", $result->embedding, $importance);
    echo "  Stored     : {$memoryId} (importance={$importance})\n";
}

// ---------------------------------------------------------------
// Phase 2: hybrid retrieval (§5.4 alpha/beta/gamma scoring)
// ---------------------------------------------------------------
echo "\n\nPHASE 2: Hybrid Memory Retrieval\n";
echo str_repeat('-', 40) . "\n";
echo "\n[Query] \"" . RETRIEVAL_QUERY . "\"\n\n";
echo 'Vault contains ' . $vault->size() . " memories.\n";
echo 'Scoring: alpha=' . number_format(HybridMemoryVault::ALPHA, 2) . ' x cosine'
    . ' + beta=' . number_format(HybridMemoryVault::BETA, 2) . ' x recency'
    . ' + gamma=' . number_format(HybridMemoryVault::GAMMA, 2) . " x importance\n\n";

foreach ($vault->retrieve($llm->embed(RETRIEVAL_QUERY), 3) as $index => $item) {
    echo '  #' . ($index + 1) . '  Score: ' . number_format($item->hybridScore, 4) . "\n";
    echo '       cosine=' . number_format($item->cosineSimilarity, 4)
        . '  recency=' . number_format($item->recencyDecay, 4) . "\n";
    echo '       "' . substr($item->entry->content, 0, 90) . "...\"\n\n";
}

echo str_repeat('=', 60) . "\n";
echo "  Demo complete. See README.md for architecture details.\n";
echo str_repeat('=', 60) . "\n";

exit(0);
