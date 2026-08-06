<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ExtractedFindings;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ProgressionStatus;

/**
 * Lightweight extraction from a model response — the same four regexes as the
 * TypeScript original and the Python port, with the same fallbacks.
 *
 * "Lightweight" is a design position, not an apology. The reports show the raw
 * response; these parsers only pull out enough to fill a header line. Anything
 * more ambitious would be structure invented on top of prose, and inventing
 * structure is how a summariser starts reading as a diagnosis.
 */
final readonly class ResponseParser
{
    private const string MODALITY = '/modality[:\s]+(X-ray|MRI|CT|Ultrasound|PET|Nuclear Medicine)/i';
    private const string FINDINGS = '/### 2\. Key Findings\n(.*?)(?=###|$)/is';
    private const string SUMMARY = '/### 4\. Patient-Friendly Explanation\n(.*?)(?=###|$)/is';
    private const string DIAGNOSIS = '/Primary[:\s]+([^\n]+)/i';

    public const string DIAGNOSIS_FALLBACK = 'See full report';

    public function parse(string $text): ExtractedFindings
    {
        return new ExtractedFindings(
            rawResponse: $text,
            modality: $this->modality($text),
            findings: $this->findings($text),
            summary: $this->summary($text),
        );
    }

    public function modality(string $text): ?string
    {
        return $this->firstGroup(self::MODALITY, $text);
    }

    /**
     * The bullet lines of the "Key Findings" section, dashes stripped and blanks
     * dropped.
     *
     * @return list<string>
     */
    public function findings(string $text): array
    {
        $section = $this->firstGroup(self::FINDINGS, $text);
        if ($section === null) {
            return [];
        }

        $findings = [];
        foreach (explode("\n", $section) as $rawLine) {
            $line = trim($rawLine);
            if (!str_starts_with($line, '-')) {
                continue;
            }
            $finding = trim(substr($line, 1));
            if ($finding !== '') {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    public function summary(string $text): ?string
    {
        $section = $this->firstGroup(self::SUMMARY, $text);

        return $section === null ? null : trim($section);
    }

    public function diagnosis(string $text): string
    {
        $match = $this->firstGroup(self::DIAGNOSIS, $text);

        return $match === null ? self::DIAGNOSIS_FALLBACK : trim($match);
    }

    /**
     * Keyword matching, in the TypeScript original's order: the first of
     * improving / worsening / stable to appear anywhere wins, and "I could not
     * tell" is the honest default.
     */
    public function progression(string $text): ProgressionStatus
    {
        $lowered = strtolower($text);

        return match (true) {
            str_contains($lowered, 'improving') => ProgressionStatus::Improving,
            str_contains($lowered, 'worsening') => ProgressionStatus::Worsening,
            str_contains($lowered, 'stable') => ProgressionStatus::Stable,
            default => ProgressionStatus::Inconclusive,
        };
    }

    private function firstGroup(string $pattern, string $text): ?string
    {
        if (preg_match($pattern, $text, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
