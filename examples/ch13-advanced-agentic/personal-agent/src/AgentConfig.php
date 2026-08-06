<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmClientFactory;

/**
 * Everything read from the environment, read exactly once, at the edge.
 *
 * Nothing deeper in the example touches `getenv()`. That is what makes a test
 * able to construct any configuration it likes without exporting variables, and
 * what makes the answer to "where does `AGENT_HOME` come from?" a single file.
 */
final readonly class AgentConfig
{
    public const string AGENT_HOME_VAR = 'AGENT_HOME';

    public const string PAIRING_FILE_VAR = 'PAIRING_FILE';

    public function __construct(
        public string $agentHome,
        public string $pairingFile,
        public BudgetOptions $budget,
        public string $model,
    ) {
    }

    /**
     * The defaults are this example's own `agent-home/` and `pairing.json`, as
     * absolute paths, so the agent behaves the same wherever it was launched
     * from — a relative sandbox root that moves with the CWD is not a boundary.
     *
     * @param array<string, string> $env
     */
    public static function fromEnvironment(array $env): self
    {
        $home = $env[self::AGENT_HOME_VAR] ?? '';
        $pairing = $env[self::PAIRING_FILE_VAR] ?? '';

        return new self(
            agentHome: $home === '' ? self::exampleDir() . '/agent-home' : $home,
            pairingFile: $pairing === '' ? self::exampleDir() . '/pairing.json' : $pairing,
            budget: BudgetOptions::fromEnvironment($env),
            model: (new LlmClientFactory($env))->model(),
        );
    }

    public static function exampleDir(): string
    {
        return \dirname(__DIR__);
    }
}
