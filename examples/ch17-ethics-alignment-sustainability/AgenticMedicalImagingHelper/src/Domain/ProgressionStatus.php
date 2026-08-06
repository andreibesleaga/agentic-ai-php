<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * The overall verdict of the temporal comparison.
 *
 * `Inconclusive` and `SingleSeries` are first-class states rather than error
 * codes: "I could not tell" and "there was nothing to compare" are honest
 * answers, and Chapter 17's argument is that a system which cannot express them
 * will invent something instead.
 */
enum ProgressionStatus: string
{
    case Improving = 'Improving';
    case Stable = 'Stable';
    case Worsening = 'Worsening';
    case Inconclusive = 'Inconclusive';
    case SingleSeries = 'SingleSeries';
}
