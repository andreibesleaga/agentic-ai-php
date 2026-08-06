<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\MedicalImagingError;
use RuntimeException;

/** The command line did not parse. Carries the message the user needs to see. */
final class UsageException extends RuntimeException implements MedicalImagingError
{
}
