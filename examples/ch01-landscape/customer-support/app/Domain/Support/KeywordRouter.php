<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The offline classifier — and the teaching point of the whole example.
 *
 * A supervisor is not a framework: it is a classifier plus a dispatch table.
 * This is the classifier when there is no model, and it is a **table, not an
 * if/elseif ladder**. {@see KEYWORDS} maps each domain to the substrings that
 * vote for it, the domain with the most votes wins, ties break toward the first
 * domain in the table, and a message that matches nothing goes to the
 * generalist. Adding a domain is a data edit, not a code edit.
 *
 * Pure: no framework, no I/O, no clock, no `env()`. That is what makes it the
 * safe fallback for every arm of the LLM seam.
 */
final class KeywordRouter implements Router
{
    /**
     * Lower-cased substrings. Order matters twice: the first domain wins a tie,
     * and the matched keywords are reported in table order.
     *
     * @var array<string, list<string>>
     */
    public const array KEYWORDS = [
        'billing' => [
            'refund',
            'payment',
            'invoice',
            'billed',
            'billing',
            'overcharged',
            'order',
            'receipt',
            'dispute',
            'money back',
            'credit card',
        ],
        'technical' => [
            'broken',
            'cracked',
            'shattered',
            'screen',
            'battery',
            'overheating',
            'defect',
            'damaged',
            'not working',
            "won't turn on",
            'hardware',
            'replace',
            'repair',
            'technician',
            'appointment',
            'on-site',
            'visit',
            'schedule',
        ],
        'triage' => [
            'warranty',
            'coverage',
            'covered',
            'expire',
            'policy',
            'manual',
            'how do i',
            'what is',
            'question',
        ],
    ];

    /** The offline confidence rule, spelled out so the number is never mysterious. */
    public const float BASE_CONFIDENCE = 0.5;

    public const float PER_KEYWORD_CONFIDENCE = 0.15;

    public const float MAX_CONFIDENCE = 0.95;

    public const float NO_MATCH_CONFIDENCE = 0.3;

    public function route(Ticket $ticket): RoutingDecision
    {
        [$best, $matched] = $this->winner($ticket->normalisedMessage());

        if ($matched === []) {
            return RoutingDecision::byKeywords(
                SupportDomain::default(),
                self::NO_MATCH_CONFIDENCE,
                'no routing keyword matched',
            );
        }

        return RoutingDecision::byKeywords(
            $best,
            $this->confidenceFor(count($matched)),
            'matched '.implode(', ', $matched),
        );
    }

    /**
     * The vote: the domain with the most hits, and the hits that won it.
     *
     * `>` rather than `>=` is what breaks a tie toward the first domain in the
     * table, which is the whole reason {@see KEYWORDS} is ordered.
     *
     * @return array{SupportDomain, list<string>}
     */
    private function winner(string $text): array
    {
        $best = SupportDomain::default();
        $matched = [];

        foreach (self::KEYWORDS as $domain => $keywords) {
            $hits = array_values(array_filter(
                $keywords,
                static fn (string $word): bool => str_contains($text, $word),
            ));

            if (count($hits) > count($matched)) {
                $best = SupportDomain::from($domain);
                $matched = $hits;
            }
        }

        return [$best, $matched];
    }

    private function confidenceFor(int $matchCount): float
    {
        $confidence = min(
            self::MAX_CONFIDENCE,
            self::BASE_CONFIDENCE + self::PER_KEYWORD_CONFIDENCE * $matchCount,
        );

        return round($confidence, 2);
    }
}
