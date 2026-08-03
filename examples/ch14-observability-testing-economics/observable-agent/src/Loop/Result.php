<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Loop;

/**
 * §14.9 — the typed run result. The port of the TypeScript `ResultSchema`.
 *
 * Every exit path out of the agent — success, guardrail trip, verifier
 * rejection — funnels through this one shape. That is what makes the loop's
 * failure modes **data** instead of exceptions, and it is why the reason
 * strings are a closed set worth testing: `budget-exhausted`,
 * `wall-clock-exceeded`, `iteration-cap`, `verifier-rejected: <why>`.
 *
 * `toArray()` reproduces the TypeScript's JSON exactly, including omitting the
 * absent optional field, because that JSON is what the book prints.
 */
final readonly class Result
{
    public function __construct(
        public bool $ok,
        public RunProgress $progress,
        public ?string $output = null,
        public ?string $reason = null,
    ) {
    }

    public function iterations(): int
    {
        return $this->progress->iterations;
    }

    public function totalTokens(): int
    {
        return $this->progress->totalTokens;
    }

    /** @return array<string, bool|int|string> */
    public function toArray(): array
    {
        $payload = ['ok' => $this->ok];
        if ($this->output !== null) {
            $payload['output'] = $this->output;
        }
        if ($this->reason !== null) {
            $payload['reason'] = $this->reason;
        }
        $payload['iterations'] = $this->progress->iterations;
        $payload['totalTokens'] = $this->progress->totalTokens;

        return $payload;
    }
}
