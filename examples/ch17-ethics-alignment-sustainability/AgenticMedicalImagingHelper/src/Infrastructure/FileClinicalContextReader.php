<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port\ClinicalContextReader;

/**
 * Reads a clinical-context note off disk, and returns null for every reason it
 * might not be there.
 *
 * The `@` and the `false` check are the whole point: an unreadable note must
 * degrade the synthesis, not fail the run. A missing permission on one
 * `context.txt` cannot be allowed to cost a patient their whole report.
 */
final readonly class FileClinicalContextReader implements ClinicalContextReader
{
    public function read(?string $path): ?string
    {
        if ($path === null || $path === '' || !is_file($path)) {
            return null;
        }

        $text = @file_get_contents($path);

        return $text === false ? null : $text;
    }
}
