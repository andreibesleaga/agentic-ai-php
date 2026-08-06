<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

/**
 * A throwaway sandbox root, built fresh per test.
 *
 * The sandbox tests need to create the very things a shipped fixture directory
 * must never contain — a symlink pointing at `/etc`, a file one level *outside*
 * the root — so they build the world they assert on and delete it afterwards.
 */
final readonly class TempWorkspace
{
    private function __construct(
        /** The directory outside the sandbox; the workspace sits inside it. */
        public string $outer,
        public string $root,
    ) {
    }

    public static function make(): self
    {
        $outer = sys_get_temp_dir() . '/ch13-' . bin2hex(random_bytes(6));
        $root = $outer . '/workspace';
        mkdir($root, 0o777, true);

        return new self(realpath($outer) ?: $outer, realpath($root) ?: $root);
    }

    /** Writes a file inside the workspace and returns its absolute path. */
    public function file(string $relative, string $contents = 'inside'): string
    {
        $path = $this->root . '/' . $relative;
        $directory = \dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($path, $contents);

        return $path;
    }

    /** Writes a file *outside* the workspace — the thing every escape is reaching for. */
    public function outsideFile(string $name, string $contents = 'secret'): string
    {
        $path = $this->outer . '/' . $name;
        file_put_contents($path, $contents);

        return $path;
    }

    public function directory(string $relative): string
    {
        $path = $this->root . '/' . $relative;
        mkdir($path, 0o777, true);

        return $path;
    }

    /** A symlink inside the workspace pointing anywhere at all — the classic bypass. */
    public function symlink(string $relative, string $target): string
    {
        $path = $this->root . '/' . $relative;
        symlink($target, $path);

        return $path;
    }

    public function cleanup(): void
    {
        self::remove($this->outer);
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            self::remove($path . '/' . $entry);
        }
        rmdir($path);
    }
}
