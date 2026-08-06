<?php

declare(strict_types=1);

namespace AgenticAi\Ch16\HybridAgent;

/**
 * Ch16 §16.7 — the CLI, as a class so it can be exercised without a subprocess.
 *
 * It wires the three collaborators and prints the typed result. Every decision
 * lives in the classes below it; this one only assembles them and reports.
 *
 * Offline (no `OPENROUTER_API_KEY`) the planner is deterministic, so the run is
 * reproducible. If the MCP server is not running, the tool step comes back as an
 * `{"error": …}` entry in the trace and the run still completes — start
 * `src/server.php` in another shell to see real rows.
 */
final class HybridAgentCli
{
    public const string DEFAULT_GOAL = 'Use the query_orders MCP tool to list 3 orders for customer '
        . OrdersSeeder::DEMO_CUSTOMER_ID . '. Then return done.';

    /** @var resource */
    private $output;

    /** @param resource $output */
    public function __construct(private readonly Config $config, $output)
    {
        $this->output = $output;
    }

    /** @return int the process exit code */
    public function run(string $goal): int
    {
        $planner = PlannerFactory::fromSettings($this->config->planner);
        $sandbox = new LocalSandbox();
        $orchestrator = new HybridOrchestrator(
            new ReflectionWriter(new SystemClock(), $this->config->reflectionsPath),
        );

        $this->write("goal: {$goal}\n");
        $this->write('mode: ' . ($planner->isLive() ? 'live (OpenRouter)' : 'offline (deterministic planner)') . "\n");
        $this->write("mcp:  {$this->config->mcpEndpoint}\n");

        try {
            $result = $orchestrator->run($goal, new HybridContext(
                $planner,
                $sandbox,
                new HttpMcpClient($this->config->mcpEndpoint),
                $this->config->limits,
            ));
        } finally {
            $sandbox->close();
        }

        $this->report($result);

        return $result->isOk() ? 0 : 1;
    }

    /**
     * The goal is the joined argv tail, or the demo goal when none was given.
     *
     * @param list<string> $arguments
     */
    public static function goalFrom(array $arguments): string
    {
        $goal = trim(implode(' ', $arguments));

        return $goal !== '' ? $goal : self::DEFAULT_GOAL;
    }

    private function report(HybridResult $result): void
    {
        $json = json_encode($result->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        $this->write("\n--- result ---\n{$json}\n");
        $this->write("reflections: {$this->config->reflectionsPath}\n");
    }

    private function write(string $text): void
    {
        fwrite($this->output, $text);
    }
}
