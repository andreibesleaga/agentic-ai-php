<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain\Exception\FileScanException;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\OfflineVisionModel;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;

/**
 * The zero-argument demo: synthetic images, a temp workspace, and the offline
 * model — **always**, even when a key is present in the environment.
 *
 * That last part is a safety decision, not a convenience one. A bare
 * `php bin/main.php` is what a reader types first. It must not be able to spend
 * money, and it must not be able to emit model-generated medical text about
 * images the reader has not chosen. So the demo constructs
 * {@see OfflineVisionModel} directly and never consults the environment at all.
 *
 * The images are blank grey squares generated on the spot. No patient data is
 * involved, and none ever should be.
 */
final readonly class DemoRunner
{
    public const int IMAGE_EDGE = 64;

    /** @var array<string, int> series id → how many images to generate */
    public const array SERIES = ['series_1' => 2, 'series_2' => 1];

    public const string CONTEXT_NOTE =
        "Synthetic blank reference images for the offline demo. No patient data.\n";

    public function __construct(
        private Console $console,
        private IsoTimestamp $clock,
        private DirectoryListing $listing = new DirectoryListing(),
    ) {
    }

    public function run(string $workspace): ExitCode
    {
        $this->writeDemoInput($workspace . DIRECTORY_SEPARATOR . 'input');

        $this->console->out(
            "Offline demo: 2 synthetic series, no model called, no key used.\n"
            . "Workspace: {$workspace}\n"
            . "Run `bin/main.php analyze <dir>` with GOOGLE_API_KEY set for a live analysis.\n\n",
        );

        $exitCode = (new RunAnalyze($this->console, new AnalysisPipeline($this->clock)))->run(
            $workspace . DIRECTORY_SEPARATOR . 'input',
            $workspace . DIRECTORY_SEPARATOR . 'output',
            new AnalyzeOptions(concurrency: 2, verbose: true),
            new OfflineVisionModel(),
        );

        $this->console->out("\nReports written:\n");
        foreach ($this->listing->under($workspace . DIRECTORY_SEPARATOR . 'output') as $relative) {
            $this->console->out("  {$relative}\n");
        }

        return $exitCode;
    }

    /** Two synthetic series of blank greyscale PNGs plus a context note. */
    public function writeDemoInput(string $root): void
    {
        foreach (self::SERIES as $seriesId => $imageCount) {
            $seriesDir = $root . DIRECTORY_SEPARATOR . $seriesId;
            if (!is_dir($seriesDir) && !@mkdir($seriesDir, 0o777, true) && !is_dir($seriesDir)) {
                throw new FileScanException("Cannot create demo directory: {$seriesDir}");
            }

            for ($index = 1; $index <= $imageCount; $index++) {
                $this->writeGreyPng(
                    $seriesDir . DIRECTORY_SEPARATOR . "test_image_{$index}.png",
                    200 - 40 * $index,
                );
            }

            file_put_contents($seriesDir . DIRECTORY_SEPARATOR . 'context.txt', self::CONTEXT_NOTE);
        }
    }

    private function writeGreyPng(string $path, int $shade): void
    {
        $grey = max(0, min(255, $shade));
        $image = imagecreatetruecolor(self::IMAGE_EDGE, self::IMAGE_EDGE);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $grey, $grey, $grey));
        imagepng($image, $path);
        imagedestroy($image);
    }
}
