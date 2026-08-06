<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Unit;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmMessage;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmProfile;
use AgenticAi\Ch13\PersonalAgent\Llm\OfflineLlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\TextBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolResultBlock;
use AgenticAi\Ch13\PersonalAgent\Llm\ToolUseBlock;
use AgenticAi\Ch13\PersonalAgent\RunConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The scripted two-turn trace, pinned literal by literal.
 *
 * These strings are printed in the book and they are what a reader sees the
 * first time they run the example with no key, so they are asserted exactly
 * rather than loosely.
 */
final class OfflineLlmClientTest extends TestCase
{
    private OfflineLlmClient $client;

    protected function setUp(): void
    {
        $this->client = new OfflineLlmClient();
    }

    #[Test]
    public function it_reports_itself_as_not_live(): void
    {
        self::assertFalse($this->client->isLive());
    }

    #[Test]
    public function turn_one_asks_to_read_the_file_the_user_named(): void
    {
        $result = $this->ask('what is in reports/q3.md?');

        self::assertSame(LlmCallResult::STOP_TOOL_USE, $result->stopReason);
        $use = $result->toolUses()[0];
        self::assertSame('read_text_file', $use->name);
        self::assertSame('reports/q3.md', $use->stringArgument('path'));
    }

    #[Test]
    public function turn_one_falls_back_to_notes_md_when_no_file_is_named(): void
    {
        self::assertSame(
            OfflineLlmClient::DEFAULT_PATH,
            $this->ask('hello there')->toolUses()[0]->stringArgument('path'),
        );
    }

    #[Test]
    public function the_tool_use_ids_are_unique_and_predictable(): void
    {
        $first = $this->ask('one')->toolUses()[0]->id;
        $second = $this->ask('two')->toolUses()[0]->id;

        self::assertSame(OfflineLlmClient::TOOL_ID_PREFIX . '1', $first);
        self::assertSame(OfflineLlmClient::TOOL_ID_PREFIX . '2', $second);
    }

    #[Test]
    public function turn_two_quotes_the_tool_result_back(): void
    {
        $result = $this->answer('summarise notes.md', '# Project Notes');

        self::assertSame(LlmCallResult::STOP_END_TURN, $result->stopReason);
        self::assertSame(
            "[offline mode] You asked: \"summarise notes.md\". The file contains:\n# Project Notes",
            $result->text(),
        );
    }

    #[Test]
    public function turn_two_says_so_when_the_tool_returned_nothing(): void
    {
        self::assertSame(
            '[offline mode] You asked: "summarise notes.md". No file content was returned.',
            $this->answer('summarise notes.md', '')->text(),
        );
    }

    #[Test]
    public function it_charges_the_typescript_originals_token_counts(): void
    {
        $first = $this->ask('read notes.md');
        $second = $this->answer('read notes.md', 'x');

        self::assertSame(48, $first->usage->total());
        self::assertSame(80, $second->usage->total());
    }

    #[Test]
    public function it_answers_the_same_way_however_the_profile_is_configured(): void
    {
        // "Offline" would stop meaning anything if the scripted trace varied
        // with the model id or the tool list.
        $withDefaults = (new OfflineLlmClient())->call(self::profile(), [self::user('read notes.md')]);
        $withOther = (new OfflineLlmClient())->call(
            new LlmProfile('some-other-model', 'a different system prompt', []),
            [self::user('read notes.md')],
        );

        self::assertEquals($withDefaults, $withOther);
    }

    #[Test]
    #[DataProvider('recognisedExtensions')]
    public function it_recognises_the_file_extensions_the_typescript_original_did(string $named): void
    {
        self::assertSame($named, $this->ask("show me {$named} please")->toolUses()[0]->stringArgument('path'));
    }

    /** @return iterable<string, array{string}> */
    public static function recognisedExtensions(): iterable
    {
        foreach (['a.md', 'a.txt', 'a.json', 'a.yml', 'a.yaml', 'a.csv', 'a.log', 'a.ts', 'a.js', 'a.py'] as $named) {
            yield $named => [$named];
        }
    }

    private function ask(string $text): LlmCallResult
    {
        return $this->client->call(self::profile(), [self::user($text)]);
    }

    private function answer(string $text, string $observation): LlmCallResult
    {
        return $this->client->call(self::profile(), [
            self::user($text),
            LlmMessage::fromAssistant([new ToolUseBlock('tu_1', 'read_text_file', ['path' => 'notes.md'])]),
            LlmMessage::fromUser([new ToolResultBlock('tu_1', $observation)]),
        ]);
    }

    private static function user(string $text): LlmMessage
    {
        return LlmMessage::fromUser([new TextBlock($text)]);
    }

    private static function profile(): LlmProfile
    {
        return RunConfig::forModel('claude-haiku-4-5')->profile;
    }
}
