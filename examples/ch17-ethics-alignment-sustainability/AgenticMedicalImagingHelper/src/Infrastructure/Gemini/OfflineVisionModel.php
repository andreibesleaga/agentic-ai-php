<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;

/**
 * The keyless path: deterministic canned text, zero network, zero cost.
 *
 * The wording is the point. It keeps the section headings the parsers look for,
 * and it says in **every section** that no model was called and that nothing was
 * read from the image. An offline run must be unmistakable, not plausible: it
 * names no modality, offers no diagnosis, and states outright that a placeholder
 * is not a measurement and carries no uncertainty estimate.
 *
 * The text is byte-identical to the Python port's. The TypeScript original has
 * no offline mode at all — it exits with an error when the key is missing — so
 * this is the one piece of prose the two replicas share and the original does
 * not have.
 */
final readonly class OfflineVisionModel implements VisionModel
{
    public const string IMAGE_RESPONSE = <<<'TEXT'
### 1. Image Type & Region
- Modality: not determined offline
- Region: not determined offline
- Image quality: not assessed offline

### 2. Key Findings
- OFFLINE MODE — no vision model was called, so nothing here was read from the image.
- This canned placeholder exists so the pipeline, the report shapes and the disclaimers can be inspected without an API key.
- Set GOOGLE_API_KEY (or GEMINI_API_KEY) to obtain a real analysis.

### 3. Diagnostic Assessment
- Primary: not assessed offline (no model was called)
- Differential: none — no assessment was performed
- Confidence: none — a placeholder is not a measurement, and carries no uncertainty estimate

### 4. Patient-Friendly Explanation
Nothing in this report describes your image. The tool ran with no AI model connected and filled the report in with fixed text. It contains no findings, no diagnosis and no measurement.

### 5. Research Context
Literature grounding is a live-mode feature; no sources were retrieved offline.
TEXT . "\n\n" . Disclaimer::TEXT;

    public const string SERIES_RESPONSE = <<<'TEXT'
## Series Synthesis (offline placeholder)

- Primary: not assessed offline (no model was called)
- Consistent findings across images: none extracted — no model was called
- Discrepancies between views: none extracted — no model was called
- Confidence level: none — a placeholder is not a measurement, and carries no uncertainty estimate

No part of this synthesis was derived from the submitted images.
Set GOOGLE_API_KEY (or GEMINI_API_KEY) to run the real synthesis.
TEXT . "\n\n" . Disclaimer::TEXT;

    public const string EVOLUTION_RESPONSE = <<<'TEXT'
## Temporal Evolution (offline placeholder)

- Progression: not determined — no model was called
- Changes between sessions: none extracted offline
- Forecast: none — no forecast can be made without a model
- Treatment recommendations: none — clinical recommendations require a qualified professional

Set GOOGLE_API_KEY (or GEMINI_API_KEY) to run the real temporal comparison.
TEXT . "\n\n" . Disclaimer::TEXT;

    public function isLive(): bool
    {
        return false;
    }

    /**
     * Routing without a mode flag: an image part means the image prompt, and the
     * evolution marker distinguishes the two text prompts.
     */
    public function generate(string $prompt, ?ImagePart $image = null): string
    {
        if ($image instanceof ImagePart) {
            return self::IMAGE_RESPONSE;
        }

        if (str_contains($prompt, PromptLibrary::EVOLUTION_PROMPT_MARKER)) {
            return self::EVOLUTION_RESPONSE;
        }

        return self::SERIES_RESPONSE;
    }
}
