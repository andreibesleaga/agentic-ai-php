<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use AgenticAi\Ch13\PersonalAgent\Usage;

/**
 * The key-less arm of the seam: a scripted two-turn trace, no network.
 *
 * Turn 1 (no `tool_result` in the history yet) emits a `tool_use` for
 * `read_text_file` naming whatever path the user mentioned, defaulting to
 * `notes.md`. Turn 2 (a `tool_result` has arrived) emits text quoting it.
 *
 * That is enough to exercise the orchestrator's entire loop — tool dispatch,
 * follow-up call, final answer — and the file really is read, through the real
 * MCP server subprocess. Only the model is scripted. Every literal below is the
 * TypeScript original's, including the token counts, because they are printed
 * in the book and a test asserts on them.
 */
final class OfflineLlmClient implements LlmClient
{
    public const string OFFLINE_PREFIX = '[offline mode]';

    public const string DEFAULT_PATH = 'notes.md';

    public const string TOOL_ID_PREFIX = 'offline-tool-';

    /** The first file-looking token in the user's text becomes the path to read. */
    private const string PATH_HINT = '#[A-Za-z0-9_./-]+\.(?:md|txt|json|ya?ml|csv|log|ts|js|py)#';

    private int $toolUseCount = 0;

    public function isLive(): bool
    {
        return false;
    }

    /**
     * The profile is ignored, and that is the contract, not an oversight: the
     * scripted trace must be identical whichever model id or tool list the
     * caller configured, or "offline" would stop being deterministic.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function call(LlmProfile $profile, array $messages): LlmCallResult
    {
        $observations = self::toolResults($messages === [] ? null : $messages[array_key_last($messages)]);
        $userText = self::latestUserText($messages);

        return $observations === []
            ? $this->requestRead($userText)
            : self::summarise($userText, $observations);
    }

    private function requestRead(string $userText): LlmCallResult
    {
        $matched = preg_match(self::PATH_HINT, $userText, $matches) === 1;
        ++$this->toolUseCount;

        return new LlmCallResult(
            content: [new ToolUseBlock(
                id: self::TOOL_ID_PREFIX . $this->toolUseCount,
                name: 'read_text_file',
                input: ['path' => $matched ? $matches[0] : self::DEFAULT_PATH],
            )],
            stopReason: LlmCallResult::STOP_TOOL_USE,
            usage: new Usage(inputTokens: 32, outputTokens: 16),
        );
    }

    /** @param list<ToolResultBlock> $observations */
    private static function summarise(string $userText, array $observations): LlmCallResult
    {
        $observed = trim(implode("\n", array_map(
            static fn (ToolResultBlock $block): string => $block->content,
            $observations,
        )));

        $reply = $observed === ''
            ? sprintf('%s You asked: "%s". No file content was returned.', self::OFFLINE_PREFIX, $userText)
            : sprintf(
                "%s You asked: \"%s\". The file contains:\n%s",
                self::OFFLINE_PREFIX,
                $userText,
                $observed,
            );

        return new LlmCallResult(
            content: [new TextBlock($reply)],
            stopReason: LlmCallResult::STOP_END_TURN,
            usage: new Usage(inputTokens: 32, outputTokens: 48),
        );
    }

    /** @return list<ToolResultBlock> */
    private static function toolResults(?LlmMessage $last): array
    {
        if ($last === null) {
            return [];
        }

        return array_values(array_filter(
            $last->content,
            static fn (ContentBlock $block): bool => $block instanceof ToolResultBlock,
        ));
    }

    /** @param list<LlmMessage> $messages */
    private static function latestUserText(array $messages): string
    {
        foreach (array_reverse($messages) as $message) {
            if ($message->role !== Role::User) {
                continue;
            }
            $texts = [];
            foreach ($message->content as $block) {
                if ($block instanceof TextBlock) {
                    $texts[] = $block->text;
                }
            }
            if ($texts !== []) {
                return implode(' ', $texts);
            }
        }

        return '';
    }
}
