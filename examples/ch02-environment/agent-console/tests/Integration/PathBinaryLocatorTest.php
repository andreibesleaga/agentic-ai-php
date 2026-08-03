<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch02\AgentConsole\Integration;

use AgenticAi\Ch02\AgentConsole\PathBinaryLocator;
use PHPUnit\Framework\TestCase;

/**
 * The locator against a real filesystem — but a temporary one it builds itself,
 * so the result never depends on what is installed on the host.
 */
final class PathBinaryLocatorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ch02-locator-' . bin2hex(random_bytes(6));
        mkdir($base, 0o777, true);
        $this->directory = $base;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    private function write(string $name, int $mode): string
    {
        $path = $this->directory . DIRECTORY_SEPARATOR . $name;
        file_put_contents($path, "#!/bin/sh\nexit 0\n");
        chmod($path, $mode);

        return $path;
    }

    public function testItFindsAnExecutableOnTheSearchPath(): void
    {
        $expected = $this->write('composer', 0o755);

        self::assertSame($expected, (new PathBinaryLocator($this->directory))->locate('composer'));
    }

    public function testItReturnsNullWhenTheBinaryIsAbsent(): void
    {
        self::assertNull((new PathBinaryLocator($this->directory))->locate('composer'));
    }

    public function testItIgnoresANonExecutableFileOfTheRightName(): void
    {
        $this->write('composer', 0o644);

        self::assertNull((new PathBinaryLocator($this->directory))->locate('composer'));
    }

    public function testItSkipsEmptySegmentsOfTheSearchPath(): void
    {
        $expected = $this->write('composer', 0o755);
        $searchPath = PATH_SEPARATOR . $this->directory . PATH_SEPARATOR;

        self::assertSame($expected, (new PathBinaryLocator($searchPath))->locate('composer'));
    }

    public function testAnEmptySearchPathFindsNothing(): void
    {
        self::assertNull((new PathBinaryLocator(''))->locate('composer'));
    }
}
