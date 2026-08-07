<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

/**
 * Per-run metrics collector (ch10 §10.5 "metrics to capture per trial").
 *
 * One collector per archetype run. It records wall-clock latency (via an
 * injected `Clock`, never the wall clock directly), total LLM calls,
 * prompt/completion tokens from real usage, and — the pedagogically
 * important one — *coordination calls*: LLM calls that do not themselves
 * produce a final `draftReply` (classification, bids, votes, QA). The gap
 * between total calls and coordination calls is the "resolution calls" that
 * actually did the work. Mirrors TS `MetricsCollector` (metrics.ts).
 */
final class MetricsCollector
{
    /** The only two `$kind` values `record()` distinguishes; anything else is treated as `resolve`. */
    private const string KIND_COORD = 'coord';

    private float $startedAt = 0.0;
    private float $endedAt = 0.0;
    private int $llmCalls = 0;
    private int $coordCalls = 0;
    private int $promptTokens = 0;
    private int $completionTokens = 0;

    /** @var array<string, true> */
    private array $resolved = [];

    public function __construct(
        private readonly string $archetype,
        private readonly Clock $clock,
    ) {
    }

    /** Stamp the run's start. */
    public function start(): void
    {
        $this->startedAt = $this->clock->now();
    }

    /** Stamp the run's end. */
    public function finish(): void
    {
        $this->endedAt = $this->clock->now();
    }

    /**
     * Record `$calls` underlying LLM calls of one kind, with their summed
     * usage. `Agent::ask()` may make two calls (retry-once), so `$calls` can
     * be > 1. `$kind` is `"coord"` or `"resolve"`.
     */
    public function record(Usage $usage, string $kind, int $calls = 1): void
    {
        $this->llmCalls += $calls;
        if ($kind === self::KIND_COORD) {
            $this->coordCalls += $calls;
        }
        $this->promptTokens += $usage->promptTokens;
        $this->completionTokens += $usage->completionTokens;
    }

    /** Mark a ticket as having a final resolution. Idempotent per ticket id. */
    public function resolveTicket(string $ticketId): void
    {
        $this->resolved[$ticketId] = true;
    }

    public function ticketsResolved(): int
    {
        return count($this->resolved);
    }

    public function snapshot(): Metrics
    {
        return new Metrics(
            $this->archetype,
            $this->endedAt - $this->startedAt,
            $this->llmCalls,
            $this->coordCalls,
            $this->llmCalls - $this->coordCalls,
            $this->promptTokens,
            $this->completionTokens,
            $this->promptTokens + $this->completionTokens,
            count($this->resolved),
        );
    }
}
