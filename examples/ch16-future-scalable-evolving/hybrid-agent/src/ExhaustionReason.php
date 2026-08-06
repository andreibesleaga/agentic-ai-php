<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Why a run stopped without executing anything.
 *
 * The two string values are the TypeScript union members verbatim
 * (`"budget-exhausted" | "iteration-cap"`); they are printed by the CLI and
 * written into every reflection record, so all three ports agree byte for byte.
 */
enum ExhaustionReason: string
{
    /** The token meter reached the cap before a plan could be executed. */
    case BudgetExhausted = 'budget-exhausted';

    /** Every iteration was spent and no proposal ever validated. */
    case IterationCap = 'iteration-cap';
}
