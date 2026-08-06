<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/** Plain prose, from the user or from the model. */
final readonly class TextBlock implements ContentBlock
{
    public function __construct(public string $text)
    {
    }

    public function type(): string
    {
        return 'text';
    }
}
