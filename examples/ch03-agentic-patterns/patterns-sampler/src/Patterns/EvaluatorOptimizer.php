<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Models;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 06 - Evaluator-Optimizer (Sec 3.4.1).
 *
 * Scenario: a tagline for "sparkling water for programmers." Stricter than
 * Reflection: the generator and evaluator are SEPARATE agents on DIFFERENT
 * model tiers in live mode (default `flash` generator vs cheap `flash-lite`
 * evaluator). The evaluator returns itemised rubric scores (<= 8 words,
 * mentions coding, has humor); threshold = 85. Two must-haves are wired in:
 * oscillation detection (two consecutive score drops -> stop) and a
 * best-draft fallback.
 *
 * Mock path: scores 60 -> 78 -> 90 (accept).
 */
final readonly class EvaluatorOptimizer implements Pattern
{
    public const int THRESHOLD = 85;
    public const int MAX_ROUNDS = 5;

    private const string GEN_SYSTEM = 'You are a punchy copywriter. Write ONE tagline for sparkling water aimed at '
        . 'programmers. Return plain text only.';
    private const string EVAL_SYSTEM = 'You are a strict tagline evaluator. Score 0-100 against the rubric: '
        . '<= 8 words, mentions coding, has humor. Reply ONLY JSON '
        . '{"score":number,"rubric":{"concise":bool,"mentionsCoding":bool,"humor":bool},"notes":string}.';

    public function __construct(private bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            'Refreshing sparkling water crafted for the modern software developer who writes code daily.', // gen1
            '{"score":60,"rubric":{"concise":false,"mentionsCoding":true,"humor":false},"notes":"11 words; no humor"}',
            'Debug your thirst.', // gen2
            '{"score":78,"rubric":{"concise":true,"mentionsCoding":true,"humor":true},"notes":"punchy but coding link is thin"}',
            'Hydrate. Compile. Repeat.', // gen3
            '{"score":90,"rubric":{"concise":true,"mentionsCoding":true,"humor":true},"notes":"3 words, coding pun, playful"}',
        ];
    }

    /**
     * Two consecutive score drops (s[-3] > s[-2] > s[-1]) -> oscillating.
     *
     * @param list<int> $scores
     */
    public static function isOscillating(array $scores): bool
    {
        $n = count($scores);
        if ($n < 3) {
            return false;
        }

        return $scores[$n - 1] < $scores[$n - 2] && $scores[$n - 2] < $scores[$n - 3];
    }

    /**
     * Highest-scoring attempt (best-draft fallback).
     *
     * @param list<array{text:string,score:int}> $attempts
     * @return array{text:string,score:int}
     */
    public static function bestAttempt(array $attempts): array
    {
        if ($attempts === []) {
            throw new \RuntimeException('bestAttempt: none');
        }

        $best = $attempts[0];
        foreach ($attempts as $attempt) {
            if ($attempt['score'] > $best['score']) {
                $best = $attempt;
            }
        }

        return $best;
    }

    /** @return array{ok:true,value:array{score:int,rubric:array{concise:bool,mentionsCoding:bool,humor:bool},notes:string}}|array{ok:false,error:string} */
    public static function parseEvaluation(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $evaluation = self::extractEvaluation($decoded['value']);
        if ($evaluation === null) {
            return ['ok' => false, 'error' => 'expected {score, rubric:{concise,mentionsCoding,humor}, notes}'];
        }

        return ['ok' => true, 'value' => $evaluation];
    }

    /** @return array{score:int,rubric:array{concise:bool,mentionsCoding:bool,humor:bool},notes:string}|null */
    private static function extractEvaluation(mixed $value): ?array
    {
        if (!is_array($value) || !isset($value['score'], $value['rubric'], $value['notes'])) {
            return null;
        }
        if (!self::isValidScore($value['score']) || !is_string($value['notes'])) {
            return null;
        }
        $rubric = self::extractRubric($value['rubric']);
        if ($rubric === null) {
            return null;
        }

        return ['score' => (int) $value['score'], 'rubric' => $rubric, 'notes' => $value['notes']];
    }

    private static function isValidScore(mixed $score): bool
    {
        return (is_int($score) || is_float($score)) && $score >= 0 && $score <= 100;
    }

    /** @return array{concise:bool,mentionsCoding:bool,humor:bool}|null */
    private static function extractRubric(mixed $rubric): ?array
    {
        if (
            !is_array($rubric)
            || !isset($rubric['concise'], $rubric['mentionsCoding'], $rubric['humor'])
            || !is_bool($rubric['concise'])
            || !is_bool($rubric['mentionsCoding'])
            || !is_bool($rubric['humor'])
        ) {
            return null;
        }

        return [
            'concise' => $rubric['concise'],
            'mentionsCoding' => $rubric['mentionsCoding'],
            'humor' => $rubric['humor'],
        ];
    }

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, attempts: list<array{text: string, score: int}>, accepted: bool, stoppedOnOscillation: bool}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $attempts = [];
        $feedback = '';
        $calls = 0;

        for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
            $outcome = $this->runRound($llm, $tracer, $round, $feedback);
            $calls += 2;
            if ($outcome === null) {
                break;
            }
            $attempts[] = ['text' => $outcome['draft'], 'score' => $outcome['score']];

            if ($outcome['score'] >= self::THRESHOLD) {
                return self::accept($tracer, $calls, $attempts, $outcome);
            }
            if (self::checkOscillation($tracer, $attempts)) {
                return self::fallBackToBest($tracer, $calls, $attempts, true);
            }
            $feedback = $outcome['notes'];
        }

        return self::fallBackToBest($tracer, $calls, $attempts, false);
    }

    /**
     * One generate+evaluate round. Returns null on a parse failure (the
     * caller stops iterating and falls back to the best draft seen).
     *
     * @return array{draft:string,score:int,notes:string,round:int}|null
     */
    private function runRound(Llm $llm, Tracer $tracer, int $round, string $feedback): ?array
    {
        $draft = $this->generate($llm, $tracer, $round, $feedback);
        $parsed = $this->evaluate($llm, $tracer, $round, $draft);
        if (!$parsed['ok']) {
            return null;
        }

        return [
            'draft' => $draft,
            'score' => $parsed['value']['score'],
            'notes' => $parsed['value']['notes'],
            'round' => $round,
        ];
    }

    /**
     * @param list<array{text:string,score:int}> $attempts
     * @param array{draft:string,score:int,notes:string,round:int} $outcome
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, attempts: list<array{text: string, score: int}>, accepted: bool, stoppedOnOscillation: bool}}
     */
    private static function accept(Tracer $tracer, int $calls, array $attempts, array $outcome): array
    {
        $tracer->trace('accept', ['score' => $outcome['score']]);
        $data = ['final' => $outcome['draft'], 'attempts' => $attempts, 'accepted' => true, 'stoppedOnOscillation' => false];
        $summary = "accepted \"{$outcome['draft']}\" at round {$outcome['round']} (score {$outcome['score']})";

        return self::result($tracer, $calls, $summary, $data);
    }

    /**
     * @param list<array{text:string,score:int}> $attempts
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, attempts: list<array{text: string, score: int}>, accepted: bool, stoppedOnOscillation: bool}}
     */
    private static function fallBackToBest(Tracer $tracer, int $calls, array $attempts, bool $stoppedOnOscillation): array
    {
        $best = self::bestAttempt($attempts);
        $tracer->trace('best-draft', ['score' => $best['score']]);
        $data = [
            'final' => $best['text'],
            'attempts' => $attempts,
            'accepted' => false,
            'stoppedOnOscillation' => $stoppedOnOscillation,
        ];

        return self::result($tracer, $calls, "returned best draft \"{$best['text']}\" (score {$best['score']})", $data);
    }

    /**
     * Two consecutive score drops -> trace and signal "stop".
     *
     * @param list<array{text:string,score:int}> $attempts
     */
    private static function checkOscillation(Tracer $tracer, array $attempts): bool
    {
        if (!self::isOscillating(array_map(static fn (array $a): int => $a['score'], $attempts))) {
            return false;
        }
        $tracer->trace('oscillation', 'two consecutive drops -> stop');

        return true;
    }

    /** One generator call for round `$round`, traced. */
    private function generate(Llm $llm, Tracer $tracer, int $round, string $feedback): string
    {
        $genUser = 'Product: sparkling water for programmers.'
            . ($feedback !== '' ? " Improve on: {$feedback}" : '');
        $draft = trim($llm->complete(new LlmRequest(
            system: self::GEN_SYSTEM,
            user: $genUser,
            model: Models::default(),
        ))->text);
        $tracer->trace("optimize r{$round}", $draft);

        return $draft;
    }

    /**
     * One evaluator call for round `$round`, traced either way.
     *
     * @return array{ok:true,value:array{score:int,rubric:array{concise:bool,mentionsCoding:bool,humor:bool},notes:string}}|array{ok:false,error:string}
     */
    private function evaluate(Llm $llm, Tracer $tracer, int $round, string $draft): array
    {
        $evalRes = $llm->complete(new LlmRequest(
            system: self::EVAL_SYSTEM,
            user: "Tagline: {$draft}",
            model: Models::small(),
            jsonMode: true,
        ));
        $parsed = self::parseEvaluation($evalRes->text);
        if (!$parsed['ok']) {
            $tracer->trace('eval.error', $parsed['error']);

            return $parsed;
        }
        $tracer->trace(
            "evaluate r{$round}",
            array_merge(['score' => $parsed['value']['score']], $parsed['value']['rubric']),
        );

        return $parsed;
    }

    /**
     * @param array{final:string,attempts:list<array{text:string,score:int}>,accepted:bool,stoppedOnOscillation:bool} $data
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, attempts: list<array{text: string, score: int}>, accepted: bool, stoppedOnOscillation: bool}}
     */
    private static function result(Tracer $tracer, int $calls, string $summary, array $data): array
    {
        return [
            'title' => '06 - Evaluator-Optimizer (Sec 3.4.1)',
            'summary' => $summary,
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => $data,
        ];
    }
}
