<?php

declare(strict_types=1);

/**
 * Ch13 §13.10 personal-agent entry point.
 *
 *   echo "what's in notes.md?" | php examples/ch13-advanced-agentic/personal-agent/bin/main.php
 *   php examples/ch13-advanced-agentic/personal-agent/bin/main.php      # interactive, Ctrl-D to exit
 *
 * Keyless by default: with no `ANTHROPIC_API_KEY` the LLM seam serves a
 * scripted two-turn trace — but the file is still read for real, through a real
 * MCP server subprocess sandboxed to `AGENT_HOME`. Only the model is fake.
 *
 * Replies go to STDOUT. Telemetry spans, the boot banner and the child's own
 * diagnostics go to STDERR, so a piped transcript contains answers and nothing
 * else.
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

use AgenticAi\Ch13\PersonalAgent\AgentConfig;
use AgenticAi\Ch13\PersonalAgent\AgentRuntime;
use AgenticAi\Ch13\PersonalAgent\CliChannel;
use AgenticAi\Ch13\PersonalAgent\Exception\InvalidWorkspaceException;

/** @var array<string, string> $env */
$env = getenv();
$config = AgentConfig::fromEnvironment($env);

try {
    $runtime = AgentRuntime::boot($config, $env, \STDERR);
} catch (InvalidWorkspaceException $failure) {
    fwrite(\STDERR, '[fatal] ' . $failure->getMessage() . "\n");

    exit(1);
}

fwrite(\STDERR, sprintf(
    "[agent] sandboxed to %s; server tools: %s\n",
    $config->agentHome,
    implode(', ', $runtime->toolNames()),
));

try {
    CliChannel::forStdio()->run($runtime->handler());
} finally {
    // Terminates the MCP server subprocess on the error path too.
    $runtime->shutdown();
}

exit(0);
