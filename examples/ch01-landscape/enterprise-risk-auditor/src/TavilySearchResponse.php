<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The narrowed shape of a Tavily `POST /search` reply: the `content` string of
 * each entry in `results`, and nothing else — the pipeline never needs a URL,
 * a score or a raw payload.
 *
 * Built only by {@see TavilySearcher::readResponse()}, which drops any result
 * whose `content` is missing or is not a string.
 */
final readonly class TavilySearchResponse
{
    /** @param list<string> $snippets */
    public function __construct(public array $snippets)
    {
    }
}
