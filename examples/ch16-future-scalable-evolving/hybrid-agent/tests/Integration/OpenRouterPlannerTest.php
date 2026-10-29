<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch16\HybridAgent\Integration;

use AgenticAi\Ch16\HybridAgent\OfflinePlanner;
use AgenticAi\Ch16\HybridAgent\OpenRouterPlanner;
use AgenticAi\Ch16\HybridAgent\PlannerFactory;
use AgenticAi\Ch16\HybridAgent\PlannerSettings;
use OpenAI\Resources\Chat;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Testing\ClientFake;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The live arm of the offline-fallback seam, run offline.
 *
 * `openai-php/client` ships a `ClientFake`, so the real `propose()` code runs —
 * prompt building, usage accounting, JSON decoding, and above all arm 3: a key
 * that is set but a call that fails must produce the *same* plan the keyless run
 * produces, because a flaky network is not a reason to abandon a goal.
 *
 * `CreateResponse::fake()` is the SDK's own helper and the only way to build
 * one, so PHPMD's static-access rule is suppressed here.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class OpenRouterPlannerTest extends TestCase
{
    #[Test]
    public function it_returns_the_models_plan_and_its_token_usage(): void
    {
        $planner = $this->planner(new ClientFake([
            $this->reply('{"steps":[{"kind":"exec","command":"ls"}]}', 11, 7),
        ]));

        $proposal = $planner->propose('list files', []);

        self::assertSame(18, $proposal->tokensUsed);
        self::assertSame(['steps' => [['kind' => 'exec', 'command' => 'ls']]], $proposal->candidate);
        self::assertTrue($planner->isLive());
    }

    #[Test]
    public function prose_instead_of_json_becomes_a_parse_error_the_loop_can_reject(): void
    {
        $planner = $this->planner(new ClientFake([$this->reply('Sure! Here is a plan:', 3, 4)]));

        $proposal = $planner->propose('list files', []);

        // Not a fallback: a model that ignores "return only JSON" is a *model*
        // failure, so the loop gets something that fails schema validation and
        // retries — exactly what the TypeScript original does.
        self::assertSame(['_parseError' => 'Sure! Here is a plan:'], $proposal->candidate);
        self::assertSame(7, $proposal->tokensUsed);
    }

    #[Test]
    public function a_provider_failure_degrades_to_the_offline_plan(): void
    {
        $planner = $this->planner(new ClientFake([new \RuntimeException('429 rate limited')]));

        $proposal = $planner->propose('list orders', []);

        self::assertEquals((new OfflinePlanner())->propose('list orders', []), $proposal);
    }

    #[Test]
    public function it_sends_the_typescript_prompt_the_model_id_and_the_token_cap(): void
    {
        $client = new ClientFake([$this->reply('{"steps":[{"kind":"exec","command":"ls"}]}', 1, 1)]);

        $this->planner($client)->propose('list files', [['rejected' => 'schema']]);

        $client->assertSent(Chat::class, function (string $method, array $parameters): bool {
            self::assertSame('create', $method);
            self::assertSame(OpenRouterPlanner::DEFAULT_MODEL, $parameters['model']);
            self::assertSame(1_024, $parameters['max_tokens']);
            self::assertSame(['type' => 'json_object'], $parameters['response_format']);
            self::assertSame(OpenRouterPlanner::SYSTEM_PROMPT, $parameters['messages'][0]['content']);
            self::assertSame(
                "Goal: list files\n"
                . 'Prior trace: [{"rejected":"schema"}]' . "\n"
                . OpenRouterPlanner::TOOL_CATALOG,
                $parameters['messages'][1]['content'],
            );

            return true;
        });
    }

    #[Test]
    public function the_first_turn_carries_no_prior_trace_line(): void
    {
        self::assertSame(
            "Goal: list files\n" . OpenRouterPlanner::TOOL_CATALOG,
            OpenRouterPlanner::userMessage('list files', []),
        );
    }

    #[Test]
    public function the_system_prompt_is_the_typescript_string_verbatim(): void
    {
        self::assertStringStartsWith(
            'You are the planner of a small hybrid agent.',
            OpenRouterPlanner::SYSTEM_PROMPT,
        );
        self::assertStringEndsWith(
            "return a single trivial step that prints \"done\".\n",
            OpenRouterPlanner::SYSTEM_PROMPT,
        );
    }

    #[Test]
    public function the_factory_picks_the_offline_planner_when_no_key_is_present(): void
    {
        self::assertInstanceOf(
            OfflinePlanner::class,
            PlannerFactory::fromSettings(new PlannerSettings(null)),
        );
    }

    #[Test]
    public function the_factory_picks_the_live_planner_when_a_key_is_present(): void
    {
        $planner = PlannerFactory::fromSettings(new PlannerSettings('sk-or-test', 'openai/gpt-5'));

        self::assertInstanceOf(OpenRouterPlanner::class, $planner);
        self::assertTrue($planner->isLive());
    }

    #[Test]
    public function the_offline_planner_exercises_both_dispatch_arms_deterministically(): void
    {
        $first = (new OfflinePlanner())->propose('same goal', []);
        $second = (new OfflinePlanner())->propose('same goal', [['rejected' => 'schema']]);

        self::assertEquals($first, $second, 'the offline planner must not depend on the trace');
        self::assertSame(3, $first->tokensUsed, 'ceil(9 chars / 4)');
        self::assertSame(
            ['tool', 'exec'],
            array_column((array) ($first->candidate['steps'] ?? []), 'kind'),
        );
    }

    private function planner(ClientFake $client): OpenRouterPlanner
    {
        return new OpenRouterPlanner($client, new OfflinePlanner());
    }

    private function reply(string $content, int $promptTokens, int $completionTokens): CreateResponse
    {
        return CreateResponse::fake([
            'choices' => [['message' => ['content' => $content]]],
            'usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
            ],
        ]);
    }
}
