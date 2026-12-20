<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatMessage;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatTool;
use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Json;

/**
 * Decodes the chat-completion body into the typed shape the guards inspect.
 *
 * Only the policed fields are read; everything else the caller sent travels
 * upstream inside the original request text, untouched. A body that does not
 * even have `model` and `messages` is a `400` — the TypeScript original instead
 * casts and lets the policy engine report a violation, which produces a
 * confusing `403` for what is really a malformed request.
 *
 * Both decode steps live here rather than in the controller so that "bytes on
 * the wire become a typed request" is one boundary with one failure mode.
 */
final class ChatRequestMapper
{
    /** @throws MalformedDataException when the text is not a chat-completion request */
    public static function fromJson(string $raw): ChatCompletionRequest
    {
        return self::fromArray(Json::decodeObject($raw));
    }

    /**
     * The same request text with `max_tokens` set, other fields untouched.
     *
     * @throws MalformedDataException when the text is not a JSON object
     */
    public static function withMaxTokens(string $raw, int $maxTokens): string
    {
        return Json::withInt($raw, 'max_tokens', $maxTokens);
    }

    /** @throws MalformedDataException */
    public static function fromArray(ArrayReader $reader): ChatCompletionRequest
    {
        return new ChatCompletionRequest(
            $reader->string('model'),
            self::messages($reader),
            $reader->nullableInt('max_tokens'),
            self::tools($reader),
        );
    }

    /** @return list<ChatMessage> */
    private static function messages(ArrayReader $reader): array
    {
        $messages = [];
        foreach ($reader->sectionList('messages') as $message) {
            $messages[] = new ChatMessage($message->string('role'), $message->nullableString('content'));
        }

        return $messages;
    }

    /** @return list<ChatTool> */
    private static function tools(ArrayReader $reader): array
    {
        if (!$reader->has('tools')) {
            return [];
        }

        $tools = [];
        foreach ($reader->sectionList('tools') as $tool) {
            $tools[] = new ChatTool($tool->string('type'), $tool->section('function')->string('name'));
        }

        return $tools;
    }
}
