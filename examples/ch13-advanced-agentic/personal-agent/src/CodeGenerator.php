<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Issues one pairing code.
 *
 * It is an interface for a single reason, and it is the right one: production
 * needs unpredictability and a test needs the opposite. Nothing in this
 * example's assertions may depend on randomness.
 */
interface CodeGenerator
{
    public function next(): string;
}
