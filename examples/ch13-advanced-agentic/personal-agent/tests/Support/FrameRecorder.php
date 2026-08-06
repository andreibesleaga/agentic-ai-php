<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use Mcp\Server\Transport\InMemoryTransport;
use Symfony\Component\Uid\Uuid;

/**
 * An in-process transport: JSON-RPC frames in, JSON-RPC frames out, no
 * subprocess and no clock.
 *
 * It extends the SDK's own `InMemoryTransport` but overrides `listen()`, and
 * the reason is worth knowing. The protocol layer does not hand a response
 * straight to the transport: for any message belonging to a session it *queues*
 * the response and expects the transport to drain the queue. `StdioTransport`
 * drains on every pass of its read loop; `InMemoryTransport::listen()` never
 * does, so out of the box it processes messages correctly and then drops every
 * reply on the floor. Draining after each frame — plus recording the
 * session-less immediate responses that do reach `send()` — is the whole fix.
 *
 * The same helper appears in the ch12 example; it is duplicated rather than
 * shared because each example must stand alone as a downloadable unit.
 */
final class FrameRecorder extends InMemoryTransport
{
    /** @var list<string> */
    private array $received = [];

    /** @param list<string> $frames the client-to-server messages, in order */
    public function __construct(private readonly array $frames)
    {
        parent::__construct();
    }

    /** @param array<string, mixed> $context */
    #[\Override]
    public function send(string $data, array $context): void
    {
        // Reached only by responses sent before a session exists — a parse error
        // or a request that arrived without an initialize handshake.
        $this->received[] = $data;

        parent::send($data, $context);
    }

    #[\Override]
    public function listen(): mixed
    {
        foreach ($this->frames as $frame) {
            $this->handleMessage($frame, $this->sessionId);
            $this->drain($this->sessionId);
        }

        $this->handleSessionEnd($this->sessionId);

        return null;
    }

    /**
     * Every frame the server sent back, in order.
     *
     * @return list<string>
     */
    public function received(): array
    {
        return $this->received;
    }

    private function drain(?Uuid $sessionId): void
    {
        foreach ($this->getOutgoingMessages($sessionId) as $outgoing) {
            $this->received[] = $outgoing['message'];
        }
    }
}
