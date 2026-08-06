<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\ChatCompletionRequest;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatMessage;
use AgenticAi\Ch15\ComplianceProxy\Domain\ChatTool;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `combinedContent()` is the string every content guard scans, so what it skips
 * is a security property: an assistant turn carrying only tool calls has no
 * text, and scanning the literal "null" would be both useless and misleading.
 */
final class ChatCompletionRequestTest extends TestCase
{
    #[Test]
    public function it_joins_every_message_with_a_single_space(): void
    {
        $request = new ChatCompletionRequest('gpt-4o', [
            new ChatMessage('system', 'You are a helpful assistant'),
            new ChatMessage('user', 'Hello'),
            new ChatMessage('user', 'Goodbye'),
        ]);

        self::assertSame('You are a helpful assistant Hello Goodbye', $request->combinedContent());
    }

    #[Test]
    public function it_skips_messages_with_no_content(): void
    {
        $request = new ChatCompletionRequest('gpt-4o', [
            new ChatMessage('assistant', null),
            new ChatMessage('user', 'Hello'),
        ]);

        self::assertSame('Hello', $request->combinedContent());
    }

    #[Test]
    public function it_skips_messages_whose_content_is_the_empty_string(): void
    {
        $request = new ChatCompletionRequest('gpt-4o', [
            new ChatMessage('user', ''),
            new ChatMessage('user', 'Hello'),
        ]);

        self::assertSame('Hello', $request->combinedContent());
    }

    #[Test]
    public function a_request_with_no_messages_has_nothing_to_scan(): void
    {
        self::assertSame('', (new ChatCompletionRequest('gpt-4o', []))->combinedContent());
    }

    #[Test]
    public function optional_fields_default_to_unset_rather_than_to_a_value(): void
    {
        // `max_tokens` absent means "the provider's default", not "zero", and no
        // tools means the tool allowlist is never consulted.
        $request = new ChatCompletionRequest('gpt-4o', [new ChatMessage('user', 'Hi')]);

        self::assertNull($request->maxTokens);
        self::assertSame([], $request->tools);
    }

    #[Test]
    public function a_tool_is_modelled_by_its_type_and_function_name_only(): void
    {
        $tool = new ChatTool('function', 'web_search');

        self::assertSame('function', $tool->type);
        self::assertSame('web_search', $tool->functionName);
    }
}
