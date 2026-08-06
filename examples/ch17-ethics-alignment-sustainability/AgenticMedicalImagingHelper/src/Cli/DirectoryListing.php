<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * "What did we just write?" — every file under a directory, relative to it and
 * sorted.
 *
 * Only the CLI needs this: telling the reader exactly which files now exist is
 * the last step of a run whose entire delivery mechanism is files on disk.
 */
final readonly class DirectoryListing
{
    /** @return list<string> */
    public function under(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $walker = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($walker as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $files[] = ltrim(str_replace($directory, '', $file->getPathname()), DIRECTORY_SEPARATOR);
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }
}
