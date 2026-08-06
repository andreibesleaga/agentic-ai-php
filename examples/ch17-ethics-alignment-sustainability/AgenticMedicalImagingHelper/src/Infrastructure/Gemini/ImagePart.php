<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

/**
 * An image ready for submission: raw bytes plus their MIME type.
 *
 * The TypeScript client's `inlineData` part *before* base64 encoding — the
 * Gemini PHP client's `Data\Blob` does that encoding, so the seam stays in
 * bytes and the tests can assert on real PNG data rather than on a string of
 * base64.
 */
final readonly class ImagePart
{
    public function __construct(
        public string $data,
        public string $mimeType = 'image/png',
    ) {
    }
}
