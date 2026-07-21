<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Models;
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
final class EvaluatorOptimizer
{
    public const THRESHOLD = 85;
    public const MAX_ROUNDS = 5;

    private const GEN_SYSTEM = 'You are a punchy copywriter. Write ONE tagline for sparkling water aimed at '
        . 'programmers. Return plain text only.';
    private const EVAL_SYSTEM = 'You are a strict tagline evaluator. Score 0-100 against the rubric: '
        . '<= 8 words, mentions coding, has humor. Reply ONLY JSON '
        . '{"score":number,"rubric":{"concise":bool,"mentionsCoding":bool,"humor":bool},"notes":string}.';

    public function __construct(private readonly bool $silent = false)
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

        return array_reduce(
            $attempts,
            static fn (array $a, array $b): array => $b['score'] > $a['score'] ? $b : $a,
            $attempts[0],
        );
    }

    /** @return array{ok:true,value:array{score:int,rubric:array{concise:bool,mentionsCoding:bool,humor:bool},notes:string}}|array{ok:false,error:string} */
    public static function parseEvaluation(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (
            !is_array($value)
            || !isset($value['score'], $value['rubric'], $value['notes'])
            || !(is_int($value['score']) || is_float($value['score']))
            || $value['score'] < 0 || $value['score'] > 100
            || !is_array($value['rubric'])
            || !isset($value['rubric']['concise'], $value['rubric']['mentionsCoding'], $value['rubric']['humor'])
            || !is_bool($value['rubric']['concise'])
            || !is_bool($value['rubric']['mentionsCoding'])
            || !is_bool($value['rubric']['humor'])
            || !is_string($value['notes'])
        ) {
            return ['ok' => false, 'error' => 'expected {score, rubric:{concise,mentionsCoding,humor}, notes}'];
        }

        return ['ok' => true, 'value' => [
            'score' => (int) $value['score'],
            'rubric' => [
                'concise' => $value['rubric']['concise'],
                'mentionsCoding' => $value['rubric']['mentionsCoding'],
                'humor' => $value['rubric']['humor'],
            ],
            'notes' => $value['notes'],
        ]];
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{final:string,attempts:list<array{text:string,score:int}>,accepted:bool,stoppedOnOscillation:bool}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        /** @var list<array{text:string,score:int}> $attempts */
        $attempts = [];
        $feedback = '';
        $calls = 0;
        $stoppedOnOscillation = false;

        for ($round = 1; $round <= self::MAX_ROUNDS; $round++) {
            $genUser = 'Product: sparkling water for programmers.'
                . ($feedback !== '' ? " Improve on: {$feedback}" : '');
            $draft = trim($llm->complete(new LlmRequest(
                system: self::GEN_SYSTEM,
                user: $genUser,
                model: Models::default(),
            ))->text);
            $calls++;
            $tracer->trace("optimize r{$round}", $draft);

            $evalRes = $llm->complete(new LlmRequest(
                system: self::EVAL_SYSTEM,
                user: "Tagline: {$draft}",
                model: Models::small(),
                jsonMode: true,
            ));
            $calls++;
            $parsed = self::parseEvaluation($evalRes->text);
            if (!$parsed['ok']) {
                $tracer->trace('eval.error', $parsed['error']);
                break;
            }
            $attempts[] = ['text' => $draft, 'score' => $parsed['value']['score']];
            $tracer->trace(
                "evaluate r{$round}",
                array_merge(['score' => $parsed['value']['score']], $parsed['value']['rubric']),
            );

            if ($parsed['value']['score'] >= self::THRESHOLD) {
                $tracer->trace('accept', ['score' => $parsed['value']['score']]);

                return [
                    'title' => '06 - Evaluator-Optimizer (Sec 3.4.1)',
                    'summary' => "accepted \"{$draft}\" at round {$round} (score {$parsed['value']['score']})",
                    'lines' => $tracer->lines,
                    'calls' => $calls,
                    'data' => [
                        'final' => $draft,
                        'attempts' => $attempts,
                        'accepted' => true,
                        'stoppedOnOscillation' => false,
                    ],
                ];
            }

            if (self::isOscillating(array_map(static fn (array $a): int => $a['score'], $attempts))) {
                $stoppedOnOscillation = true;
                $tracer->trace('oscillation', 'two consecutive drops -> stop');
                break;
            }
            $feedback = $parsed['value']['notes'];
        }

        $best = self::bestAttempt($attempts);
        $tracer->trace('best-draft', ['score' => $best['score']]);

        return [
            'title' => '06 - Evaluator-Optimizer (Sec 3.4.1)',
            'summary' => "returned best draft \"{$best['text']}\" (score {$best['score']})",
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => [
                'final' => $best['text'],
                'attempts' => $attempts,
                'accepted' => false,
                'stoppedOnOscillation' => $stoppedOnOscillation,
            ],
        ];
    }
}
