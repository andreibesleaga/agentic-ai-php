<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch07\ValidationReasoningLoop\Support;

use AgenticAi\Ch07\ValidationReasoningLoop\Llm;
use AgenticAi\Ch07\ValidationReasoningLoop\OpenRouterLlm;
use AgenticAi\Ch07\ValidationReasoningLoop\ScriptedProposer;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

require_once __DIR__ . '/FaultSchedule.php';

/**
 * A model that fails on purpose, call by call, following a schedule.
 *
 * The faults are injected below the real client: this wraps the real
 * {@see OpenRouterLlm} around a Guzzle handler that follows the schedule, so the
 * client's own catch-and-return-null code and response parsing run. An `ok`
 * entry answers with a valid plan as JSON (the last scripted plan). When the
 * schedule is used up, every further call is `ok`. Nothing sleeps, reads a
 * clock or opens a socket.
 */
final class FaultLlm implements Llm
{
    private int $calls = 0;

    private readonly OpenRouterLlm $inner;

    /** @param list<string> $schedule */
    public function __construct(private readonly array $schedule)
    {
        $this->inner = new OpenRouterLlm('test-key', http: new Client(['handler' => $this->handle(...)]));
    }

    public function isLive(): bool
    {
        return true;
    }

    public function callCount(): int
    {
        return $this->calls;
    }

    public function completeJson(string $system, string $user): ?string
    {
        return $this->inner->completeJson($system, $user);
    }

    private function handle(RequestInterface $request): PromiseInterface
    {
        $fault = $this->schedule[$this->calls] ?? FaultSchedule::OK;
        $this->calls++;

        return match ($fault) {
            'call_error' => Create::promiseFor(new Response(500, [], 'injected: provider error')),
            'timeout' => Create::rejectionFor(new ConnectException('injected: timed out', $request)),
            'rate_limit' => Create::promiseFor(new Response(429, ['retry-after' => '1'], 'injected: rate limited')),
            default => Create::promiseFor($this->completion($this->content($fault))),
        };
    }

    private function content(string $fault): string
    {
        $plan = json_encode(ScriptedProposer::SCRIPTED_PLANS[2], JSON_THROW_ON_ERROR);

        return match ($fault) {
            FaultSchedule::OK => $plan,
            'truncated' => substr($plan, 0, intdiv(strlen($plan), 2)),
            'invalid_json' => '{not json',
            'wrong_shape' => '{"steps": "none"}',
            'empty' => '',
            'noisy' => "Sure, here is the plan:\n```json\n" . $plan . "\n```\nHope this helps.",
            default => throw new \InvalidArgumentException("unknown fault: {$fault}"),
        };
    }

    private function completion(string $content): Response
    {
        $body = json_encode(['choices' => [['message' => ['content' => $content]]]], JSON_THROW_ON_ERROR);

        return new Response(200, ['content-type' => 'application/json'], $body);
    }
}
