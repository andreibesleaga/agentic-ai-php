<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * Walks `PATH` itself instead of shelling out to `which`/`where`.
 *
 * Shelling out would make the check depend on a second program being installed
 * and would differ between Linux, macOS and Windows; scanning the search path
 * is ~10 lines, has no such dependency, and is trivially testable against a
 * temporary directory (see `tests/Integration/PathBinaryLocatorTest.php`).
 */
final readonly class PathBinaryLocator implements BinaryLocator
{
    private string $searchPath;

    /** @param string|null $searchPath defaults to the process `PATH`; injected in tests. */
    public function __construct(?string $searchPath = null)
    {
        $this->searchPath = $searchPath ?? (getenv('PATH') ?: '');
    }

    public function locate(string $binary): ?string
    {
        foreach (explode(PATH_SEPARATOR, $this->searchPath) as $directory) {
            if ($directory === '') {
                continue;
            }
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binary;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
