<?php

declare(strict_types=1);

/**
 * Shared bootstrap for every entry point in this example: the Composer
 * autoloader, plus an optional local `.env` for live mode.
 *
 * The `.env` is never required — with no keys at all the whole example runs
 * offline and deterministically. Existing environment variables always win, so
 * a test harness can override anything the file sets.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$value}");
        }
    }
}
