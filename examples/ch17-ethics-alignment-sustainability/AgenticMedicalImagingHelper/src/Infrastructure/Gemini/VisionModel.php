<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

/**
 * The transport seam: one call, one string back.
 *
 * Narrow on purpose — everything above this line is testable without a network.
 * Three implementations sit behind it: {@see GeminiVisionModel} (a real call
 * with Google Search grounding), {@see OfflineVisionModel} (deterministic canned
 * text) and {@see SafeVisionModel} (the real one with the canned one as a safety
 * net).
 */
interface VisionModel
{
    /** true = talking to a real provider; false = deterministic offline text. */
    public function isLive(): bool;

    public function generate(string $prompt, ?ImagePart $image = null): string;
}
