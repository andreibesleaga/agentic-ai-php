<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\ImageFormat;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Series;

/**
 * Input-tree scanner — port of `infrastructure/file-scanner.ts`.
 *
 * A series is a direct child directory of the input root that holds at least
 * one supported image; the first `.txt` file in it (alphabetically) becomes that
 * series' clinical-context note. Folders with no image are skipped rather than
 * reported — an empty directory is not an error.
 *
 * Ordering is fixed by sorting at every level, so two runs over the same tree
 * produce the same reports in the same order. That is a determinism rule, not a
 * cosmetic one: the evolution report is "ordered chronologically by series
 * name", and a hash-ordered scan would silently reorder a patient's timeline.
 */
final readonly class FileScanner
{
    /**
     * @param  list<string> $filterSeries when non-empty, only these series ids are returned
     * @return list<Series>
     */
    public function scan(string $inputDir, array $filterSeries = []): array
    {
        $root = realpath($inputDir);
        if ($root === false || !is_dir($root)) {
            throw new FileScanException("Input directory not found or not readable: {$inputDir}");
        }

        $series = [];
        foreach ($this->entries($root, "Input directory not found or not readable: {$inputDir}") as $name) {
            $seriesDir = $root . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($seriesDir) || !$this->included($name, $filterSeries)) {
                continue;
            }
            $this->guardAgainstTraversal($root, $seriesDir);

            $found = $this->scanSeries($name, $seriesDir);
            if ($found instanceof Series) {
                $series[] = $found;
            }
        }

        return $series;
    }

    /** @param list<string> $filterSeries */
    private function included(string $name, array $filterSeries): bool
    {
        return $filterSeries === [] || in_array($name, $filterSeries, true);
    }

    /**
     * A series folder can only ever live directly underneath the resolved input
     * root. A symlink that resolves elsewhere is refused rather than followed.
     */
    private function guardAgainstTraversal(string $root, string $seriesDir): void
    {
        $resolved = realpath($seriesDir);
        if ($resolved === false || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
            throw new FileScanException("Path traversal detected: {$seriesDir}");
        }
    }

    /** One series' images and context note, or null when it holds no supported image. */
    private function scanSeries(string $seriesId, string $seriesDir): ?Series
    {
        $imagePaths = [];
        $textPaths = [];

        foreach ($this->entries($seriesDir, "Cannot read series directory {$seriesDir}") as $name) {
            $path = $seriesDir . DIRECTORY_SEPARATOR . $name;
            if (!is_file($path)) {
                continue;
            }
            $extension = '.' . pathinfo($name, PATHINFO_EXTENSION);
            if (ImageFormat::fromExtension($extension) instanceof ImageFormat) {
                $imagePaths[] = $path;
            } elseif (strtolower($extension) === '.txt') {
                $textPaths[] = $path;
            }
        }

        if ($imagePaths === []) {
            return null;
        }

        return new Series($seriesId, $imagePaths, $textPaths[0] ?? null);
    }

    /**
     * Sorted directory entries without `.` and `..`.
     *
     * @return list<string>
     */
    private function entries(string $directory, string $failureMessage): array
    {
        $names = @scandir($directory);
        if ($names === false) {
            throw new FileScanException($failureMessage);
        }

        $entries = array_values(array_diff($names, ['.', '..']));
        sort($entries, SORT_STRING);

        return $entries;
    }
}
