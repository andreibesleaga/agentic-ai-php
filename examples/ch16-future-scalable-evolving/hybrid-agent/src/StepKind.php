<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7.4 — the two things a plan step can be.
 *
 * The TypeScript writes this as `z.enum(["tool", "exec"])`. A backed enum is the
 * PHP equivalent, and it is what makes the orchestrator's dispatch a `match`
 * over a closed set rather than a string comparison that can silently drift.
 */
enum StepKind: string
{
    /** A typed MCP tool call — validated arguments, a schema, an audit trail. */
    case Tool = 'tool';

    /** An arbitrary shell command, run in the sandbox. */
    case Exec = 'exec';
}
