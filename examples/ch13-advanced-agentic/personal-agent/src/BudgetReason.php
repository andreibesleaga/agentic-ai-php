<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Which of the three caps stopped the run. The values are the TypeScript
 * original's `BudgetReason` union, and the detail strings are the ones it put
 * on the channel — both are printed in the book, so both stay verbatim.
 */
enum BudgetReason: string
{
    case Tokens = 'tokens';

    case Iterations = 'iterations';

    case Wallclock = 'wallclock';

    public function detail(): string
    {
        return match ($this) {
            self::Tokens => 'token budget exhausted',
            self::Iterations => 'iteration budget exhausted',
            self::Wallclock => 'wall-clock budget exhausted',
        };
    }
}
