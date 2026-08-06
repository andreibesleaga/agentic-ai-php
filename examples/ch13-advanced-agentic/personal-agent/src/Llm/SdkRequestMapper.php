<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use Anthropic\Messages\MessageParam;
use Anthropic\Messages\MessageParam\Role as SdkRole;
use Anthropic\Messages\Tool;
use Anthropic\Messages\Tool\InputSchema;

/**
 * Outbound translation at the last possible moment: messages and tools become
 * the SDK's typed request objects, and nothing upstream of here has ever heard
 * of Anthropic.
 *
 * The SDK handles the rest of the impedance mismatch by itself — camelCase
 * named arguments become the API's snake_case wire names, `inputSchema` becomes
 * `input_schema` — which is precisely the work a hand-written client would have
 * had to get right and keep right.
 */
final readonly class SdkRequestMapper
{
    public function __construct(private SdkContentMapper $content = new SdkContentMapper())
    {
    }

    public function toMessageParam(LlmMessage $message): MessageParam
    {
        return MessageParam::with(
            content: array_map($this->content->toParam(...), $message->content),
            role: SdkRole::from($message->role->value),
        );
    }

    /**
     * The tool definition is carried through verbatim from {@see LlmTool},
     * whose `inputSchema` is the literal JSON Schema the book prints. Reading
     * the mapping out of it rather than restating it here is what stops the
     * page and the wire drifting apart.
     */
    public function toTool(LlmTool $tool): Tool
    {
        $required = $tool->inputSchema['required'] ?? null;

        return Tool::with(
            inputSchema: InputSchema::with(
                properties: self::objectOrNull($tool->inputSchema['properties'] ?? null),
                required: is_array($required) ? array_values(array_filter($required, is_string(...))) : null,
            ),
            name: $tool->name,
            description: $tool->description,
        );
    }

    /**
     * A decoded JSON object has string keys by construction, but nothing in the
     * type system says so, so it is proven here rather than asserted.
     *
     * @return array<string, mixed>|null
     */
    private static function objectOrNull(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $object = [];
        foreach ($value as $key => $item) {
            $object[(string) $key] = $item;
        }

        return $object;
    }
}
