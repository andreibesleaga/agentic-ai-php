<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Port;

/**
 * Reads a series' clinical-context note.
 *
 * A separate port from the filesystem scanner for one reason: clinical context
 * is a *nice-to-have*. An unreadable note degrades the synthesis, it does not
 * fail the run — and that rule is only testable without a filesystem if the
 * read sits behind a seam. The Python port calls `Path.read_text` from its
 * application layer; here that would put I/O in a ring that must not have any.
 */
interface ClinicalContextReader
{
    /** @return string|null the note's text, or null when there is none or it cannot be read */
    public function read(?string $path): ?string;
}
