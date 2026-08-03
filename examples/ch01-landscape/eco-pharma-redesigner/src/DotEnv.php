<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EcoPharmaRedesigner;

/**
 * Minimal `.env` reader — the PHP counterpart of the TypeScript original's
 * `import 'dotenv/config'`.
 *
 * Vendored per example rather than shared, exactly like the provider clients:
 * every example directory stays self-contained and copy-pasteable. Never
 * overwrites a variable that is already set — the real environment wins.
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
