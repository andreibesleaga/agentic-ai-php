<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * A single abnormality on an image. Part of the published output contract; the
 * parsers in this port never populate it (neither do the TypeScript and Python
 * ones), because extracting structured abnormalities from prose is the kind of
 * false precision this chapter argues against.
 */
final readonly class Abnormality
{
    public function __construct(
        public string $name,
        public Severity $severity,
        public float $confidence,
        public string $description,
    ) {
    }
}
