<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\AgentConfig;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClientFactory;
use AgenticAi\Ch13\PersonalAgent\Llm\OfflineLlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\SafeLlmClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Everything read from the environment is read here, and only here. */
final class AgentConfigTest extends TestCase
{
    #[Test]
    public function an_empty_environment_points_at_this_examples_own_fixtures(): void
    {
        $config = AgentConfig::fromEnvironment([]);

        self::assertSame(AgentConfig::exampleDir() . '/agent-home', $config->agentHome);
        self::assertSame(AgentConfig::exampleDir() . '/pairing.json', $config->pairingFile);
        self::assertDirectoryExists($config->agentHome);
    }

    #[Test]
    public function the_defaults_are_absolute_so_the_boundary_does_not_move_with_the_cwd(): void
    {
        self::assertStringStartsWith('/', AgentConfig::fromEnvironment([])->agentHome);
    }

    #[Test]
    public function agent_home_and_the_pairing_file_are_overridable(): void
    {
        $config = AgentConfig::fromEnvironment([
            AgentConfig::AGENT_HOME_VAR => '/srv/notes',
            AgentConfig::PAIRING_FILE_VAR => '/srv/pairing.json',
        ]);

        self::assertSame('/srv/notes', $config->agentHome);
        self::assertSame('/srv/pairing.json', $config->pairingFile);
    }

    #[Test]
    public function the_model_defaults_to_the_typescript_originals_id(): void
    {
        self::assertSame(LlmClientFactory::DEFAULT_MODEL, AgentConfig::fromEnvironment([])->model);
        self::assertSame('claude-haiku-4-5', AgentConfig::fromEnvironment([])->model);
    }

    #[Test]
    public function the_model_is_overridable(): void
    {
        self::assertSame('claude-opus-4-5', AgentConfig::fromEnvironment([
            LlmClientFactory::MODEL_VAR => 'claude-opus-4-5',
        ])->model);
    }

    #[Test]
    public function the_budget_overrides_travel_with_the_rest_of_the_configuration(): void
    {
        $config = AgentConfig::fromEnvironment(['BUDGET_MAX_ITERATIONS' => '2']);

        self::assertSame(2, $config->budget->iterations());
    }

    #[Test]
    public function no_api_key_selects_the_deterministic_client(): void
    {
        self::assertInstanceOf(OfflineLlmClient::class, (new LlmClientFactory([]))->make());
    }

    #[Test]
    public function an_empty_api_key_counts_as_no_key(): void
    {
        // A `.env` with `ANTHROPIC_API_KEY=` left blank is the common shape, and
        // it must behave exactly like the variable being absent.
        self::assertInstanceOf(
            OfflineLlmClient::class,
            (new LlmClientFactory([LlmClientFactory::API_KEY_VAR => '']))->make(),
        );
    }

    #[Test]
    public function a_key_selects_the_live_client_behind_its_safety_net(): void
    {
        $client = (new LlmClientFactory([LlmClientFactory::API_KEY_VAR => 'sk-test']))->make();

        self::assertInstanceOf(SafeLlmClient::class, $client);
        self::assertTrue($client->isLive());
    }
}
