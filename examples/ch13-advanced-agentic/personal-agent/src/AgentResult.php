<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * The outcome of one run: an answer, or a typed refusal.
 *
 * The TypeScript original expresses this as a discriminated union on `ok`, and
 * the Python port as two dataclasses. Here it is one immutable value with two
 * named constructors, discriminated by `reason`: `null` means the run produced
 * an answer, anything else means it did not. That keeps `ok` derived rather
 * than stored, so the two fields cannot disagree.
 *
 * Both shapes carry the trace. A failed run is exactly the one whose spans you
 * want, so the trace is not an extra reserved for the success path.
 */
final readonly class AgentResult
{
    /** @param list<Span> $trace */
    private function __construct(
        public ?FailureReason $reason,
        public string $output,
        public ?string $detail,
        private array $trace,
    ) {
    }

    /** @param list<Span> $trace */
    public static function answered(string $output, array $trace): self
    {
        return new self(null, $output, null, $trace);
    }

    /** @param list<Span> $trace */
    public static function refused(FailureReason $reason, array $trace, ?string $detail = null): self
    {
        return new self($reason, '', $detail, $trace);
    }

    public function isOk(): bool
    {
        return $this->reason === null;
    }

    /** @return list<Span> */
    public function trace(): array
    {
        return $this->trace;
    }

    /**
     * What the channel says back to the sender.
     *
     * One place decides what a refusal looks like, and the rendering is the
     * TypeScript original's verbatim — add a second channel and the wording
     * cannot drift, because there is only one wording.
     */
    public function reply(): string
    {
        if ($this->reason === null) {
            return $this->output;
        }

        return sprintf(
            'Sorry — %s.%s',
            $this->reason->value,
            $this->detail === null ? '' : ' ' . $this->detail,
        );
    }
}
