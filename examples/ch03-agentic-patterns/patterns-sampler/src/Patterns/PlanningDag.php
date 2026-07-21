<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 04 - Planning / plan-as-DAG (Sec 3.3.3).
 *
 * Scenario: a one-page Lisbon trip brief. A planner LLM emits steps with
 * deps -- A flights, B hotel, C weather (all independent) -> D itinerary
 * (deps A,B,C). A ready-set scheduler runs the independent branch.
 * **PHP simplification**: the ready set runs SEQUENTIALLY, not concurrently
 * (the TypeScript original uses `Promise.all`; PHP has no cheap in-process
 * parallelism, so `curl_multi` is deliberately not introduced here -- see the
 * README's Simplifications section). C returns a storm warning, so
 * shouldReplan() fires and the planner swaps the outdoor day for museums --
 * exactly ONE replan round, then the plan completes. The lesson (run
 * independent work concurrently when you can, but don't cling to a stale
 * plan) survives the sequential substitution; only wall-clock cost differs.
 */
final class PlanningDag
{
    private const PLANNER_SYSTEM = 'You are a trip planner. Emit a DAG of steps as JSON '
        . '{"steps":[{"id","deps","kind"}]}. kinds: flights, hotel, weather, itinerary-outdoor, itinerary-museum. '
        . 'The itinerary depends on flights, hotel and weather. If the weather is bad, prefer an indoor '
        . '(museum) itinerary.';

    private const VALID_KINDS = ['flights', 'hotel', 'weather', 'itinerary-outdoor', 'itinerary-museum'];

    public function __construct(private readonly bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            // initial plan: outdoor itinerary depends on A,B,C
            '{"steps":[{"id":"A","deps":[],"kind":"flights"},{"id":"B","deps":[],"kind":"hotel"},'
                . '{"id":"C","deps":[],"kind":"weather"},{"id":"D","deps":["A","B","C"],"kind":"itinerary-outdoor"}]}',
            // replan after the storm: swap the outdoor day for museums
            '{"steps":[{"id":"A","deps":[],"kind":"flights"},{"id":"B","deps":[],"kind":"hotel"},'
                . '{"id":"C","deps":[],"kind":"weather"},{"id":"D","deps":["A","B","C"],"kind":"itinerary-museum"}]}',
        ];
    }

    /** Simulated data sources -- deterministic, no LLM. C injects a storm. */
    public static function act(string $kind): string
    {
        return match ($kind) {
            'flights' => 'TAP TP1234, 320 EUR round-trip',
            'hotel' => 'Hotel Baixa, 95 EUR/night',
            'weather' => 'STORM warning: heavy rain Tuesday',
            'itinerary-outdoor' => 'Belem riverside walk + Sao Jorge viewpoints (outdoor)',
            'itinerary-museum' => 'Gulbenkian + National Tile Museum (indoor)',
            default => throw new \InvalidArgumentException("unknown kind: {$kind}"),
        };
    }

    /**
     * Steps whose deps are all satisfied and which have not run yet.
     *
     * @param list<array{id:string,deps:list<string>,kind:string}> $steps
     * @param array<string,string> $done set of finished step ids (id => observation)
     * @return list<array{id:string,deps:list<string>,kind:string}>
     */
    public static function readySet(array $steps, array $done): array
    {
        return array_values(array_filter(
            $steps,
            static fn (array $s): bool => !isset($done[$s['id']])
                && array_reduce($s['deps'], static fn (bool $ok, string $d): bool => $ok && isset($done[$d]), true),
        ));
    }

    /** A surprising observation that invalidates the current plan. */
    public static function shouldReplan(string $observation): bool
    {
        return preg_match('/storm/i', $observation) === 1;
    }

    /**
     * @return array{ok:true,value:list<array{id:string,deps:list<string>,kind:string}>}|array{ok:false,error:string}
     */
    public static function parsePlan(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (!is_array($value) || !isset($value['steps']) || !is_array($value['steps'])) {
            return ['ok' => false, 'error' => 'expected {steps: [...]}'];
        }
        $steps = [];
        foreach ($value['steps'] as $s) {
            if (
                !is_array($s) || !isset($s['id'], $s['deps'], $s['kind'])
                || !is_string($s['id']) || !is_array($s['deps']) || !is_string($s['kind'])
                || !in_array($s['kind'], self::VALID_KINDS, true)
            ) {
                return ['ok' => false, 'error' => 'steps[]: expected {id:string, deps:string[], kind:enum}'];
            }
            $steps[] = ['id' => $s['id'], 'deps' => array_values($s['deps']), 'kind' => $s['kind']];
        }

        return ['ok' => true, 'value' => $steps];
    }

    /** @return list<array{id:string,deps:list<string>,kind:string}> */
    private static function plan(Llm $llm, string $user): array
    {
        $res = $llm->complete(new LlmRequest(system: self::PLANNER_SYSTEM, user: $user, jsonMode: true));
        $parsed = self::parsePlan($res->text);
        if (!$parsed['ok']) {
            throw new \RuntimeException("planner returned bad plan: {$parsed['error']}");
        }

        return $parsed['value'];
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{order:list<string>,replans:int,done:array<string,string>}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $steps = self::plan($llm, 'Plan a 1-page Lisbon trip brief.');
        $tracer->trace('plan', implode(', ', array_map(
            static fn (array $s): string => "{$s['id']}({$s['kind']})",
            $steps,
        )));

        /** @var array<string,string> $done */
        $done = [];
        $order = [];
        $replans = 0;
        $llmCalls = 1;

        while (count($done) < count($steps)) {
            $ready = self::readySet($steps, $done);
            if ($ready === []) {
                break; // dependency deadlock guard
            }
            $tracer->trace('schedule', ['ready' => array_map(static fn (array $s): string => $s['id'], $ready)]);

            // Sequential fan-out (PHP simplification -- see class docblock).
            $results = [];
            foreach ($ready as $s) {
                $results[] = [$s, self::act($s['kind'])];
            }

            $replanned = false;
            foreach ($results as [$s, $obs]) {
                $done[$s['id']] = $obs;
                $order[] = $s['id'];
                $tracer->trace("run {$s['id']}", $obs);

                if (self::shouldReplan($obs) && $replans === 0) {
                    $replans++;
                    $replanned = true;
                    $tracer->trace('replan', 'storm detected -> revise itinerary');
                    $steps = self::plan(
                        $llm,
                        "Observed: {$obs}. Revise the itinerary step to be indoor. Keep A,B,C as done.",
                    );
                    $llmCalls++;
                    break; // recompute ready set against the revised plan
                }
            }
            if ($replanned) {
                continue;
            }
        }

        return [
            'title' => '04 - Planning / plan-as-DAG (Sec 3.3.3)',
            'summary' => 'completed ' . count($order) . " steps with {$replans} replan(s)",
            'lines' => $tracer->lines,
            'calls' => $llmCalls,
            'data' => ['order' => $order, 'replans' => $replans, 'done' => $done],
        ];
    }
}
