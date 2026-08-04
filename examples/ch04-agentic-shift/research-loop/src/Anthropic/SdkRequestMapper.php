<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;
use Anthropic\Messages\MessageParam;
use Anthropic\Messages\MessageParam\Role;
use Anthropic\Messages\TextBlockParam;
use Anthropic\Messages\Tool;
use Anthropic\Messages\Tool\InputSchema;
use Anthropic\Messages\ToolResultBlockParam;
use Anthropic\Messages\ToolUseBlockParam;

/**
 * Outbound translation: this example's plain arrays → the SDK's typed request
 * objects.
 *
 * Why the example does not simply hold SDK types everywhere: a checkpoint is
 * plain JSON in the provider's own schema, which is what lets a session written
 * by this port be resumed by the TypeScript or the Python one. Keeping the
 * conversation as arrays preserves that; converting here, at the last possible
 * moment, is what keeps every other class free of SDK types.
 *
 * It is a separate class from {@see AnthropicClient} for two reasons. The
 * honest one is SRP — sending a request and mapping a data structure are
 * different jobs with different reasons to change. The measurable one is that
 * naming this many SDK types in one class puts it over the repository's
 * coupling budget, and that budget is doing exactly what it is meant to do
 * here: it noticed the mapper before a human did.
 *
 * This is also where Chapter 4's boundary-validation lesson bites: a value read
 * off disk is `mixed` until proven otherwise, and it is not allowed to reach the
 * wire untyped.
 */
final readonly class SdkRequestMapper
{
    /**
     * @param array{role: string, content: string|list<array<string, mixed>>} $message
     */
    public function toMessageParam(array $message): MessageParam
    {
        $content = is_string($message['content'])
            ? $message['content']
            : array_map($this->toContentBlock(...), $message['content']);

        return MessageParam::with(content: $content, role: Role::from($message['role']));
    }

    /**
     * `WebSearchTool::definition()` returns the wire shape verbatim — the same
     * literal the book prints — so the mapping is read out of it rather than
     * duplicated. A malformed definition is a programming error in this
     * example, not a wire condition, so it fails loudly rather than degrading.
     *
     * @param array<string, mixed> $tool
     */
    public function toTool(array $tool): Tool
    {
        $schema = $tool['input_schema'] ?? null;
        if (!is_array($schema) || !is_string($tool['name'] ?? null)) {
            throw new MalformedResponseException('Tool definition is missing `name` or `input_schema`.');
        }

        $required = $schema['required'] ?? null;
        /** @var array<string, mixed>|null $properties JSON object keys are strings by construction. */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : null;

        return Tool::with(
            inputSchema: InputSchema::with(
                properties: $properties,
                required: is_array($required) ? array_values(array_filter($required, is_string(...))) : null,
            ),
            name: $tool['name'],
            description: is_string($tool['description'] ?? null) ? $tool['description'] : null,
        );
    }

    /**
     * Narrow one plain content block into its typed SDK counterpart.
     *
     * Only the three block types this loop produces are handled — text from the
     * model, `tool_use` when it wants the tool, `tool_result` when we answer it.
     * An unrecognised block means a corrupt checkpoint or a changed provider
     * schema, and both deserve a loud failure rather than a silently dropped
     * turn.
     *
     * @param array<string, mixed> $block
     */
    private function toContentBlock(array $block): TextBlockParam|ToolUseBlockParam|ToolResultBlockParam
    {
        return match ($block['type'] ?? null) {
            'text' => TextBlockParam::with(text: $this->str($block, 'text')),
            'tool_use' => ToolUseBlockParam::with(
                id: $this->str($block, 'id'),
                input: is_array($block['input'] ?? null) ? $block['input'] : [],
                name: $this->str($block, 'name'),
            ),
            'tool_result' => ToolResultBlockParam::with(
                toolUseID: $this->str($block, 'tool_use_id'),
                content: is_string($block['content'] ?? null) ? $block['content'] : null,
            ),
            default => throw new MalformedResponseException(
                'Unsupported content block type in the conversation history.',
            ),
        };
    }

    /**
     * Read one required string field out of a decoded block.
     *
     * @param array<string, mixed> $block
     */
    private function str(array $block, string $key): string
    {
        $value = $block[$key] ?? null;
        if (!is_string($value)) {
            throw new MalformedResponseException(sprintf('Content block is missing a string `%s`.', $key));
        }

        return $value;
    }
}
