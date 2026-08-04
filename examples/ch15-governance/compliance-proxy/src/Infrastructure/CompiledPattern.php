<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\InvalidPolicyException;

/**
 * A JavaScript regex source, compiled to PCRE.
 *
 * `policies.yml` is shared by the TypeScript, Python and PHP implementations,
 * so its patterns are authored in JavaScript syntax and must not be rewritten
 * per language. Two details make the translation faithful:
 *
 * - **No `u` modifier.** PCRE without `/u` treats `\d`, `\w` and `\b` as
 *   ASCII-only, which is what JavaScript does by default. Adding `/u` would
 *   quietly make `\d` match Eastern Arabic digits and change what the PII rules
 *   catch. (The Python port compiles with `re.ASCII` for the same reason.)
 * - **A delimiter that does not occur in the source.** The shipped patterns
 *   contain `/` (`/etc/passwd`, `rm -rf /`), so the delimiter is chosen at
 *   compile time rather than fixed, and escaping the source is never necessary.
 *
 * `source` is kept verbatim because the firewall quotes it back in the reason
 * string the caller and the audit log both see.
 */
final readonly class CompiledPattern
{
    /** Tried in order; the first one absent from the source wins. */
    private const string DELIMITERS = '#~%!@`';

    private function __construct(
        public string $source,
        private string $pcre,
    ) {
    }

    /** Case-insensitive, as every `new RegExp(..., "i")` in the original is. */
    public static function fromJavaScript(string $source): self
    {
        $delimiter = self::pickDelimiter($source);
        $pcre = $delimiter . $source . $delimiter . 'i';

        // `preg_match` returns false (and warns) on an invalid pattern; the
        // silencing operator turns that into the typed error we want instead.
        if (@preg_match($pcre, '') === false) {
            throw new InvalidPolicyException(sprintf('Pattern "%s" is not a usable regular expression.', $source));
        }

        return new self($source, $pcre);
    }

    public function matches(string $subject): bool
    {
        return preg_match($this->pcre, $subject) === 1;
    }

    /**
     * Every match, in order — the `g` flag of the TypeScript original.
     *
     * @return list<string>
     */
    public function allMatches(string $subject): array
    {
        $matches = [];
        if (preg_match_all($this->pcre, $subject, $matches) === false || $matches === []) {
            return [];
        }

        /** @var list<string> $found */
        $found = $matches[0];

        return $found;
    }

    private static function pickDelimiter(string $source): string
    {
        foreach (str_split(self::DELIMITERS) as $candidate) {
            if (!str_contains($source, $candidate)) {
                return $candidate;
            }
        }

        throw new InvalidPolicyException(sprintf('Pattern "%s" uses every available regex delimiter.', $source));
    }
}
