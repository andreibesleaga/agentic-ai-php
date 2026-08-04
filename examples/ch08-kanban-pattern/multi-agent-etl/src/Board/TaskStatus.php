<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

/**
 * The five columns of the Kanban board.
 *
 * The names are KaibanJS' names, kept verbatim: the chapter's prose refers to
 * them and the TypeScript original calls `getTasksByStatus('AWAITING_VALIDATION')`
 * with exactly this string. NeuronAI has no concept of a task status — see
 * `README.md` — so this enum, and everything else in `Board/`, is hand-written.
 *
 * A backed enum rather than string constants: the set is closed, `match` over it
 * is exhaustive, and an invalid column cannot be constructed.
 */
enum TaskStatus: string
{
    case TODO = 'TODO';
    case DOING = 'DOING';
    case AWAITING_VALIDATION = 'AWAITING_VALIDATION';
    case VALIDATED = 'VALIDATED';
    case DONE = 'DONE';
}
