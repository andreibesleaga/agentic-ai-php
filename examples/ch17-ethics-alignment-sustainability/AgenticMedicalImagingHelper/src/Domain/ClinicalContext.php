<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * Free-text clinical notes that accompany a series (or the whole patient), and
 * the one rule that governs them: they are truncated before they reach a
 * prompt.
 *
 * The cap is a prompt-injection and cost control rather than a formatting
 * choice — an attacker-supplied `context.txt` cannot push the disclaimer out of
 * the model's attention if it is cut at a fixed length first. That rule is
 * domain knowledge, so it lives here and not in the prompt builder.
 *
 * Truncation counts **characters, not bytes** (`mb_substr`), which is what the
 * TypeScript `slice()` and the Python `[:2000]` both do.
 */
final readonly class ClinicalContext
{
    /** Verbatim from the TypeScript original's `MAX_CONTEXT_LENGTH`. */
    public const int MAX_LENGTH = 2000;

    private function __construct(public string $text)
    {
    }

    /**
     * A missing or empty note is simply absent — the prompt builders then omit
     * the whole `<context>` block, exactly as the other two ports do.
     */
    public static function fromNullable(?string $text): ?self
    {
        if ($text === null || $text === '') {
            return null;
        }

        return new self($text);
    }

    public function truncated(): string
    {
        return mb_substr($this->text, 0, self::MAX_LENGTH);
    }
}
