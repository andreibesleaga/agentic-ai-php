<?php

declare(strict_types=1);

namespace AgenticAi\Ch10\ArchetypeArena;

use AgenticAi\Ch10\ArchetypeArena\Archetypes\Blackboard;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Consensus;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\Hierarchical;
use AgenticAi\Ch10\ArchetypeArena\Archetypes\RoundRobin;

/**
 * The arena (§10.5-style comparison protocol, single-trial substrate).
 *
 * Runs all four archetypes over the *same* ticket batch, each with a fresh
 * `MetricsCollector`, and prints the metrics table. The point isn't to crown
 * a winner — it's to make §10.4's "no archetype dominates" concrete: read
 * across the row and you can see hierarchical's coordination overhead,
 * consensus's 3x resolution cost, round-robin's zero coordination, and the
 * blackboard's round-based bidding chatter. Mirrors TS `compare.ts`.
 */
final class Compare
{
    private const string CLOSING_NOTE = <<<'TXT'

Reading the table (§10.4 — no archetype dominates):
  - hierarchical -> every ticket costs a classify + a QA coordination call: the
    supervisor is the debuggable single arbitration point AND the bottleneck.
  - consensus    -> ~3x the resolution calls (three proposals per ticket) buys
    robustness on the contested ticket (T4) - accuracy under dispute, at a cost.
  - round-robin  -> zero coordination calls (dispatch has no LLM): peak throughput,
    but the generalist's T4 answer is weaker - no specialisation.
  - blackboard   -> coordination scales with rounds x specialists (the bidding
    chatter); great emergent fit, but note the maxRounds hard stop that exists
    only because self-terminating swarms are hard.

Extending to the full Sec.10.5 protocol: repeat this single trial N times and
average; add a strictly-sequential workload (where hierarchical's serialisation
stops being a handicap); and add an output-quality judge so "tickets resolved"
becomes "tickets resolved well". This class is the substrate that protocol runs on.

Simplification vs the TypeScript version: consensus/round-robin fan-out runs
SEQUENTIALLY here (PHP has no cheap in-process concurrency) - wall-ms honestly
reflects that; see the README's "Simplifications vs TypeScript" section.
TXT;

    /**
     * @return list<array{key: string, name: string, script: callable(): list<string>, run: callable(Llm, list<Ticket>, MetricsCollector): ArchetypeResult}>
     */
    public static function archetypes(): array
    {
        return [
            ['key' => 'hierarchical', 'name' => 'hierarchical', 'script' => Hierarchical::script(...), 'run' => Hierarchical::run(...)],
            ['key' => 'consensus', 'name' => 'consensus', 'script' => Consensus::script(...), 'run' => Consensus::run(...)],
            ['key' => 'roundrobin', 'name' => 'round-robin', 'script' => RoundRobin::script(...), 'run' => RoundRobin::run(...)],
            ['key' => 'blackboard', 'name' => 'blackboard', 'script' => Blackboard::script(...), 'run' => Blackboard::run(...)],
        ];
    }

    /**
     * @param list<Ticket> $tickets
     * @param (\Closure(list<string>): Llm)|null $makeLlm builds each archetype's
     *        client from its script; defaults to {@see LlmFactory::make()}
     * @return list<ArchetypeResult>
     */
    public static function runAll(array $tickets, Clock $clock, ?\Closure $makeLlm = null): array
    {
        $makeLlm ??= LlmFactory::make(...);
        $results = [];
        foreach (self::archetypes() as $spec) {
            $llm = $makeLlm(($spec['script'])());
            $metrics = new MetricsCollector($spec['name'], $clock);
            $results[] = ($spec['run'])($llm, $tickets, $metrics);
        }

        return $results;
    }

    /** @param list<ArchetypeResult> $results */
    public static function renderTable(array $results): string
    {
        $header = '| Archetype    | wall ms | LLM calls | coord calls | tokens | tickets resolved |';
        $rule = '| ------------ | ------- | --------- | ----------- | ------ | ---------------- |';
        $rows = array_map(static function (ArchetypeResult $r): string {
            $m = $r->metrics;

            return sprintf(
                '| %s | %s | %s | %s | %s | %s |',
                str_pad($r->name, 12),
                str_pad((string) (int) round($m->wallMs), 7, ' ', STR_PAD_LEFT),
                str_pad((string) $m->llmCalls, 9, ' ', STR_PAD_LEFT),
                str_pad((string) $m->coordCalls, 11, ' ', STR_PAD_LEFT),
                str_pad((string) $m->totalTokens, 6, ' ', STR_PAD_LEFT),
                str_pad((string) $m->ticketsResolved, 16, ' ', STR_PAD_LEFT),
            );
        }, $results);

        return implode("\n", array_merge([$header, $rule], $rows));
    }

    /** @return list<ArchetypeResult> */
    public static function run(Clock $clock): array
    {
        $results = self::runAll(Tickets::all(), $clock);
        echo self::renderTable($results) . PHP_EOL;
        echo self::CLOSING_NOTE . PHP_EOL;

        return $results;
    }
}
