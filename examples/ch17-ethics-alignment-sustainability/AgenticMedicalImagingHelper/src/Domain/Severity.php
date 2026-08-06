<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/** "Rate severity: Normal/Mild/Moderate/Severe" — the prompt's own scale. */
enum Severity: string
{
    case Normal = 'Normal';
    case Mild = 'Mild';
    case Moderate = 'Moderate';
    case Severe = 'Severe';
}
