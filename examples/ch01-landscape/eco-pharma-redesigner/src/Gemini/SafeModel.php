<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner\Gemini;

/**
 * The third arm of the LLM seam: real call first, canned fixture if it fails.
 *
 *   key absent            -> {@see CannedModel}         (chosen by the factory)
 *   key present, call ok  -> real Gemini output
 *   key present, call dies-> the SAME canned fixture
 *
 * That last line is what makes a book example runnable on a plane, behind a
 * corporate proxy, or with an expired key.
 *
 * The catch is `\Throwable` rather than the client library's exception base
 * class, and that is load-bearing: `google-gemini-php/client` hydrates the
 * response into closed backed enums, so a `finishReason` Google has added since
 * the library's last release surfaces as a `ValueError` — an `\Error`, which no
 * `catch (\Exception)` would ever see. Pinned by
 * `GeminiTransportTest::testAnUnknownFinishReasonRaisesAnErrorNotAnException`.
 */
final readonly class SafeModel implements StructuredModel
{
    public function __construct(
        private StructuredModel $live,
        private StructuredModel $fallback,
    ) {
    }

    public function isLive(): bool
    {
        return true;
    }

    public function generate(GenerateRequest $request): array
    {
        try {
            return $this->live->generate($request);
        } catch (\Throwable) {
            // Deliberately broad: this is the documented offline-fallback arm,
            // not a swallowed error. Every other catch here is typed.
            return $this->fallback->generate($request);
        }
    }
}
