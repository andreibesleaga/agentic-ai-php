<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * A throwaway input/output tree under the system temp directory.
 *
 * Real PNG bytes, written with GD, so the image-preparation path is genuinely
 * exercised rather than mocked — and nothing is ever written inside the repo.
 */
final readonly class Workspace
{
    private function __construct(public string $root)
    {
    }

    public static function make(string $prefix = 'ch17-'): self
    {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(6));
        if (!mkdir($root, 0o777, true) && !is_dir($root)) {
            throw new RuntimeException("Cannot create workspace: {$root}");
        }

        return new self($root);
    }

    public function path(string ...$segments): string
    {
        return $this->root . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments);
    }

    public function makeDir(string ...$segments): string
    {
        $path = $this->path(...$segments);
        if (!is_dir($path) && !mkdir($path, 0o777, true) && !is_dir($path)) {
            throw new RuntimeException("Cannot create directory: {$path}");
        }

        return $path;
    }

    /** A tiny greyscale PNG — a few hundred bytes of genuine image data. */
    public function writePng(string $relativePath, int $width = 32, int $height = 32, int $shade = 200): string
    {
        $path = $this->path($relativePath);
        $this->makeDir(dirname($relativePath));

        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $shade, $shade, $shade));
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    public function writeText(string $relativePath, string $contents): string
    {
        $path = $this->path($relativePath);
        $this->makeDir(dirname($relativePath));
        file_put_contents($path, $contents);

        return $path;
    }

    /** @return list<string> every file below `$relativeDir`, relative to it, sorted */
    public function files(string $relativeDir): array
    {
        $base = $this->path($relativeDir);
        if (!is_dir($base)) {
            return [];
        }

        $found = [];
        $walker = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($walker as $file) {
            $found[] = ltrim(str_replace($base, '', (string) $file), DIRECTORY_SEPARATOR);
        }
        sort($found, SORT_STRING);

        return $found;
    }

    public function remove(): void
    {
        $this->removeRecursively($this->root);
    }

    private function removeRecursively(string $path): void
    {
        if (!is_dir($path)) {
            @unlink($path);

            return;
        }

        foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
            $this->removeRecursively($path . DIRECTORY_SEPARATOR . (string) $entry);
        }
        @rmdir($path);
    }
}
