<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch05\MemoryData\Integration;

use AgenticAi\Ch05\MemoryData\Agent\ResearchResult;
use AgenticAi\Ch05\MemoryData\Agent\ResearchAgent;
use AgenticAi\Ch05\MemoryData\FixedClock;
use AgenticAi\Ch05\MemoryData\Validation\EventType;
use AgenticAi\Tests\Ch05\MemoryData\Support\Pipeline;
use AgenticAi\Tests\Ch05\MemoryData\Support\TickingClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The telemetry the pipeline emits about itself — validated on the way in by
 * the same firehose lane that guards events from anywhere else.
 */
final class PipelineTelemetryTest extends TestCase
{
    private const float T0 = 1_700_000_000_000.0;

    private const string TOPIC = 'vector databases and semantic search';

    #[Test]
    public function it_emits_the_three_pipeline_events_in_order(): void
    {
        $telemetry = $this->frozenRun()->telemetry;

        self::assertCount(3, $telemetry);
        self::assertSame(EventType::TaskStarted, $telemetry[0]->eventType);
        self::assertSame(EventType::ToolInvoked, $telemetry[1]->eventType);
        self::assertSame(EventType::TaskCompleted, $telemetry[2]->eventType);
    }

    #[Test]
    public function every_event_carries_the_agent_and_workflow_identity(): void
    {
        foreach ($this->frozenRun()->telemetry as $event) {
            self::assertSame(ResearchAgent::AGENT_ID, $event->identity->agentId);
            self::assertSame(ResearchAgent::WORKFLOW_ID, $event->identity->workflowId);
            self::assertSame(self::T0, $event->timestamp);
        }
    }

    #[Test]
    public function event_ids_are_well_formed_uuids(): void
    {
        foreach ($this->frozenRun()->telemetry as $event) {
            self::assertMatchesRegularExpression(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
                $event->identity->eventId,
            );
        }
    }

    #[Test]
    public function event_ids_are_reproducible_across_runs_but_distinct_within_one(): void
    {
        // The TypeScript original calls randomUUID(); a UUIDv5 over
        // (workflow, agent, sequence) is still a valid UUID and lets the
        // offline suite assert on it.
        $first = $this->frozenRun()->telemetry;
        $second = $this->frozenRun()->telemetry;

        foreach ($first as $index => $event) {
            self::assertSame($event->identity->eventId, $second[$index]->identity->eventId);
        }
        self::assertNotSame($first[0]->identity->eventId, $first[1]->identity->eventId);
        self::assertNotSame($first[1]->identity->eventId, $first[2]->identity->eventId);
    }

    #[Test]
    public function the_completion_event_carries_the_token_count(): void
    {
        $completed = $this->frozenRun()->completionEvent();

        self::assertNotNull($completed);
        self::assertSame(EventType::TaskCompleted, $completed->eventType);
        // Offline: no provider call, so no tokens were spent. Saying zero is
        // more honest than inventing a plausible number.
        self::assertSame(0.0, $completed->metrics->tokensGenerated);
    }

    #[Test]
    public function simulated_metrics_are_derived_from_the_sequence_not_from_randomness(): void
    {
        $telemetry = $this->frozenRun()->telemetry;

        self::assertSame(5.0 + 7 % 20, $telemetry[0]->metrics->cpuUsagePercent);
        self::assertSame(5.0 + 14 % 20, $telemetry[1]->metrics->cpuUsagePercent);
        self::assertSame(128.0 + 97 % 512, $telemetry[0]->metrics->memoryConsumedKb);
    }

    #[Test]
    public function it_measures_latency_from_the_injected_clock(): void
    {
        $agent = (new Pipeline(new TickingClock(self::T0)))->agent();

        $completed = $agent->research(self::TOPIC)->completionEvent();

        self::assertNotNull($completed);
        self::assertGreaterThan(0.0, $completed->metrics->latencyMs);
    }

    #[Test]
    public function a_run_with_no_completion_event_reports_none(): void
    {
        $result = $this->frozenRun();
        $partial = new ResearchResult(
            $result->ingestion,
            $result->generated,
            $result->embedding,
            [$result->telemetry[0]],
        );

        self::assertNull($partial->completionEvent());
    }

    private function frozenRun(): ResearchResult
    {
        return (new Pipeline(new FixedClock(self::T0)))->agent()->research(self::TOPIC);
    }
}
