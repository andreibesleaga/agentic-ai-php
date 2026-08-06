<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch13\PersonalAgent\Support;

use AgenticAi\Ch13\PersonalAgent\Llm\LlmCallResult;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmClient;
use AgenticAi\Ch13\PersonalAgent\Llm\LlmProfile;

/** A model that always fails — the orchestrator's `llm_error` path. */
final readonly class FailingLlmClient implements LlmClient
{
    public const string MESSAGE = 'upstream refused the connection';

    public function isLive(): bool
    {
        return true;
    }

    public function call(LlmProfile $profile, array $messages): LlmCallResult
    {
        throw new \RuntimeException(self::MESSAGE);
    }
}
