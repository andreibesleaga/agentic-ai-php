<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch14\ObservableAgent\Unit;

use AgenticAi\Ch14\ObservableAgent\Loop\ChatReply;
use AgenticAi\Ch14\ObservableAgent\Loop\Result;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\AgentBuilder;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\Harness;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedAgentClient;
use AgenticAi\Tests\Ch14\ObservableAgent\Support\ScriptedVerifierClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Case-for-case port of the TypeScript `tests/agent.test.ts` — the loop's
 * three shapes: happy path, verifier reject, and multi-iteration.
 */
final class AgentTest extends TestCase
{
    private ?ScriptedAgentClient $client = null;

    private ?ScriptedVerifierClient $verifier = null;

    #[Test]
    public function it_returns_the_extracted_final_payload_when_the_verifier_passes(): void
    {
        $result = $this->execute([new ChatReply('Thinking... FINAL: forty-two', 5, 5)], 'PASS');

        self::assertTrue($result->ok);
        self::assertSame('forty-two', $result->output);
        self::assertSame(1, $result->iterations());
        self::assertSame(10, $result->totalTokens());
        self::assertNull($result->reason);
    }

    #[Test]
    public function the_success_result_serialises_to_the_typescript_json_shape(): void
    {
        // Key order and the omission of the absent optional both matter: this
        // JSON is what the book prints.
        $result = $this->execute([new ChatReply('FINAL: forty-two', 5, 5)], 'PASS');

        self::assertSame(
            ['ok' => true, 'output' => 'forty-two', 'iterations' => 1, 'totalTokens' => 10],
            $result->toArray(),
        );
    }

    #[Test]
    public function it_prefixes_the_verifier_reason_when_the_verifier_rejects(): void
    {
        $result = $this->execute([new ChatReply('FINAL: garbage', 1, 1)], 'REJECT: wrong');

        self::assertFalse($result->ok);
        self::assertSame('verifier-rejected: wrong', $result->reason);
        self::assertSame(1, $result->iterations());
        self::assertNull($result->output);
    }

    #[Test]
    public function the_rejection_result_serialises_without_an_output_field(): void
    {
        $result = $this->execute([new ChatReply('FINAL: garbage', 1, 1)], 'REJECT: wrong');

        self::assertSame(
            ['ok' => false, 'reason' => 'verifier-rejected: wrong', 'iterations' => 1, 'totalTokens' => 2],
            $result->toArray(),
        );
    }

    #[Test]
    public function it_keeps_looping_while_the_model_has_not_emitted_final(): void
    {
        $result = $this->execute([
            new ChatReply('still thinking 1', 1, 1),
            new ChatReply('still thinking 2', 1, 1),
            new ChatReply('FINAL: done', 1, 1),
        ], 'PASS');

        self::assertTrue($result->ok);
        self::assertSame('done', $result->output);
        self::assertSame(3, $result->iterations());
        self::assertSame(6, $result->totalTokens());
        self::assertNotNull($this->client);
        self::assertSame(3, $this->client->calls());
    }

    #[Test]
    public function it_trims_the_candidate_and_keeps_only_what_follows_the_stop_token(): void
    {
        $result = $this->execute([new ChatReply("Let me think.\nFINAL:   forty-two   ")], 'PASS');

        self::assertSame('forty-two', $result->output);
    }

    #[Test]
    public function an_empty_answer_after_the_stop_token_is_still_a_result_not_a_crash(): void
    {
        $result = $this->execute([new ChatReply('FINAL:')], 'PASS');

        self::assertTrue($result->ok);
        self::assertSame('', $result->output);
    }

    #[Test]
    public function the_verifier_grades_the_candidate_not_the_whole_reply(): void
    {
        $this->execute([new ChatReply('scratchpad noise FINAL: the answer')], 'PASS');

        self::assertNotNull($this->verifier);
        self::assertNotNull($this->verifier->lastPrompt);
        self::assertStringContainsString('Candidate: the answer', $this->verifier->lastPrompt);
        self::assertStringNotContainsString('scratchpad noise', $this->verifier->lastPrompt);
    }

    #[Test]
    public function the_goal_reaches_the_verifier_unchanged(): void
    {
        $this->execute([new ChatReply('FINAL: 42')], 'PASS');

        self::assertNotNull($this->verifier);
        self::assertNotNull($this->verifier->lastPrompt);
        self::assertStringContainsString('Goal: the goal', $this->verifier->lastPrompt);
    }

    /** @param list<ChatReply> $replies */
    private function execute(array $replies, string $verdict): Result
    {
        $this->client = new ScriptedAgentClient($replies);
        $this->verifier = new ScriptedVerifierClient($verdict);

        return (new AgentBuilder(new Harness()))->build($this->client, $this->verifier)->run('the goal');
    }
}
