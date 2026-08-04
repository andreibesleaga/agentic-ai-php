<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

use AgenticAi\Ch11\ConciergeVendor\Exception\StreamFailedException;

/**
 * Consumes the Vendor's stream events and reduces them to a {@see ConciergeResult}.
 *
 * This is the `for await (const event of readSseEvents(...))` block of
 * `src/concierge.ts`, lifted into its own object so the parser can be tested
 * against synthetic frames with no server in the loop.
 *
 * The one real difference from the TypeScript is documented deviation (3): the
 * SDK puts each event inside a full JSON-RPC envelope,
 * `{"jsonrpc":"2.0","id":1,"result":{"kind":…}}`, so `result` is unwrapped
 * before matching on `kind`. Envelopes without a `result` (the SDK's trailing
 * `event: close` frame, or an `error` frame) carry no event and are skipped.
 * A payload that already has `kind` at the top level — i.e. one written by the
 * TypeScript Vendor — is accepted as-is, which is what makes this client
 * interoperable with the original implementation.
 */
final class StreamEventCollector
{
    private ?string $taskId = null;

    /** @var array<string, mixed>|null */
    private ?array $artifact = null;

    /** @var list<string> */
    private array $observedStates = [];

    /** @param (\Closure(string): void)|null $log */
    public function __construct(private readonly ?\Closure $log = null)
    {
    }

    /** @param array<string, mixed> $envelope one decoded SSE `data:` payload */
    public function __invoke(array $envelope): void
    {
        $event = $envelope['result'] ?? $envelope;
        if (!is_array($event) || !is_string($event['kind'] ?? null)) {
            return;
        }

        match ($event['kind']) {
            'status-update' => $this->recordStatus($event),
            'artifact-update' => $this->recordArtifact($event),
            default => null,
        };
    }

    public function result(): ConciergeResult
    {
        if ($this->taskId === null || $this->artifact === null) {
            // Same failure message as concierge.ts.
            throw new StreamFailedException('Stream ended without taskId or artifact');
        }

        return new ConciergeResult($this->taskId, $this->artifact, $this->observedStates);
    }

    /** @param array<string, mixed> $event */
    private function recordStatus(array $event): void
    {
        $taskId = $this->rememberTaskId($event);
        $status = $event['status'] ?? null;
        $state = is_array($status) ? $status['state'] ?? null : null;
        if (!is_string($state)) {
            return;
        }

        $this->observedStates[] = $state;
        $this->say("Task {$taskId} status: {$state}");
    }

    /** @param array<string, mixed> $event */
    private function recordArtifact(array $event): void
    {
        $this->rememberTaskId($event);
        $artifact = $event['artifact'] ?? null;
        if (!is_array($artifact)) {
            return;
        }

        /** @var array<string, mixed> $artifact */
        $this->artifact = $artifact;

        $result = new ConciergeResult($this->taskId ?? '', $artifact, []);
        $text = $result->text();
        if ($text !== null) {
            $this->say("Artifact text: {$text}");
        }
        $data = $result->data();
        if ($data !== null) {
            $this->say('Artifact data: ' . (json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}'));
        }
    }

    /** @param array<string, mixed> $event */
    private function rememberTaskId(array $event): string
    {
        $taskId = $event['taskId'] ?? null;
        if ($this->taskId === null && is_string($taskId)) {
            $this->taskId = $taskId;
        }

        return $this->taskId ?? '';
    }

    private function say(string $line): void
    {
        if ($this->log !== null) {
            ($this->log)($line);
        }
    }
}
