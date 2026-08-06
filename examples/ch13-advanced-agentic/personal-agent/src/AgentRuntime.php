<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmClientFactory;

/**
 * The composition root: one place that turns a {@see AgentConfig} into a
 * running agent, and one place that shuts it down again.
 *
 * `bin/main.php` is four statements because everything interesting is here, and
 * everything here is constructor injection — no container, no locator, no
 * globals. Reading {@see boot()} top to bottom is a complete map of what this
 * example is made of.
 *
 * It owns the MCP subprocess, which is why it owns {@see shutdown()}: the
 * client's `disconnect()` is what terminates the child, and a caller that
 * forgets leaves a stray PHP process behind.
 */
final readonly class AgentRuntime
{
    private function __construct(
        private McpFsClient $files,
        private MessageHandler $handler,
    ) {
    }

    /**
     * @param array<string, string> $env
     * @param resource              $traceOutput where telemetry spans go — STDERR in production
     */
    public static function boot(AgentConfig $config, array $env, $traceOutput): self
    {
        // Fail before the subprocess exists: an agent whose boundary cannot be
        // enforced must not start at all.
        Sandbox::rootedAt($config->agentHome);

        $pairing = new PairingManager($config->pairingFile);
        $pairing->ensureCliApproved();

        $files = McpFsClient::connect($config->agentHome);
        $runConfig = RunConfig::forModel($config->model, $config->budget);

        $orchestrator = new Orchestrator(
            (new LlmClientFactory($env))->make(),
            new PairingGate($pairing),
            new ToolDispatcher($files),
            $runConfig,
        );

        // The run config already owns the production clock, so the handler and
        // the budget it enforces are measured against the very same one.
        return new self($files, new AgentMessageHandler($orchestrator, $runConfig->clock, $traceOutput));
    }

    public function handler(): MessageHandler
    {
        return $this->handler;
    }

    /**
     * The tool names the server really advertised — proof the handshake
     * happened, printed on STDERR at boot.
     *
     * @return list<string>
     */
    public function toolNames(): array
    {
        return $this->files->toolNames();
    }

    public function shutdown(): void
    {
        $this->files->disconnect();
    }
}
