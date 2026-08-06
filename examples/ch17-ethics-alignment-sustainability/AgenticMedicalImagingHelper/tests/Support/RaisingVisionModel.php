<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;
use RuntimeException;

/**
 * A transport that always fails — the "provider is down" path.
 *
 * It reports itself as live on purpose: the arm being exercised is "a key was
 * set and the call blew up", not "there was never a key".
 */
final class RaisingVisionModel implements VisionModel
{
    public int $callCount = 0;

    public function __construct(public readonly string $message = 'API timeout')
    {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function generate(string $prompt, ?ImagePart $image = null): string
    {
        $this->callCount++;

        throw new RuntimeException($this->message);
    }
}
