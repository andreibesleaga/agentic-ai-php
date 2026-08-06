<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * One image, addressed: where it is and which series it belongs to.
 *
 * Small enough to look redundant and load-bearing anyway — it is the payload
 * the graph fans out over, so every branch of the workflow carries exactly this
 * and not the whole pipeline state.
 */
final readonly class ImageRef
{
    public function __construct(
        public string $imagePath,
        public string $seriesId,
    ) {
    }
}
