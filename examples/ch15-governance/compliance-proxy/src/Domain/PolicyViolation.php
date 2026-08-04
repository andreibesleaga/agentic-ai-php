<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain;

/**
 * One reason a request was refused.
 *
 * The TypeScript original passes bare strings around. Making the violation a
 * value object costs one class and buys two things worth having in a governance
 * example: the type says "this string is evidence, not a log line", and the
 * places that must render it — the HTTP body and the audit record — go through
 * one method instead of three ad-hoc `join`s.
 *
 * The message text is preserved verbatim from the TypeScript original: it is
 * asserted by the test suites of both implementations.
 */
final readonly class PolicyViolation
{
    public function __construct(public string $message)
    {
    }

    /**
     * @param list<self> $violations
     *
     * @return list<string>
     */
    public static function messages(array $violations): array
    {
        return array_map(static fn (self $violation): string => $violation->message, $violations);
    }

    /**
     * @param list<string> $messages
     *
     * @return list<self>
     */
    public static function fromMessages(array $messages): array
    {
        return array_map(static fn (string $message): self => new self($message), $messages);
    }
}
