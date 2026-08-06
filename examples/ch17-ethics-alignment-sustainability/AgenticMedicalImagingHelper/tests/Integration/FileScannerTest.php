<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Integration;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileClinicalContextReader;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\FileScanner;
use AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support\Workspace;
use PHPUnit\Framework\TestCase;

/** The scanner and the context reader, against real directories in a temp tree. *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") — the scanner has many
 * documented edge cases and each gets its own named test.
 */
final class FileScannerTest extends TestCase
{
    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = Workspace::make('ch17-scan-');
        $this->workspace->writePng('input/series_1/test_image_1.png');
        $this->workspace->writePng('input/series_1/test_image_2.png');
        $this->workspace->writeText('input/series_1/context.txt', 'series notes');
        $this->workspace->writePng('input/series_2/test_image_1.png');
        $this->workspace->makeDir('input/series_empty');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    private function scan(string ...$filter): array
    {
        return (new FileScanner())->scan($this->workspace->path('input'), array_values($filter));
    }

    public function testItDiscoversEverySeriesSubFolder(): void
    {
        $series = $this->scan();

        self::assertCount(2, $series);
        self::assertSame(['series_1', 'series_2'], array_map(static fn ($s): string => $s->seriesId, $series));
    }

    public function testItSkipsAFolderWithNoSupportedImage(): void
    {
        self::assertNotContains('series_empty', array_map(static fn ($s): string => $s->seriesId, $this->scan()));
    }

    public function testItCollectsOnlySupportedImageExtensions(): void
    {
        $this->workspace->writeText('input/series_1/notes.md', 'ignore me');
        $this->workspace->writeText('input/series_1/scan.dcm', 'ignore me too');

        self::assertCount(2, $this->scan('series_1')[0]->imagePaths);
    }

    public function testItAcceptsUpperCaseExtensions(): void
    {
        $this->workspace->writePng('input/series_3/SCAN.PNG');

        $series = $this->scan('series_3');

        self::assertCount(1, $series[0]->imagePaths);
        self::assertStringEndsWith('SCAN.PNG', $series[0]->imagePaths[0]);
    }

    public function testItPicksTheFirstTxtFileAlphabeticallyAsTheContextNote(): void
    {
        $this->workspace->writeText('input/series_1/aaa.txt', 'earlier');

        $series = $this->scan('series_1');

        self::assertNotNull($series[0]->textContextPath);
        self::assertStringEndsWith('aaa.txt', $series[0]->textContextPath);
    }

    public function testTheContextPathIsNullWhenTheSeriesHasNoNote(): void
    {
        self::assertNull($this->scan('series_2')[0]->textContextPath);
    }

    public function testItReturnsAbsoluteImagePathsInSortedOrder(): void
    {
        $paths = $this->scan('series_1')[0]->imagePaths;

        self::assertSame($paths, array_values($paths));
        foreach ($paths as $path) {
            self::assertStringStartsWith(DIRECTORY_SEPARATOR, $path);
            self::assertFileExists($path);
        }
        self::assertStringEndsWith('test_image_1.png', $paths[0]);
        self::assertStringEndsWith('test_image_2.png', $paths[1]);
    }

    public function testTheScanIsStableAcrossRuns(): void
    {
        self::assertEquals($this->scan(), $this->scan());
    }

    public function testItFiltersToTheNamedSeries(): void
    {
        $series = $this->scan('series_2');

        self::assertCount(1, $series);
        self::assertSame('series_2', $series[0]->seriesId);
    }

    public function testAFilterThatMatchesNothingReturnsNothing(): void
    {
        self::assertSame([], $this->scan('series_nope'));
    }

    public function testItRaisesWhenTheInputDirectoryDoesNotExist(): void
    {
        $this->expectException(FileScanException::class);
        $this->expectExceptionMessage('Input directory not found or not readable');

        (new FileScanner())->scan($this->workspace->path('input', 'nope'));
    }

    public function testItRaisesWhenTheInputPathIsAFile(): void
    {
        $this->expectException(FileScanException::class);

        (new FileScanner())->scan($this->workspace->path('input', 'series_1', 'context.txt'));
    }

    public function testASymlinkedSeriesPointingOutsideTheRootIsRefused(): void
    {
        $outside = Workspace::make('ch17-outside-');
        $outside->writePng('escaped/test_image_1.png');
        symlink($outside->path('escaped'), $this->workspace->path('input', 'escape'));

        try {
            $this->expectException(FileScanException::class);
            $this->expectExceptionMessage('Path traversal detected');
            $this->scan();
        } finally {
            $outside->remove();
        }
    }

    public function testTheContextReaderReturnsTheNoteContents(): void
    {
        self::assertSame(
            'series notes',
            (new FileClinicalContextReader())->read($this->workspace->path('input', 'series_1', 'context.txt')),
        );
    }

    public function testTheContextReaderDegradesToNullForEveryUnreadableCase(): void
    {
        $reader = new FileClinicalContextReader();

        self::assertNull($reader->read(null));
        self::assertNull($reader->read(''));
        self::assertNull($reader->read($this->workspace->path('input', 'series_1', 'nope.txt')));
        self::assertNull($reader->read($this->workspace->path('input', 'series_1')));
    }
}
