<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Clock;
use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Models;
use AgenticAi\Ch03\PatternsSampler\RealClock;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 07 - Dynamic Routing (Sec 3.4.2).
 *
 * Scenario: a batch of three tasks of different difficulty -- "2+2?"
 * (trivial), "summarise this paragraph" (standard), "prove sqrt(2) is
 * irrational" (hard). A cheap classifier LLM labels each task's difficulty as
 * JSON; a route map sends trivial->flash-lite, standard->flash,
 * hard->gemini-2.5-pro; each task then runs on its routed model. A per-task
 * table reports difficulty, model, latency (measured with an INJECTED clock)
 * and a token estimate -- making the "the router must be faster than it
 * saves" point concrete.
 */
final class DynamicRouting implements Pattern
{
    private const CLASSIFIER_SYSTEM = 'You are a fast difficulty classifier. Reply ONLY JSON '
        . '{"difficulty":"trivial|standard|hard"}.';
    private const SOLVER_SYSTEM = 'Answer the task as directly as possible.';

    private const TASKS = [
        '2+2?',
        'Summarise this paragraph: quality in agentic systems lives in the workflow around the model, '
            . 'not the model alone.',
        'Prove that the square root of 2 is irrational.',
    ];

    public function __construct(
        private readonly Clock $clock = new RealClock(),
        private readonly bool $silent = false,
    ) {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            '{"difficulty":"trivial"}',
            '4',
            '{"difficulty":"standard"}',
            'Agentic quality comes from the workflow around the model, not the model by itself.',
            '{"difficulty":"hard"}',
            'Assume sqrt2 = a/b in lowest terms; then a^2 = 2b^2, so a is even (a=2k); then b^2 = 2k^2, '
                . 'so b is even too -- contradicting lowest terms. Hence sqrt2 is irrational.',
        ];
    }

    /** The static route map: difficulty -> model tier. */
    public static function routeFor(string $difficulty): string
    {
        return match ($difficulty) {
            'trivial' => Models::small(),
            'standard' => Models::default(),
            'hard' => Models::frontier(),
            default => throw new \InvalidArgumentException("unknown difficulty: {$difficulty}"),
        };
    }

    /** @return array{ok:true,value:array{difficulty:string}}|array{ok:false,error:string} */
    public static function parseDifficulty(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (
            !is_array($value) || !isset($value['difficulty']) || !is_string($value['difficulty'])
            || !in_array($value['difficulty'], ['trivial', 'standard', 'hard'], true)
        ) {
            return ['ok' => false, 'error' => 'difficulty: expected one of trivial|standard|hard'];
        }

        return ['ok' => true, 'value' => ['difficulty' => $value['difficulty']]];
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{rows:list<array{task:string,difficulty:string,model:string,latencyMs:float,tokens:int}>}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $rows = [];
        $calls = 0;

        foreach (self::TASKS as $task) {
            [$row, $taskCalls] = $this->runTask($llm, $tracer, $task);
            $rows[] = $row;
            $calls += $taskCalls;
        }

        self::printReport($tracer, $rows);
        $modelTiers = count(array_unique(array_map(static fn (array $r): string => $r['model'], $rows)));

        return [
            'title' => '07 - Dynamic Routing (Sec 3.4.2)',
            'summary' => 'routed ' . count($rows) . " tasks across {$modelTiers} model tiers",
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => ['rows' => $rows],
        ];
    }

    /**
     * Classify, route and solve one task; returns the report row and the LLM
     * calls it used (classifier + solver = 2).
     *
     * @return array{0: array{task:string,difficulty:string,model:string,latencyMs:float,tokens:int}, 1: int}
     */
    private function runTask(Llm $llm, Tracer $tracer, string $task): array
    {
        $classification = self::classify($llm, $tracer, $task);
        $row = $this->solve($llm, $tracer, $task, $classification);

        return [$row, 2];
    }

    /**
     * Cheap classifier at the door: picks the difficulty and routes it to a
     * model tier, traced.
     *
     * @return array{difficulty:string,model:string}
     */
    private static function classify(Llm $llm, Tracer $tracer, string $task): array
    {
        $cls = $llm->complete(new LlmRequest(
            system: self::CLASSIFIER_SYSTEM,
            user: $task,
            model: Models::small(),
            jsonMode: true,
        ));
        $parsed = self::parseDifficulty($cls->text);
        if (!$parsed['ok']) {
            throw new \RuntimeException("classifier: {$parsed['error']}");
        }
        $difficulty = $parsed['value']['difficulty'];
        $model = self::routeFor($difficulty);
        $tracer->trace('route', ['task' => substr($task, 0, 24), 'difficulty' => $difficulty, 'model' => $model]);

        return ['difficulty' => $difficulty, 'model' => $model];
    }

    /**
     * Runs the routed model, timing with the injected clock, traced.
     *
     * @param array{difficulty:string,model:string} $classification
     * @return array{task:string,difficulty:string,model:string,latencyMs:float,tokens:int}
     */
    private function solve(Llm $llm, Tracer $tracer, string $task, array $classification): array
    {
        $model = $classification['model'];
        $t0 = $this->clock->nowMs();
        $ans = $llm->complete(new LlmRequest(system: self::SOLVER_SYSTEM, user: $task, model: $model));
        $t1 = $this->clock->nowMs();
        $tokens = $ans->promptTokens + $ans->completionTokens;
        $latencyMs = $t1 - $t0;
        $tracer->trace('answer', [
            'model' => $model,
            'latencyMs' => $latencyMs,
            'tokens' => $tokens,
            'text' => substr($ans->text, 0, 40),
        ]);

        $row = [
            'task' => $task,
            'difficulty' => $classification['difficulty'],
            'model' => $model,
            'latencyMs' => $latencyMs,
            'tokens' => $tokens,
        ];

        return [$row, 2];
    }

    /** @param list<array{task:string,difficulty:string,model:string,latencyMs:float,tokens:int}> $rows */
    private static function printReport(Tracer $tracer, array $rows): void
    {
        $tracer->trace('report', 'difficulty | model | latencyMs | tokens');
        foreach ($rows as $r) {
            $tracer->trace(
                'row',
                str_pad($r['difficulty'], 8) . " | {$r['model']} | {$r['latencyMs']} | {$r['tokens']}",
            );
        }
    }
}
