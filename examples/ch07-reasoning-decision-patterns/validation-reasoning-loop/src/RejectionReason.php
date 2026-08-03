<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Why a candidate plan was refused. The wire strings are the TypeScript
 * original's verbatim — they end up in the reflection text written to the
 * Chapter 6 buffer, and in the prompt sent back to the proposer on the next
 * attempt, so they are part of the observable contract rather than an internal
 * label.
 */
enum RejectionReason: string
{
    /** Gate 1: the candidate is not a well-formed plan at all. */
    case SchemaInvalid = 'schema-invalid';

    /** Gate 2 (Soft Symbolic Control, §7.6.2): a step cites no evidence. */
    case MissingEvidence = 'missing-evidence';

    /** Gate 2: this exact tool call has already been made this run. */
    case RedundantToolCall = 'redundant-tool-call';

    /** Gate 2: more than one `execute` step in a single plan. */
    case MutualExclusionViolated = 'mutual-exclusion-violated';

    /** Gate 3 (§7.8 step 4): required-tool coverage below the threshold. */
    case MetaCognitiveScoreTooLow = 'meta-cognitive-score-too-low';
}
