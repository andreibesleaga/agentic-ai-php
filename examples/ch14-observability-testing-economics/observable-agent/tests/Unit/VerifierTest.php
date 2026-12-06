<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Config;
use AgenticAi\Ch14\ObservableAgent\FixedClock;
use AgenticAi\Ch14\ObservableAgent\Tracing\ConsoleSpanExporter;
use AgenticAi\Ch14\ObservableAgent\Tracing\Tracer;
use AgenticAi\Ch14\ObservableAgent\Verification\Verifier;
use AgenticAi\Ch14\ObservableAgent\Verification\VerifierVerdict;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `tests/verifier.test.ts` — §14.6.
 *
 * The theme is totality: PASS, `REJECT: <reason>`, an unexpected reply and an
 * empty body must all produce a verdict. A verifier that can raise is a
 * verifier that can take the run down, which would add a failure mode the
 * guardrails do not know about.
 */
final class VerifierTest extends TestCase
{
    #[Test]
    public function it_passes_when_the_model_replies_pass(): void
    {
        $verdict = $this->verify('PASS');

        self::assertTrue($verdict->passed);
        self::assertSame('verifier-pass', $verdict->reason);
    }

    #[Test]
    public function it_rejects_with_the_models_reason_when_the_reply_starts_with_reject(): void
    {
        $verdict = $this->verify('REJECT: hallucinated facts');

        self::assertFalse($verdict->passed);
        self::assertSame('hallucinated facts', $verdict->reason);
    }

    #[Test]
    #[DataProvider('rejectPrefixes')]
    public function it_strips_the_reject_prefix_case_insensitively(string $reply, string $expected): void
    {
        self::assertSame($expected, $this->verify($reply)->reason);
    }

    /** @return array<string, array{string, string}> */
    public static function rejectPrefixes(): array
    {
        return [
            'canonical' => ['REJECT: wrong', 'wrong'],
            'lowercase' => ['reject: wrong', 'wrong'],
            'mixed case' => ['Reject:   wrong', 'wrong'],
            'no space' => ['REJECT:wrong', 'wrong'],
        ];
    }

    #[Test]
    public function it_treats_any_other_reply_as_a_reject_with_the_raw_text_as_the_reason(): void
    {
        // Defensive: a misbehaving verifier still produces a deterministic
        // verdict rather than an exception the loop has no vocabulary for.
        $verdict = $this->verify('maybe?');

        self::assertFalse($verdict->passed);
        self::assertSame('maybe?', $verdict->reason);
    }

    #[Test]
    public function it_treats_an_empty_reply_as_a_reject_with_reason_empty(): void
    {
        $verdict = $this->verify('');

        self::assertFalse($verdict->passed);
        self::assertSame('empty', $verdict->reason);
    }

    #[Test]
    public function a_bare_reject_with_no_reason_is_also_empty(): void
    {
        self::assertSame('empty', $this->verify('REJECT: ')->reason);
    }

    #[Test]
    public function it_sends_the_prompt_from_the_typescript_original(): void
    {
        $client = new ScriptedVerifierClient('PASS');
        $this->verifier($client)->verify('the goal', 'the candidate');

        self::assertSame(
            "Goal: the goal\nCandidate: the candidate\nReply ONLY 'PASS' or 'REJECT: <reason>'.",
            $client->lastPrompt,
        );
    }

    #[Test]
    public function it_grades_with_a_different_model_family_from_the_loop(): void
    {
        // §14.6.2: the check must not share a failure mode with the thing it
        // checks. Same key, different family — and, in this port, a different
        // client interface and a different HTTP stack as well.
        $client = new ScriptedVerifierClient('PASS');
        $this->verifier($client)->verify('goal', 'candidate');

        self::assertSame(Config::DEFAULT_VERIFIER_MODEL, $client->lastModel);
        self::assertNotSame(Config::DEFAULT_PRIMARY_MODEL, $client->lastModel);
        self::assertSame('~openai/gpt-mini-latest', $client->lastModel);
    }

    #[Test]
    public function it_emits_a_verifier_span_with_genai_attributes(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));
        (new Verifier(new ScriptedVerifierClient('REJECT: nope'), $tracer))->verify('g', 'c');

        $span = $tracer->span('verifier.check');
        self::assertNotNull($span);
        $attributes = $span->getAttributes();
        self::assertSame('openrouter', $attributes->get('gen_ai.system'));
        self::assertSame('chat', $attributes->get('gen_ai.operation.name'));
        self::assertSame(Config::DEFAULT_VERIFIER_MODEL, $attributes->get('gen_ai.request.model'));
        self::assertSame('reject', $attributes->get('verifier.verdict'));
        self::assertSame('nope', $attributes->get('verifier.reason'));
    }

    #[Test]
    public function the_span_is_closed_even_when_the_client_throws(): void
    {
        $tracer = new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true));
        $client = new ScriptedVerifierClient(failure: new \RuntimeException('gateway down'));

        try {
            (new Verifier($client, $tracer))->verify('g', 'c');
        } catch (\RuntimeException) {
            // The transport decides what to do about this, not the verifier —
            // but the span must not leak either way.
        }

        self::assertCount(1, $tracer->spans());
    }

    private function verify(string $reply): VerifierVerdict
    {
        return $this->verifier(new ScriptedVerifierClient($reply))->verify('goal', 'candidate');
    }

    private function verifier(ScriptedVerifierClient $client): Verifier
    {
        return new Verifier($client, new Tracer(new FixedClock(), new ConsoleSpanExporter(silent: true)));
    }
}
