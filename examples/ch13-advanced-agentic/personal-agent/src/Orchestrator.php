<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClient;

/**
 * The §13.10 orchestrator — the load-bearing component, and the §13.10.4 state
 * machine as one method:
 *
 *     pairing.check
 *        ├─ not approved → pairing_required   (no model call, no file read)
 *        └─ approved     → llm.call
 *                            ├─ end_turn → result (ok)
 *                            └─ tool_use → tool.read_text_file → llm.call (loop)
 *                                └─ budget exceeded at any tick → budget_exceeded
 *
 * Every transition is wrapped in a telemetry span, which is what makes
 * Chapter 14's swap to a real OpenTelemetry SDK a one-file change: the call
 * sites below do not move.
 *
 * The orchestrator reads no environment variable, opens no file and owns no
 * clock. Everything arrives through the constructor, and the {@see Telemetry}
 * for one run arrives with the message — a trace belongs to a run, not to the
 * long-lived object that executes it.
 */
final readonly class Orchestrator
{
    private const string LLM_FAILURE_DETAIL = 'The model call failed.';

    public function __construct(
        private LlmClient $llm,
        private PairingGate $pairing,
        private ToolDispatcher $tools,
        private RunConfig $config,
    ) {
    }

    /** Run one inbound message to a final answer or a typed failure. */
    public function run(ChannelMessage $message, Telemetry $telemetry): AgentResult
    {
        $refused = $this->pairing->check($message, $telemetry);

        return $refused ?? $this->loop($message, $telemetry);
    }

    /**
     * The tool-use loop, bounded by the run's budget.
     *
     * §13.10.1 (e) lives in the first two statements of the `while`:
     * {@see Budget::spendIteration()} counts this trip round *before* checking
     * the caps, which is what makes `maxIterations` a hard stop rather than an
     * off-by-one apology.
     */
    private function loop(ChannelMessage $message, Telemetry $telemetry): AgentResult
    {
        $budget = $this->config->newBudget();
        $conversation = Conversation::startedBy($message);

        while (true) {
            $exceeded = $budget->spendIteration();
            if ($exceeded !== null) {
                return AgentResult::refused(FailureReason::BudgetExceeded, $telemetry->trace(), $exceeded->detail());
            }

            $response = $this->callModel($conversation, $budget->snapshot()->iterationsUsed, $telemetry);
            if ($response instanceof AgentResult) {
                return $response;
            }

            $budget->charge($response->usage);
            $conversation->recordAssistant($response->content);

            $toolUses = $response->toolUses();
            if ($toolUses === []) {
                return self::finalAnswer($response, $telemetry);
            }

            $conversation->recordToolResults($this->tools->dispatch($toolUses, $telemetry));
        }
    }

    /**
     * §13.10.1 (c): the model call, spanned and budgeted.
     *
     * A provider failure that reaches here has already survived
     * {@see Llm\SafeLlmClient}'s fallback, so it is either a genuinely broken
     * injected client or a deliberate test. Either way it becomes a typed
     * `llm_error` result rather than an exception the channel has to handle.
     */
    private function callModel(
        Conversation $conversation,
        int $iteration,
        Telemetry $telemetry,
    ): LlmCallResult|AgentResult {
        $attrs = ['model' => $this->config->profile->model, 'iteration' => $iteration];

        try {
            return $telemetry->span(
                'llm.call',
                $attrs,
                fn (): LlmCallResult => $this->llm->call($this->config->profile, $conversation->messages()),
            );
        } catch (\Throwable) {
            // Broad, and reported rather than swallowed: the span above already
            // carries the error class, and the reason set is what the channel
            // renders. The exception text stays out of the result: it can carry provider text.
            return AgentResult::refused(FailureReason::LlmError, $telemetry->trace(), self::LLM_FAILURE_DETAIL);
        }
    }

    /** No tool calls in the model's turn means it answered. Close the trace. */
    private static function finalAnswer(LlmCallResult $response, Telemetry $telemetry): AgentResult
    {
        $text = $response->text();
        $telemetry->span('result', ['ok' => true, 'length' => \strlen($text)], static fn (): null => null);

        return AgentResult::answered($text, $telemetry->trace());
    }
}
