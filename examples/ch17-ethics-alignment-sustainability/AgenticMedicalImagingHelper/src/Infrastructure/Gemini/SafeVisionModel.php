<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use Throwable;

/**
 * The offline-fallback invariant, expressed once as an object: whatever the
 * primary transport throws, the caller gets the fallback's deterministic text.
 *
 *   key absent             -> {@see OfflineVisionModel}  (chosen by the factory)
 *   key present, call ok   -> the real Gemini response
 *   key present, call dies -> the SAME canned text
 *
 * A provider outage must not become a second, untyped failure mode on top of
 * the `status: error` one the pipeline already models — and the provider's
 * error string must never reach a report a clinician might read.
 */
final readonly class SafeVisionModel implements VisionModel
{
    public function __construct(
        private VisionModel $primary,
        private VisionModel $fallback = new OfflineVisionModel(),
    ) {
    }

    /** Reports the *primary's* mode: a live run that degraded is still a live run. */
    public function isLive(): bool
    {
        return $this->primary->isLive();
    }

    public function generate(string $prompt, ?ImagePart $image = null): string
    {
        try {
            return $this->primary->generate($prompt, $image);
        } catch (Throwable) {
            // Deliberately broad: this is the documented offline-fallback arm,
            // not a swallowed error. SDKs in this repo have been observed to
            // throw TypeError rather than their own exception type when a
            // response is malformed, so narrowing here would reopen the crash.
            return $this->fallback->generate($prompt, $image);
        }
    }
}
