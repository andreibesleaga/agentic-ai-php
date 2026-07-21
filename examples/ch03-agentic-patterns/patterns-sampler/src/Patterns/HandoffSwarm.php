<?php

declare(strict_types=1);

namespace AgenticAi\Ch03\PatternsSampler\Patterns;

use AgenticAi\Ch03\PatternsSampler\Json;
use AgenticAi\Ch03\PatternsSampler\Llm;
use AgenticAi\Ch03\PatternsSampler\LlmRequest;
use AgenticAi\Ch03\PatternsSampler\Tracer;

/**
 * 08 - Handoff / Swarm (Sec 3.4.3).
 *
 * Scenario: four scripted user turns crossing domains -- a pricing question
 * (sales) -> "SDK throws E401" (tech) -> "refund my last invoice" (billing)
 * -> a follow-up that tempts the CURRENT agent (billing) into handing back to
 * an agent visited too recently. Each specialist returns {reply, handoff?}
 * JSON; a shared `state` (running summary + customer tier) travels with the
 * handoff; handoffs are ANNOUNCED in the reply text; a ping-pong guard blocks
 * handing to an agent visited in the previous 2 turns. Mock: 3 direct replies
 * + 2 executed handoffs (sales->tech, tech->billing) + 1 BLOCKED attempted
 * handoff (billing->tech, rejected by the guard). A2A (Ch 11) is the
 * cross-org version of this same idea.
 */
final class HandoffSwarm
{
    public const AGENTS = ['sales', 'tech', 'billing'];

    private const TURNS = [
        'What does the Pro plan cost per month?',
        'Our integration throws error E401 from your SDK.',
        'I was charged twice this month for my subscription -- refund the duplicate.',
        'Is this refund policy actually a technical limitation of your API?',
    ];

    public function __construct(private readonly bool $silent = false)
    {
    }

    /** @return list<string> */
    public static function script(): array
    {
        return [
            // turn 1 -- sales handles the pricing question directly
            '{"reply":"The Pro plan is $49/month, billed monthly with no long-term contract.","handoff":null}',
            // turn 2 -- sales recognises a technical issue and hands off
            '{"reply":"That looks like a technical SDK issue -- looping in our tech team.","handoff":"tech"}',
            // turn 2 continued -- tech resolves the actual question
            '{"reply":"E401 means your API key is missing or expired -- regenerate it in the dashboard and retry.","handoff":null}',
            // turn 3 -- tech recognises a billing issue and hands off
            '{"reply":"Refunds are handled by billing -- transferring you now.","handoff":"billing"}',
            // turn 3 continued -- billing resolves the refund
            '{"reply":"Found the duplicate charge from Tuesday and issued a refund; it will post in 3-5 business days.","handoff":null}',
            // turn 4 -- billing attempts to hand back to tech (visited 1 turn ago -> blocked)
            '{"reply":"That is actually more of an SDK question, let me loop tech back in.","handoff":"tech"}',
        ];
    }

    private static function systemPromptFor(string $agent): string
    {
        return match ($agent) {
            'sales' => 'You are the sales agent for a SaaS product. Answer pricing/plan questions. '
                . 'If the message is not a sales question, hand off. '
                . 'Reply ONLY JSON {"reply":string,"handoff":"sales"|"tech"|"billing"|null}.',
            'tech' => 'You are the technical support agent. Answer SDK/API/error questions. '
                . 'If the message is not a technical question, hand off. '
                . 'Reply ONLY JSON {"reply":string,"handoff":"sales"|"tech"|"billing"|null}.',
            'billing' => 'You are the billing agent. Handle charges, invoices and refunds. '
                . 'If the message is not a billing question, hand off. '
                . 'Reply ONLY JSON {"reply":string,"handoff":"sales"|"tech"|"billing"|null}.',
            default => throw new \InvalidArgumentException("unknown agent: {$agent}"),
        };
    }

    /**
     * Ping-pong guard: blocks handing off to an agent visited in the previous
     * 2 completed turns of `$history` (most-recent last, current turn NOT yet
     * appended).
     *
     * @param list<string> $history
     */
    public static function wouldPingPong(array $history, string $target): bool
    {
        return in_array($target, array_slice($history, -2), true);
    }

    /**
     * @return array{ok:true,value:array{reply:string,handoff:?string}}|array{ok:false,error:string}
     */
    public static function parseReply(string $text): array
    {
        $decoded = Json::decode($text);
        if (!$decoded['ok']) {
            return $decoded;
        }
        $value = $decoded['value'];
        if (!is_array($value) || !isset($value['reply']) || !is_string($value['reply'])) {
            return ['ok' => false, 'error' => 'expected {reply:string, handoff:agent|null}'];
        }
        $handoff = array_key_exists('handoff', $value) ? $value['handoff'] : null;
        if ($handoff !== null && (!is_string($handoff) || !in_array($handoff, self::AGENTS, true))) {
            return ['ok' => false, 'error' => 'handoff: expected one of sales|tech|billing or null'];
        }

        return ['ok' => true, 'value' => ['reply' => $value['reply'], 'handoff' => $handoff]];
    }

    /** @return array{title:string,summary:string,lines:list<\AgenticAi\Ch03\PatternsSampler\TraceLine>,calls:int,data:array{history:list<string>,transcript:list<array{turn:int,agent:string,reply:string}>,blockedAttempts:int,finalAgent:string}} */
    public function run(Llm $llm): array
    {
        $tracer = new Tracer($this->silent);
        $state = ['summary' => '(conversation start)', 'tier' => 'gold'];
        $active = 'sales';
        /** @var list<string> $history final agent per completed turn */
        $history = [];
        $blockedAttempts = 0;
        $calls = 0;
        $transcript = [];

        foreach (self::TURNS as $i => $message) {
            $turnNum = $i + 1;
            $tracer->trace('turn', ['n' => $turnNum, 'agent' => $active, 'message' => $message]);

            // First specialist to see the message this turn.
            [$reply, $handoff, $usedCalls] = $this->ask($llm, $tracer, $active, $state, $message);
            $calls += $usedCalls;
            $state['summary'] = $reply;

            if ($handoff !== null) {
                if (self::wouldPingPong($history, $handoff)) {
                    $blockedAttempts++;
                    $tracer->trace('handoff.blocked', "ping-pong guard: {$handoff} visited too recently");
                    // Guard wins: the current agent stays on the case.
                } else {
                    $tracer->trace('handoff', "{$active} -> {$handoff}");
                    $active = $handoff;
                    // The newly active agent immediately re-processes the same message.
                    [$reply, , $usedCalls] = $this->ask($llm, $tracer, $active, $state, $message);
                    $calls += $usedCalls;
                    $state['summary'] = $reply;
                }
            }

            $history[] = $active;
            $transcript[] = ['turn' => $turnNum, 'agent' => $active, 'reply' => $reply];
        }

        return [
            'title' => '08 - Handoff / Swarm (Sec 3.4.3)',
            'summary' => 'chain ' . implode(' -> ', array_values(array_unique($history)))
                . "; blocked {$blockedAttempts} ping-pong attempt(s)",
            'lines' => $tracer->lines,
            'calls' => $calls,
            'data' => [
                'history' => $history,
                'transcript' => $transcript,
                'blockedAttempts' => $blockedAttempts,
                'finalAgent' => $active,
            ],
        ];
    }

    /**
     * One LLM turn for `$agent`: ask, parse, trace. Returns [reply, handoff, callsUsed].
     *
     * @param array{summary:string,tier:string} $state
     * @return array{0:string,1:?string,2:int}
     */
    private function ask(Llm $llm, Tracer $tracer, string $agent, array $state, string $message): array
    {
        $user = "Customer tier: {$state['tier']}\nContext so far: {$state['summary']}\nMessage: {$message}";
        $res = $llm->complete(new LlmRequest(system: self::systemPromptFor($agent), user: $user, jsonMode: true));
        $parsed = self::parseReply($res->text);
        if (!$parsed['ok']) {
            $tracer->trace('parse.error', $parsed['error']);

            return ['(no reply -- parse error)', null, 1];
        }
        $tracer->trace('reply', ['agent' => $agent, 'text' => $parsed['value']['reply']]);

        return [$parsed['value']['reply'], $parsed['value']['handoff'], 1];
    }
}
