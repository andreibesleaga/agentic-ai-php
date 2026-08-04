<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

/**
 * Port of `readSseEvents()` in `src/concierge.ts` — the whole of SSE framing.
 *
 * Framing is the client's job, and this is all of it: accumulate bytes, cut on
 * the blank line, keep the `data:` lines, hand the payload up. A frame can
 * arrive split across any number of TCP reads, so the buffer has to survive
 * between chunks; that is the only reason this is a class and not a function.
 *
 * `event:` and `id:` lines are ignored here exactly as concierge.ts ignores
 * them — the SDK's `SSEStreamer` emits an `event:` name on every frame, which
 * the TypeScript original never does.
 */
final class SseFramer
{
    private const string FRAME_SEPARATOR = "\n\n";
    private const string DATA_PREFIX = 'data:';

    private string $buffer = '';

    /**
     * @param  string       $chunk raw bytes as they came off the socket
     * @return list<string> the `data:` payload of every frame completed by this
     *                      chunk, in order; empty when the frame is still partial
     */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;
        $payloads = [];

        while (($separator = strpos($this->buffer, self::FRAME_SEPARATOR)) !== false) {
            $frame = substr($this->buffer, 0, $separator);
            $this->buffer = substr($this->buffer, $separator + strlen(self::FRAME_SEPARATOR));

            $payload = self::payloadOf($frame);
            if ($payload !== null) {
                $payloads[] = $payload;
            }
        }

        return $payloads;
    }

    /** A frame may carry several `data:` lines; SSE joins them with newlines. */
    private static function payloadOf(string $frame): ?string
    {
        $lines = [];
        foreach (explode("\n", $frame) as $line) {
            if (str_starts_with($line, self::DATA_PREFIX)) {
                $lines[] = ltrim(substr($line, strlen(self::DATA_PREFIX)));
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
