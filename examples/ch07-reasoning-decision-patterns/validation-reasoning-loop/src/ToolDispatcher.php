<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Executes one validated step. The seam that lets the loop be tested without a
 * real toolset, and lets a test record the exact order in which tools fired —
 * which is how "no tool ran before the plan cleared the gates" is proved rather
 * than asserted.
 */
interface ToolDispatcher
{
    /** @return mixed whatever the tool produced @throws \Throwable when the tool fails */
    public function dispatch(Step $step): mixed;
}
