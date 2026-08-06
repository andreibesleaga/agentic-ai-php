<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

/** Who is speaking in one conversation turn. The values are the wire values. */
enum Role: string
{
    case User = 'user';

    case Assistant = 'assistant';
}
