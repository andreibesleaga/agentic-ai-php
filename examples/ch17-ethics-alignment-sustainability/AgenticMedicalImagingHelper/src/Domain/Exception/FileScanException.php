<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception;

use RuntimeException;

/** The input tree cannot be read, or a series path escaped the input root. */
final class FileScanException extends RuntimeException implements MedicalImagingError
{
}
