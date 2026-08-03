<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Ingestion;

/**
 * The four source kinds every ingestion backend normalises into (§5.2).
 *
 * A backed enum rather than a union of string literals: the TypeScript
 * `'web' | 'document' | 'generated' | 'unknown'` becomes something PHP can
 * check at the type level instead of at the assertion level.
 */
enum ContentType: string
{
    case Web = 'web';
    case Document = 'document';
    case Generated = 'generated';
    case Unknown = 'unknown';
}
