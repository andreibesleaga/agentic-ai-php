<?php

declare(strict_types=1);

/**
 * Operator-side pairing CLI (Ch13 §13.7.1).
 *
 *   php examples/ch13-advanced-agentic/personal-agent/bin/pair.php list
 *   php examples/ch13-advanced-agentic/personal-agent/bin/pair.php approve telegram 123456789
 *   php examples/ch13-advanced-agentic/personal-agent/bin/pair.php approve-code AB12CD
 *   php examples/ch13-advanced-agentic/personal-agent/bin/pair.php revoke telegram 123456789
 *
 * Writes the same `pairing.json` the running agent reads (`PAIRING_FILE`
 * overrides the path). Exit codes: 0 fine, 1 unknown code, 2 bad usage.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch13\PersonalAgent\AgentConfig;
use AgenticAi\Ch13\PersonalAgent\PairCli;
use AgenticAi\Ch13\PersonalAgent\PairingManager;

/** @var array<string, string> $env */
$env = getenv();

/** @var list<string> $arguments */
$arguments = array_values(\array_slice($argv, 1));

exit((new PairCli(
    new PairingManager(AgentConfig::fromEnvironment($env)->pairingFile),
    \STDOUT,
    \STDERR,
))->run($arguments));
