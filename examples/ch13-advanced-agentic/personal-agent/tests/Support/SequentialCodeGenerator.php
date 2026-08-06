<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\CodeGenerator;

/** Pairing codes a test can predict: `CODE01`, `CODE02`, … */
final class SequentialCodeGenerator implements CodeGenerator
{
    private int $issued = 0;

    public function next(): string
    {
        ++$this->issued;

        return sprintf('CODE%02d', $this->issued);
    }
}
