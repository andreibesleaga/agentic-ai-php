<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ClinicalContext;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Disclaimer;

/**
 * The three prompts, byte-identical to the TypeScript original's and the Python
 * port's.
 *
 * The class is a pure template library — constants plus two `sprintf` calls — so
 * its formatters are static. There is no state to inject and nothing to swap:
 * a prompt that differed between two instances would be a bug, not a feature.
 *
 * They are printed in the book, so they are data rather than code: no
 * paraphrasing, no "improved" wording, and every one of them ends with the
 * disclaimer. The disclaimer tests assert that last property directly — a
 * prompt that drops it is the failure mode Chapter 17 is about.
 */
final class PromptLibrary
{
    /**
     * A literal lifted out of the evolution template so {@see OfflineVisionModel}
     * can tell an evolution prompt from a series-synthesis one without either
     * side growing a mode flag.
     */
    public const string EVOLUTION_PROMPT_MARKER = 'analyzing disease progression across';

    private const string IMAGE_ANALYSIS_BODY = <<<'PROMPT'
You are a highly skilled medical imaging expert with extensive knowledge in radiology and diagnostic imaging. Analyze the patient's medical image and structure your response as follows:

### 1. Image Type & Region
- Specify imaging modality (X-ray/MRI/CT/Ultrasound/etc.)
- Identify the patient's anatomical region and positioning
- Comment on image quality and technical adequacy

### 2. Key Findings
- List primary observations systematically
- Note any abnormalities with precise descriptions
- Include measurements and densities where relevant
- Describe location, size, shape, and characteristics
- Rate severity: Normal/Mild/Moderate/Severe

### 3. Diagnostic Assessment
- Provide primary diagnosis with confidence level
- List differential diagnoses in order of likelihood
- Support each diagnosis with observed evidence
- Note any critical or urgent findings

### 4. Patient-Friendly Explanation
- Explain the findings in simple, clear language
- Avoid medical jargon or provide clear definitions
- Include visual analogies if helpful
- Address common patient concerns related to these findings

### 5. Research Context
Use Google Search to find:
- Recent medical literature about similar findings
- Standard treatment protocols
- Relevant medical links (2-3 key references)

Format your response using clear markdown headers and bullet points. Be concise yet thorough.
PROMPT;

    public const string IMAGE_ANALYSIS_PROMPT = self::IMAGE_ANALYSIS_BODY . "\n\n" . Disclaimer::TEXT;

    /** %d images, %s series id, %s analyses, %s context block, %s disclaimer. */
    private const string SERIES_TEMPLATE = <<<'PROMPT'
You are a medical imaging specialist synthesizing findings from %1$d images of the same series (%2$s).

Individual image analyses:
%3$s
%4$s
Provide:
1. Consistent findings across all images
2. Discrepancies between views (and possible explanations)
3. Primary diagnosis with confidence level (High/Medium/Low)
4. Differential diagnoses in order of likelihood
5. Series-level clinical summary

Use clear markdown headers and bullet points.

%5$s
PROMPT;

    /** %d sessions, %s summaries, %s context block, %s disclaimer. */
    private const string EVOLUTION_TEMPLATE = <<<'PROMPT'
You are a medical imaging specialist analyzing disease progression across %1$d imaging sessions (ordered chronologically by series name).

Series summaries:
%2$s
%3$s
Analyze:
1. Changes between sessions (improving / stable / worsening per finding)
2. Overall progression trend (Improving/Stable/Worsening/Inconclusive)
3. Key inflection points
4. Forecasted evolution without treatment
5. Treatment recommendations based on observed trends

Use clear markdown headers and bullet points.

%4$s
PROMPT;

    public static function seriesPrompt(
        string $seriesId,
        int $imageCount,
        string $analysesText,
        ?string $textContext = null,
    ): string {
        return sprintf(
            self::SERIES_TEMPLATE,
            $imageCount,
            $seriesId,
            $analysesText,
            self::contextSection($textContext, '<context>'),
            Disclaimer::TEXT,
        );
    }

    public static function evolutionPrompt(int $seriesCount, string $summariesText, ?string $rootContext = null): string
    {
        return sprintf(
            self::EVOLUTION_TEMPLATE,
            $seriesCount,
            $summariesText,
            self::contextSection($rootContext, '<context source="user-provided context">'),
            Disclaimer::TEXT,
        );
    }

    /**
     * The `<context>` block, or nothing at all when there is no note.
     *
     * Truncation happens here, at the last moment before the text reaches a
     * prompt, and the rule itself lives in {@see ClinicalContext}.
     */
    private static function contextSection(?string $text, string $openingTag): string
    {
        $context = ClinicalContext::fromNullable($text);
        if (!$context instanceof ClinicalContext) {
            return '';
        }

        return "\n" . $openingTag . "\n" . $context->truncated() . "\n</context>\n";
    }
}
