<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Anthropic\MessagesClient;
use AgenticAi\Ch04\ResearchLoop\Anthropic\ToolUse;

/**
 * The ReAct loop — the agentic shift at its smallest (port of `src/loop.ts`).
 *
 * A classical pipeline decides its steps at design time. This loop decides them
 * at run time: the model chooses whether to call a tool, reads the observation,
 * and chooses again — bounded only by `maxIter` and a checkpoint written after
 * every super-step.
 *
 *     Thought  -> the model emits a tool_use block
 *     Act      -> the ACI boundary validates it, then web_search runs
 *     Observe  -> the result goes back as a tool_result
 *     ...      -> repeat, until the model answers with text instead
 *
 * Everything that touches the outside world — the model client, the checkpoint
 * store, the tool, the trace — is injected, so the loop opens no file, reads no
 * environment variable and knows no clock.
 */
final readonly class Loop
{
    public const CEILING_PROMPT = 'You have reached the iteration limit. Please give the best answer you can '
        . 'with the information gathered so far.';

    /** The TypeScript clips these two log lines at 120 and 100 characters. */
    public const ANSWER_LOG_LIMIT = 120;

    public const OBSERVATION_LOG_LIMIT = 100;

    public function __construct(
        private MessagesClient $client,
        private CheckpointStore $store,
        private WebSearchTool $tool,
        private Trace $trace,
    ) {
    }

    /** Runs the autonomous ReAct research loop and returns the final answer. */
    public function run(string $threadId, string $userGoal, LoopConfig $config): string
    {
        $state = $this->store->load($threadId);

        $cached = $this->openSession($state, $userGoal);
        if ($cached !== null) {
            return $cached;
        }

        return $this->react($state, $config) ?? $this->bestEffort($state, $config);
    }

    /** Seed a fresh thread, or resume one. Returns a cached answer if done. */
    private function openSession(Checkpoint $state, string $userGoal): ?string
    {
        if ($state->isFresh()) {
            $state->appendUserGoal($userGoal);
            $this->trace->log('USER', $userGoal);

            return null;
        }

        $this->trace->log('RESUME', "thread={$state->threadId} iter={$state->iter()}");

        $answer = $state->cachedAnswer();
        if ($answer !== null) {
            $this->trace->log('CACHED', 'returning completed answer from checkpoint');
        }

        return $answer;
    }

    /** The loop proper. Returns the answer, or null once the ceiling is hit. */
    private function react(Checkpoint $state, LoopConfig $config): ?string
    {
        while ($state->iter() < $config->maxIter) {
            $response = $this->client->create($config->request($state->messages(), [$this->tool->definition()]));
            $state->appendAssistant($response->content);

            $toolUses = $response->content->toolUses();
            if ($toolUses === []) {
                $answer = $response->content->text();
                $this->trace->log('ANSWER', $this->clip($answer, self::ANSWER_LOG_LIMIT));
                $this->store->save($state);

                return $answer;
            }

            // Parallel tool calls in one turn each get their own tool_result,
            // and all of them travel back in a single user message.
            $state->appendToolResults(array_map(fn (ToolUse $use): array => $this->act($use), $toolUses));
            $state->advance();
            $this->store->save($state);
        }

        return null;
    }

    /**
     * Act + Observe for one tool_use block, through the ACI boundary.
     *
     * @return array<string, mixed>
     */
    private function act(ToolUse $toolUse): array
    {
        $this->trace->log('THOUGHT', sprintf(
            'tool: %s  args: %s',
            $toolUse->name,
            json_encode($toolUse->input, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ));

        $observation = $this->tool->search($this->tool->validate($toolUse->input));
        $this->trace->log('OBSERVE', $this->clip($observation, self::OBSERVATION_LOG_LIMIT));

        return ['type' => 'tool_result', 'tool_use_id' => $toolUse->id, 'content' => $observation];
    }

    /** One final, tool-less turn once the iteration ceiling is reached. */
    private function bestEffort(Checkpoint $state, LoopConfig $config): string
    {
        $this->trace->log('CEILING', "max iterations ({$config->maxIter}) reached; requesting best-effort answer");

        $response = $this->client->create($config->request($state->messagesWith(self::CEILING_PROMPT)));
        $state->appendAssistant($response->content);
        $this->store->save($state);

        $answer = $response->content->text();
        $this->trace->log('ANSWER', $this->clip($answer, self::ANSWER_LOG_LIMIT));

        return $answer;
    }

    private function clip(string $text, int $limit): string
    {
        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit) . '...' : $text;
    }
}
