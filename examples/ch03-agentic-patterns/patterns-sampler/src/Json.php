<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler;

/**
 * The structured-output boundary (§3.3.2 style): JSON-in-text → hand-written
 * validation. This class only does the JSON-decode half; each pattern writes
 * its own small field-level validator on top (the documented substitute for a
 * schema library such as zod — see README "Simplifications"). On failure this
 * returns a typed error STRING shape the caller feeds back to the model on the
 * next turn (digital common sense, §3.2.3) — it never throws on bad model
 * output.
 *
 * @phpstan-type ParseOk array{ok:true,value:mixed}
 * @phpstan-type ParseErr array{ok:false,error:string}
 */
final class Json
{
    /**
     * @return array{ok:true,value:mixed}|array{ok:false,error:string}
     */
    public static function decode(string $text): array
    {
        $stripped = self::stripFences($text);
        try {
            /** @var mixed $value */
            $value = json_decode($stripped, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return ['ok' => false, 'error' => "invalid JSON: {$e->getMessage()}"];
        }

        return ['ok' => true, 'value' => $value];
    }

    /** Strip an optional ```json … ``` markdown fence some models add. */
    private static function stripFences(string $text): string
    {
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $text, $matches) === 1) {
            return trim($matches[1]);
        }

        return trim($text);
    }
}
