<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Agent;

use AgenticAi\Ch05\MemoryData\Clock;
use AgenticAi\Ch05\MemoryData\Ingestion\TopicIngestor;
use AgenticAi\Ch05\MemoryData\Llm\Llm;
use AgenticAi\Ch05\MemoryData\Validation\AgentTelemetryEvent;
use AgenticAi\Ch05\MemoryData\Validation\EventType;
use AgenticAi\Ch05\MemoryData\Validation\TelemetryIngestor;

/**
 * The pipeline that wires ch05's three patterns together:
 *
 *     ingest (§5.2) -> structured generation (§5.3, LLM lane)
 *                   -> embed (§5.4 input)
 *                   -> telemetry (§5.3, firehose lane)
 *
 * Every step that reads a timestamp reads the injected {@see Clock}, so the
 * whole pipeline can be run against a fixed past instant and asserted on
 * exactly — no wall clock anywhere in the test suite.
 *
 * Note that the agent's *own* events go through the same
 * {@see TelemetryIngestor} as anything else. That is §5.3 stated at its
 * sharpest: the pipeline does not trust its own producer any more than it
 * trusts the model, so a typo in `emit()` is caught by the same check that
 * catches a malformed event arriving from another service.
 */
final class ResearchAgent
{
    public const string AGENT_ID = 'research-agent-01';

    public const string WORKFLOW_ID = 'ch05-data-stack-demo';

    /**
     * Namespace for deterministic event ids. The TypeScript original calls
     * `randomUUID()`; a UUIDv5 keyed on (workflow, agent, sequence) is still a
     * well-formed UUID but is reproducible, which the offline suite needs.
     */
    private const string EVENT_NAMESPACE = '6b1f0d4e-6b0e-5f4a-9a2c-0d1a7f5c3b21';

    private readonly OfflineBriefs $offlineBriefs;

    public function __construct(
        private readonly Llm $llm,
        private readonly TopicIngestor $ingestor,
        private readonly TelemetryIngestor $telemetry,
        private readonly Clock $clock,
    ) {
        $this->offlineBriefs = new OfflineBriefs();
    }

    /** Full research pipeline for a single topic. */
    public function research(string $topic): ResearchResult
    {
        $start = $this->clock->nowMs();
        $telemetry = [$this->emit(EventType::TaskStarted, 0.0, 1)];

        $ingestion = $this->ingestor->ingest($topic);

        $telemetry[] = $this->emit(EventType::ToolInvoked, $this->clock->nowMs() - $start, 2);
        $generated = $this->llm->generateBrief(
            $this->prompt($topic),
            $this->offlineBriefs->for($topic),
        );

        $brief = $generated->brief;
        $embedding = $this->llm->embed("{$brief->topic}: {$brief->summary}");

        $telemetry[] = $this->emit(
            EventType::TaskCompleted,
            $this->clock->nowMs() - $start,
            3,
            $generated->totalTokens,
        );

        return new ResearchResult($ingestion, $generated, $embedding, $telemetry);
    }

    /** The prompt from the TypeScript original, verbatim. */
    public function prompt(string $topic): string
    {
        return 'You are a research assistant. Produce a concise, accurate research brief about the '
            . "following topic: \"{$topic}\". Be factual and specific.";
    }

    /** A UUIDv5 over the namespace and the event's coordinates. */
    public function eventId(int $sequence): string
    {
        $namespace = (string) hex2bin(str_replace('-', '', self::EVENT_NAMESPACE));
        $name = self::WORKFLOW_ID . ':' . self::AGENT_ID . ':' . $sequence;
        $bytes = substr(sha1($namespace . $name, true), 0, 16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x50); // version 5
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant

        return implode('-', [
            bin2hex(substr($bytes, 0, 4)),
            bin2hex(substr($bytes, 4, 2)),
            bin2hex(substr($bytes, 6, 2)),
            bin2hex(substr($bytes, 8, 2)),
            bin2hex(substr($bytes, 10, 6)),
        ]);
    }

    private function emit(EventType $type, float $latencyMs, int $sequence, int $tokens = 0): AgentTelemetryEvent
    {
        return $this->telemetry->ingest([
            'eventId' => $this->eventId($sequence),
            'agentId' => self::AGENT_ID,
            'workflowId' => self::WORKFLOW_ID,
            'timestamp' => $this->clock->nowMs(),
            'eventType' => $type->value,
            // The TypeScript original uses Math.random() for the first two;
            // deriving them from the sequence keeps a run reproducible.
            'metrics' => [
                'cpuUsagePercent' => 5.0 + ($sequence * 7) % 20,
                'memoryConsumedKb' => 128.0 + ($sequence * 97) % 512,
                'tokensGenerated' => (float) $tokens,
                'latencyMs' => $latencyMs,
            ],
        ]);
    }
}
