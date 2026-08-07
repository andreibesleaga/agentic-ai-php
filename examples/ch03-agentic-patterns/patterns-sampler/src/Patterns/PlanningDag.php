<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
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
final readonly class PlanningDag implements Pattern
{
    private const string PLANNER_SYSTEM = 'You are a trip planner. Emit a DAG of steps as JSON '
        . '{"steps":[{"id","deps","kind"}]}. kinds: flights, hotel, weather, itinerary-outdoor, itinerary-museum. '
        . 'The itinerary depends on flights, hotel and weather. If the weather is bad, prefer an indoor '
        . '(museum) itinerary.';

    private const array VALID_KINDS = ['flights', 'hotel', 'weather', 'itinerary-outdoor', 'itinerary-museum'];

    public function __construct(private bool $silent = false)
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
            $step = self::parseStepEntry($s);
            if ($step === null) {
                return ['ok' => false, 'error' => 'steps[]: expected {id:string, deps:string[], kind:enum}'];
            }
            $steps[] = $step;
        }

        return ['ok' => true, 'value' => $steps];
    }

    /** @return array{id:string,deps:list<string>,kind:string}|null */
    private static function parseStepEntry(mixed $s): ?array
    {
        if (!self::hasStepShape($s)) {
            return null;
        }

        $deps = self::parseDeps($s['deps']);
        if ($deps === null) {
            return null;
        }

        return ['id' => $s['id'], 'deps' => $deps, 'kind' => $s['kind']];
    }

    /**
     * The zod-analogue shape check (id/kind present and typed, kind a valid
     * enum member) -- everything except the recursive deps check, which
     * `parseDeps()` owns.
     *
     * @phpstan-assert-if-true array{id:string,deps:array<array-key,mixed>,kind:string} $s
     */
    private static function hasStepShape(mixed $s): bool
    {
        return is_array($s) && isset($s['id'], $s['deps'], $s['kind'])
            && is_string($s['id']) && is_array($s['deps']) && is_string($s['kind'])
            && in_array($s['kind'], self::VALID_KINDS, true);
    }

    /**
     * @param array<array-key,mixed> $deps
     * @return list<string>|null
     */
    private static function parseDeps(array $deps): ?array
    {
        $result = [];
        foreach ($deps as $dep) {
            if (!is_string($dep)) {
                return null;
            }
            $result[] = $dep;
        }

        return $result;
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

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{order: list<string>, replans: int, done: array<string, string>}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $steps = self::plan($llm, 'Plan a 1-page Lisbon trip brief.');
        self::tracePlan($tracer, $steps);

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
            $batch = $this->runReadyBatch($llm, $tracer, $ready, $replans);
            $done = [...$done, ...$batch['done']];
            $order = [...$order, ...$batch['order']];
            $llmCalls += $batch['calls'];
            if ($batch['steps'] !== null) {
                $replans++;
                $steps = $batch['steps'];
            }
        }

        return self::result($tracer, $llmCalls, ['order' => $order, 'replans' => $replans, 'done' => $done]);
    }

    /** @param list<array{id:string,deps:list<string>,kind:string}> $steps */
    private static function tracePlan(Tracer $tracer, array $steps): void
    {
        $tracer->trace('plan', implode(', ', array_map(
            static fn (array $s): string => "{$s['id']}({$s['kind']})",
            $steps,
        )));
    }

    /**
     * @param array{order:list<string>,replans:int,done:array<string,string>} $data
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{order: list<string>, replans: int, done: array<string, string>}}
     */
    private static function result(Tracer $tracer, int $calls, array $data): array
    {
        return [
            'title' => '04 - Planning / plan-as-DAG (Sec 3.3.3)',
            'summary' => 'completed ' . count($data['order']) . " steps with {$data['replans']} replan(s)",
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => $data,
        ];
    }

    /**
     * Executes one ready batch sequentially (PHP simplification -- see class
     * docblock). Stops early and requests a replan the moment a storm is
     * observed, same as the original two-loop version: results for any
     * not-yet-reached ready items in that batch are simply never produced,
     * exactly as they were computed-but-discarded before.
     *
     * @param list<array{id:string,deps:list<string>,kind:string}> $ready
     * @return array{done:array<string,string>,order:list<string>,steps:?list<array{id:string,deps:list<string>,kind:string}>,calls:int}
     */
    private function runReadyBatch(Llm $llm, Tracer $tracer, array $ready, int $replans): array
    {
        $done = [];
        $order = [];
        foreach ($ready as $s) {
            $obs = self::act($s['kind']);
            $done[$s['id']] = $obs;
            $order[] = $s['id'];
            $tracer->trace("run {$s['id']}", $obs);

            if (self::shouldReplan($obs) && $replans === 0) {
                $tracer->trace('replan', 'storm detected -> revise itinerary');
                $steps = self::plan(
                    $llm,
                    "Observed: {$obs}. Revise the itinerary step to be indoor. Keep A,B,C as done.",
                );

                return ['done' => $done, 'order' => $order, 'steps' => $steps, 'calls' => 1];
            }
        }

        return ['done' => $done, 'order' => $order, 'steps' => null, 'calls' => 0];
    }
}
