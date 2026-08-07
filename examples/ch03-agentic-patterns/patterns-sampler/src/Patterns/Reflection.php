<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\TraceLine;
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
final readonly class Reflection implements Pattern
{
    public const int THRESHOLD = 85;
    public const int MAX_PASSES = 3;
    public const array CLICHES = ['game-changer', 'cutting-edge', 'revolutionary', 'seamless', 'buttery-smooth'];

    private const string GEN_SYSTEM = 'You write concise developer marketing copy. Write a 2-sentence product blurb. '
        . 'Return plain text only.';
    private const string TASK = 'Write a 2-sentence blurb for a new type-safe TypeScript ORM.';

    public function __construct(private bool $silent = false)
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
        $critique = self::extractCritique($decoded['value']);
        if ($critique === null) {
            return ['ok' => false, 'error' => 'expected {score: 0..100, notes: string}'];
        }

        return ['ok' => true, 'value' => $critique];
    }

    /** @return array{score:int,notes:string}|null */
    private static function extractCritique(mixed $value): ?array
    {
        if (!is_array($value) || !isset($value['score'], $value['notes']) || !is_string($value['notes'])) {
            return null;
        }
        if (!self::isValidScore($value['score'])) {
            return null;
        }

        return ['score' => (int) $value['score'], 'notes' => $value['notes']];
    }

    private static function isValidScore(mixed $score): bool
    {
        return (is_int($score) || is_float($score)) && $score >= 0 && $score <= 100;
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

        $best = $drafts[0];
        foreach ($drafts as $draft) {
            if ($draft['score'] > $best['score']) {
                $best = $draft;
            }
        }

        return $best;
    }

    /** @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, drafts: list<array{text: string, score: int}>, hitThreshold: bool}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $drafts = [];
        $critiqueNotes = '';
        $calls = 0;

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            $result = $this->runPass($llm, $tracer, $pass, $critiqueNotes);
            $calls += 2;
            if ($result === null) {
                break;
            }
            $drafts[] = ['text' => $result['draft'], 'score' => $result['score']];
            if ($result['score'] >= self::THRESHOLD) {
                return self::accept($tracer, $calls, $drafts, $result);
            }
            $critiqueNotes = $result['notes'];
        }

        return self::fallBackToBest($tracer, $calls, $drafts);
    }

    /**
     * @param list<array{text:string,score:int}> $drafts
     * @param array{draft:string,score:int,notes:string,pass:int} $result
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, drafts: list<array{text: string, score: int}>, hitThreshold: bool}}
     */
    private static function accept(Tracer $tracer, int $calls, array $drafts, array $result): array
    {
        $tracer->trace('accept', ['score' => $result['score']]);
        $data = ['final' => $result['draft'], 'drafts' => $drafts, 'hitThreshold' => true];
        $summary = "accepted at pass {$result['pass']}, score {$result['score']}";

        return self::result($tracer, $calls, $summary, $data);
    }

    /**
     * @param list<array{text:string,score:int}> $drafts
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, drafts: list<array{text: string, score: int}>, hitThreshold: bool}}
     */
    private static function fallBackToBest(Tracer $tracer, int $calls, array $drafts): array
    {
        $best = self::bestOf($drafts);
        $tracer->trace('best-of-N', ['score' => $best['score']]);
        $data = ['final' => $best['text'], 'drafts' => $drafts, 'hitThreshold' => false];

        return self::result($tracer, $calls, "cap hit; returned best-of-N (score {$best['score']})", $data);
    }

    /**
     * One generate+critique pass. Returns null on a parse failure (the
     * caller stops iterating and falls back to best-of-N), otherwise the
     * draft, its score, and the critic's notes for the next pass's prompt.
     *
     * @return array{draft:string,score:int,notes:string,pass:int}|null
     */
    private function runPass(Llm $llm, Tracer $tracer, int $pass, string $critiqueNotes): ?array
    {
        $draft = $this->generate($llm, $tracer, $pass, $critiqueNotes);
        $parsed = $this->critique($llm, $tracer, $pass, $draft);
        if (!$parsed['ok']) {
            return null;
        }

        return [
            'draft' => $draft,
            'score' => $parsed['value']['score'],
            'notes' => $parsed['value']['notes'],
            'pass' => $pass,
        ];
    }

    /** One generator call for pass `$pass`, traced. */
    private function generate(Llm $llm, Tracer $tracer, int $pass, string $critiqueNotes): string
    {
        $genUser = 'Task: ' . self::TASK . "\n"
            . ($critiqueNotes !== '' ? "Fix these problems from the last draft: {$critiqueNotes}" : 'First draft.');
        $draft = trim($llm->complete(new LlmRequest(system: self::GEN_SYSTEM, user: $genUser))->text);
        $tracer->trace("generate p{$pass}", $draft);

        return $draft;
    }

    /**
     * One critic call for pass `$pass`, traced either way.
     *
     * @return array{ok:true,value:array{score:int,notes:string}}|array{ok:false,error:string}
     */
    private function critique(Llm $llm, Tracer $tracer, int $pass, string $draft): array
    {
        $critRes = $llm->complete(new LlmRequest(system: self::criticSystem(), user: "Blurb: {$draft}", jsonMode: true));
        $parsed = self::parseCritique($critRes->text);
        if (!$parsed['ok']) {
            $tracer->trace('critic.error', $parsed['error']);

            return $parsed;
        }
        $tracer->trace("critique p{$pass}", $parsed['value']);

        return $parsed;
    }

    /**
     * @param array{final:string,drafts:list<array{text:string,score:int}>,hitThreshold:bool} $data
     * @return array{title: string, summary: string, lines: list<TraceLine>, calls: int, data: array{final: string, drafts: list<array{text: string, score: int}>, hitThreshold: bool}}
     */
    private static function result(Tracer $tracer, int $calls, string $summary, array $data): array
    {
        return [
            'title' => '02 - Reflection (Sec 3.3.1)',
            'summary' => $summary,
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => $data,
        ];
    }
}
