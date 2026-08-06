<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * A discovered series folder: its id, its images in a fixed order, and the
 * optional `.txt` clinical-context file that sits beside them.
 *
 * The TypeScript calls this `SeriesInfo`. Here it is `Series` because it is the
 * aggregate the pipeline is organised around — the unit that fans out into
 * images and fans back in to one summary.
 */
final readonly class Series
{
    /** @param list<string> $imagePaths sorted, so two runs produce the same reports in the same order */
    public function __construct(
        public string $seriesId,
        public array $imagePaths,
        public ?string $textContextPath = null,
    ) {
    }

    /** @return list<ImageRef> one reference per image, ready for the fan-out */
    public function imageRefs(): array
    {
        return array_map(
            fn (string $path): ImageRef => new ImageRef($path, $this->seriesId),
            $this->imagePaths,
        );
    }
}
