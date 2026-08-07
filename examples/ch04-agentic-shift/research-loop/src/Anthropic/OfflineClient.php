<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

/**
 * The key-less client: a deterministic Thought → Act → Observe → Answer trace.
 *
 * The first turn that is offered tools asks for one `web_search`; every turn
 * after that answers with text, so the loop always terminates and this script
 * can never run dry. Zero network, zero randomness, zero clock — which is what
 * lets the demo run on a plane and the whole suite run with no API key.
 */
final class OfflineClient implements MessagesClient
{
    public const string QUERY = 'EU AI Act GPAI enforcement timeline';

    public const string ANSWER = '[offline] Based on the search result above, the GPAI obligations phase in on a '
        . 'staged timeline. This is a deterministic stand-in answer: set ANTHROPIC_API_KEY to get a real one.';

    public const string TOOL_USE_ID = 'toolu_offline_1';

    private int $turns = 0;

    public function __construct(private readonly CannedMessages $canned = new CannedMessages())
    {
    }

    public function isLive(): bool
    {
        return false;
    }

    public function create(MessageRequest $request): MessageResponse
    {
        $this->turns++;

        // A request with no tools is the ceiling turn: it can only be answered.
        if ($this->turns === 1 && $request->tools !== []) {
            return $this->canned->toolUse(self::TOOL_USE_ID, ['query' => self::QUERY]);
        }

        return $this->canned->text(self::ANSWER);
    }

    public function turns(): int
    {
        return $this->turns;
    }
}
