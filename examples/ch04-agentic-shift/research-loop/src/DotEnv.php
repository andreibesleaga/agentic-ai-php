<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

/**
 * Minimal `.env` reader — the PHP counterpart of the TypeScript original's
 * `dotenv/config`.
 *
 * Lives here rather than in `bin/main.php` so the entry point stays a wiring
 * script. Never overwrites a variable that is already set: the real environment
 * always wins over the file.
 */
final readonly class DotEnv
{
    public function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $this->apply($line);
        }
    }

    /** Read `NAME`, falling back to `$fallback` when unset or empty. */
    public function get(string $name, string $fallback): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $fallback : $value;
    }

    private function apply(string $line): void
    {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            return;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if ($name !== '' && getenv($name) === false) {
            putenv($name . '=' . trim($value));
        }
    }
}
