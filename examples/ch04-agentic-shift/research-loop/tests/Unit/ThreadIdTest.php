<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch04\ResearchLoop\Unit;

use AgenticAi\Ch04\ResearchLoop\CheckpointStore;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedCheckpointException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The thread id becomes part of a file name, so only a plain id may pass. */
#[CoversClass(CheckpointStore::class)]
final class ThreadIdTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function badThreadIds(): iterable
    {
        yield 'parent directory' => ['../outside'];
        yield 'slash' => ['a/b'];
        yield 'backslash' => ['a\\b'];
        yield 'empty' => [''];
        yield 'dot' => ['a.b'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'trailing newline' => ["ok\n"];
    }

    #[DataProvider('badThreadIds')]
    public function testItRefusesAThreadIdThatCouldLeaveTheDirectory(string $threadId): void
    {
        $this->expectException(MalformedCheckpointException::class);
        $this->expectExceptionMessage('Thread id must be 1 to 64 characters');

        (new CheckpointStore(sys_get_temp_dir()))->path($threadId);
    }

    public function testItAcceptsAPlainId(): void
    {
        self::assertSame('/tmp/ck/run_1-a.json', (new CheckpointStore('/tmp/ck'))->path('run_1-a'));
    }
}
