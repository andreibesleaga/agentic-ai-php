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

use Rector\CodeQuality\Rector\BooleanNot\SimplifyDeMorganBinaryRector;
use Rector\CodeQuality\Rector\ClassMethod\LocallyCalledStaticMethodToNonStaticRector;
use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\Attribute\SortAttributeNamedArgsRector;
use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Concat\RemoveConcatAutocastRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\DeadCode\Rector\Node\RemoveNonExistingVarAnnotationRector;
use Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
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

        // ---------------------------------------------------------------
        // Rules muted after a full repo-wide review of their proposed diff.
        // Each one is a readability regression in a *printed* book listing,
        // not a modernisation. Reasons are one line each, on purpose.
        // ---------------------------------------------------------------

        // Rewrites `$plan === null` as `!$plan instanceof Plan`. Reads worse,
        // and mixes idioms inside one condition when only some operands are
        // objects (`$a !== null && $b instanceof ImageMime`). Rector 2.8 moved
        // this rewrite here from `FlipTypeControlToUseExclusiveTypeRector`.
        ExplicitNullableObjectInstanceRector::class,

        // `private static` on a pure helper is a deliberate signal here ("does
        // not touch instance state"); demoting 60 files' worth to `$this->`
        // is churn with no behavioural or clarity gain.
        LocallyCalledStaticMethodToNonStaticRector::class,

        // Turns `is_bool($v) || !(is_int($v) || is_float($v))` into a mixed
        // `||`/`&&` chain, losing the explicit "not a number" grouping the
        // adjacent comment explains.
        SimplifyDeMorganBinaryRector::class,

        // Flips `$usage === null ? 0 : $usage->promptTokens` into an
        // `instanceof` ternary and emits stray parens (`: (0)`), or folds it
        // into `$usage->promptTokens ?? 0`, which hides the null check the
        // listing shows. Rector 2.8 split `SwitchNegatedTernaryRector` into
        // these two rules.
        FlipNegatedTernaryInstanceofRector::class,
        TernaryToNullsafeCoalesceRector::class,

        // Rewrites `dirname(__DIR__) . '/fixtures'` as `__DIR__ . '/../fixtures'`:
        // the path then carries a `..` segment into messages and comparisons.
        DirnameDirConcatStringToDirectStringPathRector::class,

        // Where `previous:` is already passed by name it inserts a positional
        // `$e->getCode()` as well — that changes the thrown exception's code,
        // which is a behaviour change, not a cleanup.
        ThrowWithPreviousExceptionRector::class,

        // The `(string)` casts it removes are deliberate: PSR-3's
        // `string|Stringable` message and Reflection's `?ReflectionType`.
        RemoveConcatAutocastRector::class,

        // Alphabetises `#[Schema(...)]` named arguments. Pure cosmetics on
        // attribute payloads that are reproduced in the book.
        SortAttributeNamedArgsRector::class,

        // Drops the explicit `new ChatMessage('assistant', null)` argument in
        // tests whose whole subject is the null content.
        RemoveNullArgOnNullDefaultParamRector::class,

        // Reads a `@var` on a `return` as unattached and deletes it. Here it is
        // load-bearing: it is what narrows `array` to `array<string, mixed>`,
        // and without it PHPStan level 9 fails the return type.
        RemoveNonExistingVarAnnotationRector::class => [
            __DIR__ . '/examples/ch11-a2a-protocol/concierge-vendor/src/ConciergeResult.php',
        ],

        // Promotion is applied where the property is typed. These classes hold
        // a `resource`, which has no type declaration: promoting them deletes
        // the `/** @var resource */` PHPStan level 9 reads, and folds a
        // documented multi-line constructor onto a 140-character line.
        //
        // The clocks are a second, different case: promotion renames the
        // constructor parameter to the property name, so `$start` — the value
        // the clock *starts* at, before it ticks — becomes `$now`/`$current`.
        // That is a worse name in a listing and a named-argument break.
        ClassPropertyAssignToConstructorPromotionRector::class => [
            __DIR__ . '/examples/ch03-agentic-patterns/patterns-sampler/src/FixedClock.php',
            __DIR__ . '/examples/ch05-agentic-data/memory-data/tests/Support/TickingClock.php',
            __DIR__ . '/examples/ch14-observability-testing-economics/observable-agent/src/FixedClock.php',
            __DIR__ . '/examples/ch11-a2a-protocol/concierge-vendor/src/VendorProcess.php',
            __DIR__ . '/examples/ch12-mcp-protocol/enterprise-telemetry/src/Diagnostics.php',
            __DIR__ . '/examples/ch12-mcp-protocol/enterprise-telemetry/src/TelemetryDemo.php',
            __DIR__ . '/examples/ch13-advanced-agentic/personal-agent/src/AgentMessageHandler.php',
            __DIR__ . '/examples/ch13-advanced-agentic/personal-agent/src/CliChannel.php',
            __DIR__ . '/examples/ch13-advanced-agentic/personal-agent/src/Diagnostics.php',
            __DIR__ . '/examples/ch13-advanced-agentic/personal-agent/src/PairCli.php',
            __DIR__ . '/examples/ch13-advanced-agentic/personal-agent/src/Telemetry.php',
            __DIR__ . '/examples/ch16-future-scalable-evolving/hybrid-agent/src/HybridAgentCli.php',
            __DIR__ . '/examples/ch16-future-scalable-evolving/hybrid-agent/tests/Support/McpServerProcess.php',
            __DIR__ . '/examples/ch17-ethics-alignment-sustainability/AgenticMedicalImagingHelper/src/Cli/StreamOutput.php',
        ],
    ])
    ->withPhpSets(php83: true)
    // PHPMD 2.15's parser cannot read `new readonly class` (PHP 8.3 readonly
    // anonymous classes) and aborts on the whole file. A complexity gate that
    // silently stops analysing a file is worse than one rule's worth of
    // modernisation, so this rule stays off until PHPMD catches up.
    ->withSkip([\Rector\Php83\Rector\Class_\ReadOnlyAnonymousClassRector::class])
    ->withSets([
        LevelSetList::UP_TO_PHP_83,
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        SetList::TYPE_DECLARATION,
        SetList::EARLY_RETURN,
    ])
    ->withImportNames(importShortClasses: false);
