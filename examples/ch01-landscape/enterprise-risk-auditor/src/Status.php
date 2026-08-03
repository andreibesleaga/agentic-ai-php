<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The audit lifecycle — the TypeScript `VendorRiskState['status']` union from
 * `lib/types.ts`, value for value.
 *
 * A backed enum keeps the wire strings identical to the original while making a
 * mistyped status a fatal error instead of a silently-wrong branch. `Error` is
 * declared because the TypeScript union declares it; like the original, no stage
 * ever sets it — a failing stage degrades to its fixture instead (see
 * {@see FirecrawlScraper}).
 */
enum Status: string
{
    case Scanning = 'scanning';
    case RagCheck = 'rag_check';
    case Analyzing = 'analyzing';
    case AwaitingApproval = 'awaiting_approval';
    case Complete = 'complete';
    case Rejected = 'rejected';
    case Error = 'error';
}
