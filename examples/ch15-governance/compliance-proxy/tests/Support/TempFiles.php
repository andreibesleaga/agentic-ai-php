<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Support;

use RuntimeException;

/**
 * A throwaway directory under the system temp path.
 *
 * The audit log is the one thing this example writes, and no test may write it
 * into the repository tree — a stray `audit.jsonl` would be committed sooner or
 * later, and an audit log in version control is a liability, not evidence.
 */
final class TempFiles
{
    public static function directory(): string
    {
        $path = sys_get_temp_dir() . '/ch15-compliance-proxy-' . bin2hex(random_bytes(8));
        if (!mkdir($path, 0o700, true) && !is_dir($path)) {
            throw new RuntimeException("Could not create temp directory {$path}");
        }

        return $path;
    }

    public static function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            is_dir($child) ? self::remove($child) : unlink($child);
        }

        rmdir($path);
    }
}
