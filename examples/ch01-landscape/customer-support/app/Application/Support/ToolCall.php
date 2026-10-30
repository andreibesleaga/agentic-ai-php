<?php

declare(strict_types=1);

namespace App\Application\Support;

/**
 * One tool invocation, kept in the reply so the transcript can show it.
 *
 * Recording the call rather than logging it is what makes "the billing worker
 * looked the orders up before answering" an assertion instead of a mock
 * expectation.
 */
final readonly class ToolCall
{
    /** The order lookup's one name, shared by both workers and the live tool (the TypeScript `lookup_order`). */
    public const string LOOKUP_ORDER = 'lookup_order';

    /**
     * @param  array<string, string|int>  $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments,
        public string $result,
    ) {
    }

    public function signature(): string
    {
        $parts = [];

        foreach ($this->arguments as $key => $value) {
            $parts[] = sprintf('%s=%s', $key, is_string($value) ? "'".$value."'" : $value);
        }

        return sprintf('%s(%s)', $this->name, implode(', ', $parts));
    }
}
