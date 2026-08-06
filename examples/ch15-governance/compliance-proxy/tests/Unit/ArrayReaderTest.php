<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch15\ComplianceProxy\Unit;

use AgenticAi\Ch15\ComplianceProxy\Domain\Exception\MalformedDataException;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\ArrayReader;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Http\ChatRequestMapper;
use AgenticAi\Ch15\ComplianceProxy\Infrastructure\Json;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The narrowing seam every decode boundary goes through.
 *
 * A compliance proxy is definitionally a program that trusts nothing it is
 * given, and every failure names the exact path that was wrong — "invalid
 * policy file" is a useless thing to tell an operator at 3am.
 *
 * @SuppressWarnings("PHPMD.TooManyPublicMethods") one boundary rule per test:
 * splitting the reader's failure modes across two classes would hide that they
 * are one seam.
 */
final class ArrayReaderTest extends TestCase
{
    #[Test]
    public function it_reads_the_scalar_types_the_mappers_ask_for(): void
    {
        $reader = ArrayReader::from(['name' => 'x', 'count' => 3, 'on' => true]);

        self::assertSame('x', $reader->string('name'));
        self::assertSame(3, $reader->int('count'));
        self::assertTrue($reader->bool('on', false));
        self::assertTrue($reader->has('name'));
        self::assertFalse($reader->has('absent'));
    }

    #[Test]
    public function an_absent_key_falls_back_to_the_default_when_one_is_offered(): void
    {
        $reader = ArrayReader::from([]);

        self::assertSame('fallback', $reader->string('name', 'fallback'));
        self::assertSame(7, $reader->int('count', 7));
        self::assertTrue($reader->bool('on', true));
        self::assertNull($reader->nullableString('name'));
        self::assertNull($reader->nullableInt('count'));
    }

    #[Test]
    public function a_present_value_of_the_wrong_type_names_its_path_and_both_types(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`count` must be an integer, got string');

        ArrayReader::from(['count' => '3'])->int('count');
    }

    #[Test]
    public function a_nested_failure_names_the_whole_path(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`pii.patterns.0.regex` must be a string, got int');

        ArrayReader::from(['pii' => ['patterns' => [['regex' => 42]]]])
            ->section('pii')
            ->sectionList('patterns')[0]
            ->string('regex');
    }

    #[Test]
    public function a_top_level_value_that_is_not_a_mapping_is_reported_without_a_path(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('value must be a mapping, got string');

        ArrayReader::from('not a mapping');
    }

    #[Test]
    public function a_string_list_rejects_the_element_that_is_wrong(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`tools.1` must be a string, got int');

        ArrayReader::from(['tools' => ['web_search', 7]])->stringList('tools');
    }

    #[Test]
    public function a_key_that_should_hold_a_list_but_does_not_says_so(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`tools` must be a list, got string');

        ArrayReader::from(['tools' => 'web_search'])->stringList('tools');
    }

    #[Test]
    public function a_nullable_field_rejects_a_present_value_of_the_wrong_type(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`content` must be a string or null, got int');

        ArrayReader::from(['content' => 7])->nullableString('content');
    }

    #[Test]
    public function a_nullable_integer_rejects_a_present_value_of_the_wrong_type(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`max_tokens` must be an integer or null, got string');

        ArrayReader::from(['max_tokens' => '256'])->nullableInt('max_tokens');
    }

    #[Test]
    public function a_boolean_field_rejects_a_present_value_of_the_wrong_type(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`prompt_injection` must be a boolean, got string');

        ArrayReader::from(['prompt_injection' => 'yes'])->bool('prompt_injection', false);
    }

    #[Test]
    public function an_optional_section_is_null_when_absent_and_a_reader_when_present(): void
    {
        self::assertNull(ArrayReader::from([])->optionalSection('encryption'));
        self::assertSame(
            'block',
            ArrayReader::from(['encryption' => ['action' => 'block']])
                ->optionalSection('encryption')
                ?->string('action'),
        );
    }

    #[Test]
    public function a_section_map_keeps_the_names_the_file_used(): void
    {
        $roles = ArrayReader::from(['roles' => ['researcher' => ['max_tokens' => 4096]]])->sectionMap('roles');

        self::assertSame(['researcher'], array_keys($roles));
        self::assertSame(4096, $roles['researcher']->int('max_tokens'));
    }

    #[Test]
    public function json_is_encoded_in_the_dialect_json_stringify_emits(): void
    {
        // Unescaped slashes and unescaped unicode: the audit hash chain is
        // computed over this string, so the dialect is part of the contract.
        self::assertSame('{"path":"/etc/passwd","name":"café"}', Json::encode([
            'path' => '/etc/passwd',
            'name' => 'café',
        ]));
    }

    #[Test]
    public function decoding_something_that_is_not_json_names_the_problem(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('Body is not valid JSON: ');

        Json::decodeObject('{not json');
    }

    #[Test]
    public function decoding_valid_json_that_is_not_an_object_is_also_refused(): void
    {
        $this->expectException(MalformedDataException::class);

        Json::decodeObject('"a bare string"');
    }

    #[Test]
    public function a_relayed_value_may_be_any_json_shape(): void
    {
        self::assertSame([1, 2, 3], Json::decodeValue('[1,2,3]'));
        self::assertSame('text', Json::decodeValue('"text"'));
        self::assertSame('null', Json::encodeValue(null));
    }

    #[Test]
    public function an_invalid_relayed_value_is_reported_as_malformed(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('Not valid JSON: ');

        Json::decodeValue('{oops');
    }

    #[Test]
    public function the_chat_request_mapper_reads_only_the_fields_the_proxy_polices(): void
    {
        $request = ChatRequestMapper::fromJson(json_encode([
            'model' => 'gpt-4o',
            'messages' => [['role' => 'user', 'content' => 'Hello'], ['role' => 'assistant', 'content' => null]],
            'max_tokens' => 256,
            'temperature' => 0.2,
            'tools' => [['type' => 'function', 'function' => ['name' => 'web_search']]],
        ], JSON_THROW_ON_ERROR));

        self::assertSame('gpt-4o', $request->model);
        self::assertCount(2, $request->messages);
        self::assertNull($request->messages[1]->content);
        self::assertSame(256, $request->maxTokens);
        self::assertSame('web_search', $request->tools[0]->functionName);
    }

    #[Test]
    public function a_body_with_no_tools_yields_no_tools_rather_than_an_error(): void
    {
        $request = ChatRequestMapper::fromJson('{"model":"gpt-4o","messages":[]}');

        self::assertSame([], $request->tools);
        self::assertNull($request->maxTokens);
    }

    #[Test]
    public function a_body_that_is_not_a_chat_completion_request_is_refused(): void
    {
        $this->expectException(MalformedDataException::class);
        $this->expectExceptionMessage('`model` must be a string, got null');

        ChatRequestMapper::fromJson('{"nope":true}');
    }
}
