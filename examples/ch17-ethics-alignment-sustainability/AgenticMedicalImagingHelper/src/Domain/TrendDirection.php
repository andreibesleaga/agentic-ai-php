<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/** How a single finding moved between two imaging sessions. */
enum TrendDirection: string
{
    case Improving = 'Improving';
    case Stable = 'Stable';
    case Worsening = 'Worsening';
}
