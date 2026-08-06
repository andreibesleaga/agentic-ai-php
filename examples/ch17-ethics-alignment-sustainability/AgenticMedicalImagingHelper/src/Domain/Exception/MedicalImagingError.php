<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception;

use Throwable;

/**
 * The one type a caller outside this example needs to catch.
 *
 * A marker *interface* rather than a base class, so each failure still extends
 * the most accurate SPL exception — `RuntimeException` for the ones a run can
 * hit, `LogicException` for the one that means the code is wired wrong — while
 * callers keep a single type to catch. A base class would also push every
 * concrete error to three parents, which the complexity gate rejects.
 *
 * There are only three named failures in the whole pipeline, and they map onto
 * distinct CLI exit codes. Everything else degrades into *data* — a
 * `status: error` analysis, an error sentence inside a report — because a
 * half-analysed series still has to produce reviewable files carrying the
 * disclaimer.
 */
interface MedicalImagingError extends Throwable
{
}
