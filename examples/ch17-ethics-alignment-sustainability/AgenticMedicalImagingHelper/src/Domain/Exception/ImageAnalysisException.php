<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * Wraps a per-image failure while keeping the path that caused it.
 *
 * The pipeline itself never lets this escape — it turns into a
 * `status: error` {@see \AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageAnalysis}
 * instead — but the type exists so an embedding application can raise and match
 * on one, as the TypeScript original does.
 */
final class ImageAnalysisException extends RuntimeException implements MedicalImagingError
{
    public function __construct(public readonly string $imagePath, Throwable $cause)
    {
        parent::__construct("Failed to analyze image: {$imagePath} — {$cause->getMessage()}", 0, $cause);
    }
}
