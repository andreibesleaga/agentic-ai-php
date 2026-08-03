<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch01\EnterpriseRiskAuditor\Integration;

use AgenticAi\Ch01\EnterpriseRiskAuditor\OpenAiLlm;
use AgenticAi\Ch01\EnterpriseRiskAuditor\TemplateLlm;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Testing\ClientFake;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The live half of the LLM seam, offline.
 *
 * `openai-php/client` ships a `ClientFake`, so the real `summarize()` code runs
 * — prompt building, response reading, and above all the third arm of the seam:
 * a key that is set but a call that fails must produce byte-identical output to
 * the keyless run.
 *
 * `CreateResponse::fake()` is `openai-php/client`'s own test helper and the
 * only way to build one, so PHPMD's static-access rule is suppressed here.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class OpenAiLlmTest extends TestCase
{
    private const GAP = 'MFA implementation not explicitly mentioned in security docs.';

    private TemplateLlm $template;

    protected function setUp(): void
    {
        $this->template = new TemplateLlm();
    }

    /** @param list<mixed> $responses */
    private function llm(array $responses, string $model = OpenAiLlm::DEFAULT_MODEL): OpenAiLlm
    {
        return new OpenAiLlm($this->template, 'sk-test-not-used', new ClientFake($responses), $model);
    }

    private static function reply(string $content): CreateResponse
    {
        return CreateResponse::fake(['choices' => [['message' => ['content' => $content]]]]);
    }

    #[Test]
    public function it_reports_itself_as_live(): void
    {
        self::assertTrue($this->llm([self::reply('x')])->isLive());
    }

    #[Test]
    public function it_returns_the_models_text(): void
    {
        $llm = $this->llm([self::reply('Risk Score: 72. Moderate exposure.')]);

        self::assertSame('Risk Score: 72. Moderate exposure.', $llm->summarize([self::GAP], 'None.'));
    }

    #[Test]
    public function it_sends_the_typescript_model_system_prompt_and_user_prompt(): void
    {
        $client = new ClientFake([self::reply('ok')]);
        $llm = new OpenAiLlm($this->template, 'sk-test-not-used', $client);

        $llm->summarize([self::GAP], 'Nothing reported.');

        $client->assertSent(\OpenAI\Resources\Chat::class, function (string $method, array $parameters) use ($llm): bool {
            self::assertSame('create', $method);
            self::assertSame(OpenAiLlm::DEFAULT_MODEL, $parameters['model']);
            self::assertSame(OpenAiLlm::SYSTEM_PROMPT, $parameters['messages'][0]['content']);
            self::assertSame(
                $llm->buildPrompt([self::GAP], 'Nothing reported.'),
                $parameters['messages'][1]['content'],
            );

            return true;
        });
    }

    #[Test]
    public function it_honours_a_model_override(): void
    {
        $client = new ClientFake([self::reply('ok')]);

        (new OpenAiLlm($this->template, 'sk-test-not-used', $client, 'gpt-4o-mini'))->summarize([], null);

        $client->assertSent(\OpenAI\Resources\Chat::class, static function (string $method, array $parameters): bool {
            return $method === 'create' && $parameters['model'] === 'gpt-4o-mini';
        });
    }

    #[Test]
    public function a_failing_provider_call_falls_back_to_the_same_template_output(): void
    {
        // Key present, call explodes -> byte-identical to the offline run.
        $llm = $this->llm([new \RuntimeException('provider is down')]);

        self::assertSame($this->template->summarize([self::GAP], null), $llm->summarize([self::GAP], null));
    }

    #[Test]
    public function an_empty_completion_also_falls_back(): void
    {
        $llm = $this->llm([self::reply('   ')]);

        self::assertSame($this->template->summarize([self::GAP], null), $llm->summarize([self::GAP], null));
    }

    #[Test]
    public function it_never_leaks_the_provider_error_into_the_transcript(): void
    {
        $llm = $this->llm([new \RuntimeException('401 Incorrect API key provided: sk-secret')]);

        self::assertStringNotContainsString('sk-secret', $llm->summarize([], null));
    }

    #[Test]
    public function its_prompt_matches_the_typescript_wording(): void
    {
        $prompt = $this->llm([self::reply('x')])->buildPrompt([self::GAP], 'Nothing reported.');

        self::assertStringStartsWith('Compliance gaps: MFA implementation', $prompt);
        self::assertStringContainsString('Recent breach news: Nothing reported.', $prompt);
        self::assertStringContainsString('Provide the risk score as a plain integer (e.g. "Risk Score: 72")', $prompt);
        self::assertStringContainsString('Senior CISO Auditor', OpenAiLlm::SYSTEM_PROMPT);
    }

    #[Test]
    public function its_prompt_uses_the_typescript_none_found_default(): void
    {
        self::assertStringContainsString('Recent breach news: None found.', $this->llm([self::reply('x')])->buildPrompt([], null));
    }

    #[Test]
    public function its_prompt_joins_gaps_with_semicolons(): void
    {
        $prompt = $this->llm([self::reply('x')])->buildPrompt(['one', 'two'], null);

        self::assertStringContainsString('Compliance gaps: one; two.', $prompt);
    }
}
