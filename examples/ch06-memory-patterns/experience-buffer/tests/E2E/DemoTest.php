<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\E2E;

use PHPUnit\Framework\TestCase;

/**
 * The process boundary: `bin/main.php` run as a real command.
 *
 * The demo seeds its randomiser and uses a fixed timestamp base, so this can
 * assert that two separate processes print byte-identical output — which is the
 * determinism claim the README makes, verified rather than asserted.
 */
final class DemoTest extends TestCase
{
    private const string ENTRY_POINT = __DIR__ . '/../../bin/main.php';

    /** @return array{0:int,1:string} exit code and stdout */
    private function runDemo(): array
    {
        $output = [];
        $exitCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::ENTRY_POINT) . ' 2>/dev/null', $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }

    public function testTheDemoExitsZeroWithNoKeysAndNoNetwork(): void
    {
        [$exitCode, $stdout] = $this->runDemo();

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Stored 10 experiences.', $stdout);
    }

    public function testTheDemoShowsFailuresDominatingTheReplaySample(): void
    {
        [, $stdout] = $this->runDemo();

        // Priority 1.0 (failures) vs 0.2 (successes): the top of the table is
        // the whole point of prioritised replay.
        self::assertStringContainsString('failure  priority=1.00', $stdout);
        self::assertStringContainsString('replayed ~5x more often', $stdout);
    }

    public function testTwoRunsPrintIdenticalSelectionCounts(): void
    {
        [, $first] = $this->runDemo();
        [, $second] = $this->runDemo();

        // The temp path differs per run; everything after it must not.
        $strip = static fn (string $out): string => preg_replace('#persisting to \S+#', '', $out) ?? $out;

        self::assertSame($strip($first), $strip($second));
    }
}
