<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop;

/**
 * Per-test scratch directory, under the system temp dir — never the repo tree.
 *
 * The name is derived from the test's own identity rather than from `uniqid()`
 * or `rand()`, so a failing run can be reproduced byte for byte.
 */
final readonly class TempDir
{
    public function make(string $key): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rl-' . hash('crc32b', $key);
        $this->remove($path);
        mkdir($path, 0o775, true);

        return $path;
    }

    public function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . DIRECTORY_SEPARATOR . $entry;
            is_dir($child) ? $this->remove($child) : unlink($child);
        }
        rmdir($path);
    }
}
