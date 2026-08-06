<?php

declare(strict_types=1);

/*
 * Rector is used here as a DRIFT DETECTOR, not an auto-fixer.
 *
 * CI runs it with --dry-run: if Rector can suggest a modernisation, the code has
 * drifted from the PHP 8.3 idioms this repository teaches, and the diff is
 * reviewed by a human rather than applied blindly. That matters for book
 * companion code, where a mechanical rewrite can quietly destroy the clarity a
 * listing was written for.
 *
 * Run locally:  php vendor/bin/rector process --dry-run
 * Apply a fix:  php vendor/bin/rector process <path>   (then re-read the diff)
 */

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/examples',
    ])
    ->withSkip([
        __DIR__ . '/vendor',
        // The nested Laravel app has its own conventions, skeleton files and its
        // own vendor/ tree. Skipping the WHOLE directory, not just app/: leaving
        // its vendor/ in scope pulled thousands of third-party files (the AWS
        // SDK alone) into the run and drowned any real drift signal.
        __DIR__ . '/examples/ch01-landscape/customer-support',
        // Chapter 7 vendors a byte-identical copy of Chapter 6's buffer. Rector
        // must not "improve" one copy and silently break that equality.
        __DIR__ . '/examples/ch07-reasoning-decision-patterns/validation-reasoning-loop/src/ExperienceBuffer.php',
    ])
    ->withPhpSets(php83: true)
    ->withSets([
        LevelSetList::UP_TO_PHP_83,
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        SetList::TYPE_DECLARATION,
        SetList::EARLY_RETURN,
    ])
    ->withImportNames(importShortClasses: false);
