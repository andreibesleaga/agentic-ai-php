<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * What the research stage collects: the vendor's own security documentation and
 * whatever breach coverage a web search turned up. The TypeScript original
 * returns an anonymous `{ docs, news }` object; a named readonly pair says the
 * same thing and survives PHPStan level 9.
 */
final readonly class Intelligence
{
    public function __construct(
        public string $docs,
        public string $news,
    ) {
    }
}
