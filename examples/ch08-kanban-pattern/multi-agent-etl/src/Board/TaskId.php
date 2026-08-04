<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Board;

/**
 * The four cards on the board.
 *
 * The backing values are KaibanJS' implicit task ids — `{taskResult:task1}` in
 * the TypeScript original resolves against the first task on the team. Keeping
 * them as an enum means the interpolation key, the board key and the offline
 * fake's script key are all the same closed set.
 */
enum TaskId: string
{
    case TASK1 = 'task1';
    case TASK2 = 'task2';
    case TASK3 = 'task3';
    case TASK4 = 'task4';
}
