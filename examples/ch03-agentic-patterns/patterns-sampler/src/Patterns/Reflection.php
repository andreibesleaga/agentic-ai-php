<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 02 - Reflection (Sec 3.3.1).
 *
 * Scenario: write a 2-sentence product blurb for a TypeScript ORM. A generator
 * drafts; a critic (same model, second hat) scores it as JSON {score, notes}
 * against an itemised 3-point rubric (mentions type-safety, <= 40 words, no
 * clichés from a blocklist). Loop cap = 3 passes; if the cap is hit without
 * crossing the threshold, fall back to the best-of-N draft.
 *
 * Mock path: draft1 -> score 55 + notes -> draft2 -> score 92 -> return draft2.
 */
final class Reflection
{
    public const THRESHOLD = 85;
    public const MAX_PASSES = 3;
    public const CLICHES = ['game-changer', 'cutting-edge', 'revolutionary', 'seamless', 'buttery-smooth'];

    private const GEN_SYSTEM = 'You write concise developer marketing copy. Write a 2-sentence product blurb. '
        . 'Return plain text only.';

    public function __construct(private readonly bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            // draft1 -- too long, contains a cliché
            'Our seamless TypeScript ORM is a game-changer that revolutionises data access '
                . 'for teams building ambitious applications at scale everywhere.',
            // critic1
            '{"score":55,"notes":"over 40 words; uses clichés (seamless, game-changer); '
                . 'does not name type-safety"}',
            // draft2 -- tight, type-safe, no clichés
            'A type-safe TypeScript ORM with fully inferred queries. Catch schema mistakes '
                . 'at compile time, not in production.',
            // critic2
            '{"score":92,"notes":"mentions type-safety, 20 words, no clichés"}',
        ];
    }

    private static function criticSystem(): string
    {
        return 'You are a strict copy critic. Score the blurb 0-100 against this rubric: '
            . '(1) explicitly mentions type-safety, (2) at most 40 words, (3) none of these clichés: '
            . implode(', ', self::CLICHES) . '. Reply ONLY JSON {"score":number,"notes":string}.';
    }

    /**
     * Hand-written validator: score in [0,100], notes a string.
     *
     * @return array{ok:true,value:array{score:int,notes:string}}|array{ok:false,error:string}
     */
    public static function parseCritique(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (
            !is_array($value)
            || !isset($value['score'], $value['notes'])
            || !(is_int($value['score']) || is_float($value['score']))
            || $value['score'] < 0 || $value['score'] > 100
            || !is_string($value['notes'])
        ) {
            return ['ok' => false, 'error' => 'expected {score: 0..100, notes: string}'];
        }

        return ['ok' => true, 'value' => ['score' => (int) $value['score'], 'notes' => $value['notes']]];
    }

    /**
     * best-of-N fallback: the highest-scoring draft seen.
     *
     * @param list<array{text:string,score:int}> $drafts
     * @return array{text:string,score:int}
     */
    public static function bestOf(array $drafts): array
    {
        if ($drafts === []) {
            throw new \RuntimeException('bestOf: no drafts');
        }

        return array_reduce(
            $drafts,
            static fn (array $a, array $b): array => $b['score'] > $a['score'] ? $b : $a,
            $drafts[0],
        );
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{final:string,drafts:list<array{text:string,score:int}>,hitThreshold:bool}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $task = 'Write a 2-sentence blurb for a new type-safe TypeScript ORM.';
        /** @var list<array{text:string,score:int}> $drafts */
        $drafts = [];
        $critique = '';
        $calls = 0;

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            $genUser = "Task: {$task}\n"
                . ($critique !== '' ? "Fix these problems from the last draft: {$critique}" : 'First draft.');
            $draft = trim($llm->complete(new LlmRequest(system: self::GEN_SYSTEM, user: $genUser))->text);
            $calls++;
            $tracer->trace("generate p{$pass}", $draft);

            $critRes = $llm->complete(new LlmRequest(
                system: self::criticSystem(),
                user: "Blurb: {$draft}",
                jsonMode: true,
            ));
            $calls++;
            $parsed = self::parseCritique($critRes->text);
            if (!$parsed['ok']) {
                $tracer->trace('critic.error', $parsed['error']);
                break;
            }
            $drafts[] = ['text' => $draft, 'score' => $parsed['value']['score']];
            $tracer->trace("critique p{$pass}", $parsed['value']);

            if ($parsed['value']['score'] >= self::THRESHOLD) {
                $tracer->trace('accept', ['score' => $parsed['value']['score']]);

                return [
                    'title' => '02 - Reflection (Sec 3.3.1)',
                    'summary' => "accepted at pass {$pass}, score {$parsed['value']['score']}",
                    'lines' => $tracer->lines,
                    'calls' => $calls,
                    'data' => ['final' => $draft, 'drafts' => $drafts, 'hitThreshold' => true],
                ];
            }
            $critique = $parsed['value']['notes'];
        }

        $best = self::bestOf($drafts);
        $tracer->trace('best-of-N', ['score' => $best['score']]);

        return [
            'title' => '02 - Reflection (Sec 3.3.1)',
            'summary' => "cap hit; returned best-of-N (score {$best['score']})",
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => ['final' => $best['text'], 'drafts' => $drafts, 'hitThreshold' => false],
        ];
    }
}
