<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/** How one named finding moved across imaging sessions. */
final readonly class TrendItem
{
    public function __construct(
        public string $finding,
        public TrendDirection $trend,
        public string $details,
    ) {
    }
}
