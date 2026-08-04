<?php

declare(strict_types=1);

namespace AgenticAi\Ch11\ConciergeVendor;

/**
 * Port of the `ConciergeResult` interface in `src/concierge.ts`: what the
 * Concierge has after a completed A2A task.
 */
final readonly class ConciergeResult
{
    /**
     * @param array<string, mixed> $artifact       the Artifact as it arrived on the wire
     * @param list<string>         $observedStates task states in the order they streamed
     */
    public function __construct(
        public string $taskId,
        public array $artifact,
        public array $observedStates,
    ) {
    }

    /** The Artifact's human-readable Part — written by the model, or templated. */
    public function text(): ?string
    {
        $text = $this->firstPart('text')['text'] ?? null;

        return is_string($text) ? $text : null;
    }

    /**
     * The Artifact's structured Part — identical live or offline.
     *
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        $data = $this->firstPart('data')['data'] ?? null;

        /** @var array<string, mixed>|null */
        return is_array($data) ? $data : null;
    }

    /** @return array<string, mixed> */
    private function firstPart(string $kind): array
    {
        $parts = $this->artifact['parts'] ?? [];
        if (!is_array($parts)) {
            return [];
        }

        foreach ($parts as $part) {
            if (is_array($part) && ($part['kind'] ?? null) === $kind) {
                /** @var array<string, mixed> $part */
                return $part;
            }
        }

        return [];
    }
}
