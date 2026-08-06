<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Unit;

use AgenticAi\Ch16\HybridAgent\ExhaustionReason;
use AgenticAi\Ch16\HybridAgent\HybridResult;
use AgenticAi\Ch16\HybridAgent\ReflectionWriter;
use AgenticAi\Tests\Ch16\HybridAgent\Support\FixedClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FixedClock.php';

/**
 * Port of the TypeScript `tests/reflection.test.ts`.
 *
 * The clock is pinned, so `at` is an exact assertion rather than a "looks like a
 * date" one — the difference between a test and a hope.
 */
final class ReflectionWriterTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/reflection-' . bin2hex(random_bytes(6)) . '.jsonl';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    #[Test]
    public function it_appends_a_single_valid_jsonl_line(): void
    {
        $writer = new ReflectionWriter(new FixedClock(), $this->path);

        $writer->write('test', HybridResult::exhausted(
            ExhaustionReason::IterationCap,
            [['rejected' => 'schema']],
            5,
            10,
        ));

        $lines = $this->lines();
        self::assertCount(1, $lines);
        self::assertSame(
            [
                'at' => FixedClock::NOW,
                'goal' => 'test',
                'reason' => 'iteration-cap',
                'iterations' => 5,
                'trace' => [['rejected' => 'schema']],
            ],
            json_decode($lines[0], true, 512, \JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function it_appends_on_repeat_calls_because_the_experience_buffer_is_append_only(): void
    {
        $writer = new ReflectionWriter(new FixedClock(), $this->path);

        $writer->write('a', HybridResult::exhausted(ExhaustionReason::IterationCap, [], 1, 0));
        $writer->write('b', HybridResult::exhausted(ExhaustionReason::BudgetExhausted, [], 2, 0));

        $lines = $this->lines();
        self::assertCount(2, $lines);
        self::assertSame('a', $this->decode($lines[0])['goal']);
        self::assertSame('b', $this->decode($lines[1])['goal']);
        self::assertSame('budget-exhausted', $this->decode($lines[1])['reason']);
    }

    #[Test]
    public function it_reports_the_path_it_writes_to(): void
    {
        self::assertSame($this->path, (new ReflectionWriter(new FixedClock(), $this->path))->path());
    }

    /** @return list<string> */
    private function lines(): array
    {
        return explode("\n", trim((string) file_get_contents($this->path)));
    }

    /** @return array<string, mixed> */
    private function decode(string $line): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($line, true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
