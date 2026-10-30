<?php

declare(strict_types=1);

namespace AgenticAi\Ch08\MultiAgentEtl\Llm;

use AgenticAi\Ch08\MultiAgentEtl\Board\TaskId;

use function array_filter;
use function array_values;
use function implode;

use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Chat\Messages\ToolResultMessage;
use NeuronAI\Testing\FakeAIProvider;
use NeuronAI\Testing\RequestRecord;
use NeuronAI\Tools\ToolInterface;

/**
 * The offline arm of the offline-fallback provider seam: a deterministic model for one task.
 *
 * It extends NeuronAI's own {@see FakeAIProvider}, so the framework's test
 * doubles come along for free — every call is recorded and the suite can use
 * `assertCallCount()`, `assertSent()`, `assertSystemPrompt()` and
 * `assertToolsConfigured()` against it. What it adds is the one thing a queue of
 * canned messages cannot do: an answer that *depends on the prompt*, so the
 * reconciliation arithmetic is real rather than hard-coded.
 *
 * It also drives NeuronAI's real tool loop rather than short-circuiting it: on
 * the first call of a task whose agent has tools, it answers with a
 * `ToolCallMessage`, exactly as a model would. The framework's `ToolNode` then
 * executes `ReadInvoiceTool` / `ReadPricingTool` and calls back with a
 * `ToolResultMessage` carrying the fixture text — which is what the script
 * parses. Offline runs therefore exercise the same code path as live runs.
 *
 * One provider instance serves one task; {@see ProviderFactory} keys them by id.
 */
final class FixtureProvider extends FakeAIProvider
{
    private const string CALL_ID = 'call_fixture';

    public function __construct(
        private readonly TaskId $task,
        private readonly FixtureScript $script = new FixtureScript(),
    ) {
        parent::__construct();
    }

    #[\Override]
    public function chat(Message ...$messages): Message
    {
        $callable = $this->callableTools();

        $this->recorded[] = new RequestRecord(
            method: 'chat',
            messages: $messages,
            systemPrompt: $this->systemPrompt,
            tools: $callable,
        );

        $toolResults = $this->toolResults($messages);
        if ($toolResults === [] && $callable !== []) {
            return $this->requestTools($callable);
        }

        return new AssistantMessage(
            $this->script->respond($this->task, $this->transcript($messages, $toolResults))
        );
    }

    /**
     * The tools this fake can actually invoke — provider-side tools (web search
     * and friends) have no local callback and are not part of this example.
     *
     * @return list<ToolInterface>
     */
    private function callableTools(): array
    {
        return array_values(
            array_filter($this->tools, static fn (mixed $tool): bool => $tool instanceof ToolInterface)
        );
    }

    /**
     * Ask for every configured tool at once. The tools this example ships take no
     * parameters, so there is nothing to fill in.
     *
     * @param list<ToolInterface> $tools
     */
    private function requestTools(array $tools): ToolCallMessage
    {
        $calls = [];
        foreach ($tools as $tool) {
            $calls[] = (clone $tool)->setInputs([])->setCallId(self::CALL_ID);
        }

        return new ToolCallMessage(null, $calls);
    }

    /**
     * @param array<array-key, Message> $messages
     * @return list<string>
     */
    private function toolResults(array $messages): array
    {
        $results = [];
        foreach ($messages as $message) {
            if (!$message instanceof ToolResultMessage) {
                continue;
            }
            foreach ($message->getTools() as $tool) {
                $results[] = $tool->getResult();
            }
        }

        return $results;
    }

    /**
     * Everything the model can see, flattened: the system prompt, the user turns
     * (which carry the `{taskResult:taskN}` interpolations) and the tool output.
     *
     * @param array<array-key, Message> $messages
     * @param list<string> $toolResults
     */
    private function transcript(array $messages, array $toolResults): string
    {
        $parts = [(string) $this->systemPrompt];
        foreach ($messages as $message) {
            $content = $message->getContent();
            if ($content !== null && $content !== '') {
                $parts[] = $content;
            }
        }

        return implode("\n\n", [...$parts, ...$toolResults]);
    }
}
