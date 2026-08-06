<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

/**
 * The CLI's exit codes, ported from the TypeScript original — with one
 * deliberate omission.
 *
 * The TypeScript returns `1` when no API key is set. This port has no such code:
 * a keyless run is a *supported* mode here, it produces a full set of reports
 * that say plainly that no model was called, and it exits `0`. The Python port
 * made the same change; see the README's *Simplifications*.
 */
enum ExitCode: int
{
    case Ok = 0;
    /** The input directory could not be read, or a path escaped it. */
    case InputUnreadable = 2;
    /** The input directory was readable but held no series with images. */
    case NoSeries = 3;
    /** Reports were written, but at least one image failed to analyse. */
    case PartialFailure = 4;
}
