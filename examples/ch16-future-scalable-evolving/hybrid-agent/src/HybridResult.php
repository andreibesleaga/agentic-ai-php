<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * The typed outcome of one run.
 *
 * The TypeScript models this as a discriminated union
 * (`HybridResultOk | HybridResultErr`) keyed on `ok`. PHP has no union of object
 * shapes, so the discriminant is the reason itself: `reason === null` **is**
 * success, and the two named constructors are the only ways to build one. That
 * removes the "ok: true with a reason" state the TypeScript type forbids but a
 * five-argument constructor would happily allow.
 */
final readonly class HybridResult
{
    /** @param list<array<string, mixed>> $trace */
    private function __construct(
        public ?ExhaustionReason $reason,
        public array $trace,
        public int $iterations,
        public int $totalTokens,
    ) {
    }

    /** @param list<array<string, mixed>> $trace */
    public static function completed(array $trace, int $iterations, int $totalTokens): self
    {
        return new self(null, $trace, $iterations, $totalTokens);
    }

    /** @param list<array<string, mixed>> $trace */
    public static function exhausted(
        ExhaustionReason $reason,
        array $trace,
        int $iterations,
        int $totalTokens,
    ): self {
        return new self($reason, $trace, $iterations, $totalTokens);
    }

    public function isOk(): bool
    {
        return $this->reason === null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ok' => $this->isOk(),
            'reason' => $this->reason?->value,
            'trace' => $this->trace,
            'iterations' => $this->iterations,
            'totalTokens' => $this->totalTokens,
        ];
    }
}
