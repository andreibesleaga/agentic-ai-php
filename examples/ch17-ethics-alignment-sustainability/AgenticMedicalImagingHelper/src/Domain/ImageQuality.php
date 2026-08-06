<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/** The technical-adequacy scale the image prompt asks the model to use. */
enum ImageQuality: string
{
    case Poor = 'Poor';
    case Fair = 'Fair';
    case Good = 'Good';
    case Excellent = 'Excellent';
}
