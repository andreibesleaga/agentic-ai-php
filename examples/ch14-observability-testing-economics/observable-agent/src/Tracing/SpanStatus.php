<?php

declare(strict_types=1);

namespace AgenticAi\Ch14\ObservableAgent\Tracing;

/**
 * The three OTel span statuses, and the glyph each prints with.
 *
 * The backing values are `OpenTelemetry\API\Trace\StatusCode::STATUS_*`
 * verbatim, so {@see ConsoleSpanExporter} can do `SpanStatus::from($code)` on
 * whatever the SDK reports. They are written as literals rather than referenced,
 * because enum cases take constant expressions and a silent drift here would
 * print the wrong glyph; `TracerTest::the_status_glyphs_are_stable()` asserts
 * the two sets match.
 */
enum SpanStatus: string
{
    case Unset = 'Unset';
    case Ok = 'Ok';
    case Error = 'Error';

    public function glyph(): string
    {
        return match ($this) {
            self::Unset => '.',
            self::Ok => '+',
            self::Error => 'x',
        };
    }
}
