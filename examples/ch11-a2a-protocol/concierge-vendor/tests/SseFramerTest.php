<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\SseFramer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Framing is the client's half of SSE, and the bug it hides — a frame split
 * across two socket reads — only shows up under a chunk size nobody chose.
 */
#[CoversClass(SseFramer::class)]
final class SseFramerTest extends TestCase
{
    private const string STREAM = "event: task-status\ndata: {\"n\":1}\n\n"
        . "event: event\ndata: {\"n\":2}\n\n"
        . "event: close\ndata: \n\n";

    /** @return iterable<string, array{int}> */
    public static function chunkSizes(): iterable
    {
        yield 'byte at a time' => [1];
        yield 'three bytes' => [3];
        yield 'seven bytes' => [7];
        yield 'one socket read' => [4096];
    }

    #[DataProvider('chunkSizes')]
    public function test_it_reassembles_frames_across_any_chunk_boundary(int $chunkSize): void
    {
        $framer = new SseFramer();
        $payloads = [];

        foreach (str_split(self::STREAM, $chunkSize) as $chunk) {
            foreach ($framer->feed($chunk) as $payload) {
                $payloads[] = $payload;
            }
        }

        self::assertSame(['{"n":1}', '{"n":2}', ''], $payloads);
    }

    public function test_it_yields_nothing_until_a_frame_is_complete(): void
    {
        $framer = new SseFramer();

        self::assertSame([], $framer->feed("data: {\"n\":1}\n"));
        self::assertSame(['{"n":1}'], $framer->feed("\n"));
    }

    public function test_it_ignores_frames_that_carry_no_data_line(): void
    {
        $framer = new SseFramer();

        self::assertSame([], $framer->feed(": keep-alive comment\n\n"));
        self::assertSame([], $framer->feed("id: 7\nevent: ping\n\n"));
    }

    public function test_it_joins_multiple_data_lines_with_a_newline(): void
    {
        $framer = new SseFramer();

        self::assertSame(["first\nsecond"], $framer->feed("data: first\ndata: second\n\n"));
    }
}
