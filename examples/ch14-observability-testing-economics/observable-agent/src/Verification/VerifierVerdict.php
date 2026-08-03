<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Verification;

/** PASS, or a reject with a reason. There is no third outcome and no exception. */
final readonly class VerifierVerdict
{
    public function __construct(
        public bool $passed,
        public string $reason,
    ) {
    }
}
