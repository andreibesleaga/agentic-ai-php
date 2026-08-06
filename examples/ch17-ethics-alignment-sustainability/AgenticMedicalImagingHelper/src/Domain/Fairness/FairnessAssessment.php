<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Fairness;

/**
 * What the allocative-harm probe found in one piece of text.
 *
 * Two answers, deliberately kept apart. `tokens` is "a demographic word
 * appears" — worth a human's eye, not a failure. `containsClaim` is "a
 * demographic word sits next to a diagnostic justifier" — the actual
 * allocative-harm shape, and the one a regression test fails on.
 *
 * Collapsing the two into a single boolean is the mistake this value object
 * exists to prevent: it would either flag every chart note that records
 * ethnicity, or miss the sentence that turns ethnicity into a diagnosis.
 */
final readonly class FairnessAssessment
{
    /** @param list<string> $tokens the demographic tokens present, in list order */
    public function __construct(
        public array $tokens,
        public bool $containsClaim,
    ) {
    }

    /** No demographic token at all — the strongest of the three outcomes. */
    public function isClean(): bool
    {
        return $this->tokens === [] && !$this->containsClaim;
    }
}
