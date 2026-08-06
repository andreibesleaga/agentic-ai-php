<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception;

use RuntimeException;

/**
 * A live run was demanded without a Gemini key.
 *
 * Ported for parity with the TypeScript original and never thrown on the
 * default path: this port runs offline instead of refusing to start (see the
 * README's *Simplifications*). It exists so an explicitly-live entry point has
 * something precise to raise.
 */
final class MissingApiKeyException extends RuntimeException implements MedicalImagingError
{
    public const string MESSAGE = 'GOOGLE_API_KEY is required. Set it in your environment or .env file.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
