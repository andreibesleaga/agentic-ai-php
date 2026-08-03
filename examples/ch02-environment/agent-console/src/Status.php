<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The verdict of a single environment check.
 *
 * A backed enum rather than string constants: the renderer prints `$status->value`
 * and every comparison is exhaustive, so a typo cannot silently invent a sixth
 * status. None of these values is fatal — see {@see EnvironmentChecker} for why
 * the console always exits 0.
 */
enum Status: string
{
    /** The thing is present, resolvable, or reachable. */
    case Ok = 'OK';

    /** An optional variable or binary is absent. Never fatal here. */
    case Missing = 'MISSING';

    /** Present, but below the version floor this repository needs. */
    case TooOld = 'TOO OLD';

    /** A network probe ran and nothing answered. Never fatal here. */
    case Unreachable = 'UNREACHABLE';

    /** No probe was supplied, so the check could not run at all. */
    case Skipped = 'SKIPPED';
}
