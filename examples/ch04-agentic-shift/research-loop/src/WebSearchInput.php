<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Exception\InvalidToolInputException;

/**
 * Validated `web_search` arguments.
 *
 * The type itself is the guarantee: you cannot hold a `WebSearchInput` whose
 * query is too short, so nothing downstream has to re-check. This is what the
 * TypeScript original gets from `z.object({ query: z.string().min(3) })`.
 */
final readonly class WebSearchInput
{
    /** Mirrors the TypeScript `z.string().min(3)`. */
    public const int MIN_QUERY_LENGTH = 3;

    public function __construct(public string $query)
    {
        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            throw new InvalidToolInputException(sprintf(
                'web_search query must be at least %d characters, got %d.',
                self::MIN_QUERY_LENGTH,
                mb_strlen($query),
            ));
        }
    }
}
