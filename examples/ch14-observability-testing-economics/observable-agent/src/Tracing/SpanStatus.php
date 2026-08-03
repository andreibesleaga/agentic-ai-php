<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

/** The three OTel span statuses, and the glyph each prints with. */
enum SpanStatus: string
{
    case Unset = 'UNSET';
    case Ok = 'OK';
    case Error = 'ERROR';

    public function glyph(): string
    {
        return match ($this) {
            self::Unset => '.',
            self::Ok => '+',
            self::Error => 'x',
        };
    }
}
