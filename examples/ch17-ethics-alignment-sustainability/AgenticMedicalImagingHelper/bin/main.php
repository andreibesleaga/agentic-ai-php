<?php

/**
 * AgenticMedicalImagingHelper — CLI entry point (port of `src/main/index.ts`).
 *
 *   # zero-argument demo: synthetic images, offline model, temp workspace
 *   php examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/bin/main.php
 *
 *   # the real command
 *   php .../bin/main.php analyze ./input ./output --concurrency 3 --verbose
 *
 * ⚠️ This tool is for educational and informational purposes only. It is NOT a
 * medical device and NOT a substitute for professional diagnosis or treatment.
 * Every file it writes says so; so does every prompt it sends.
 *
 * This file is a launcher: load the autoloader, load `.env` if there is one,
 * build the composition root, exit with its code. Everything else is in
 * `src/Cli/Application.php`, which is why the CLI is testable at all.
 */

declare(strict_types=1);

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Application;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Cli\Console;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModelFactory;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\IsoTimestamp;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\SystemClock;
use Dotenv\Dotenv;

require_once __DIR__ . '/../../../../vendor/autoload.php';

// Local dev convenience only: load this example's .env if one exists. The
// offline path needs neither the file nor the package.
$envDir = __DIR__ . '/..';
if (is_readable($envDir . '/.env') && class_exists(Dotenv::class)) {
    Dotenv::createUnsafeImmutable($envDir)->safeLoad();
}

$application = new Application(
    Console::standard(),
    new IsoTimestamp(new SystemClock()),
    VisionModelFactory::fromEnvironment(),
);

exit($application->run(array_slice($argv, 1))->value);
