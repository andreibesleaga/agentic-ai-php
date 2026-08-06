<?php

declare(strict_types=1);

namespace AgenticAi\Ch17\AgenticMedicalImagingHelper\Domain;

/**
 * The image extensions the scanner accepts — the TypeScript original's
 * `SUPPORTED_IMAGE_EXTENSIONS` set, expressed as a backed enum so "is this
 * file an image?" is a `tryFrom` rather than an `in_array` on a loose string.
 *
 * Anything else in a series folder is ignored, except `.txt`, which the scanner
 * treats as that series' clinical-context file.
 */
enum ImageFormat: string
{
    case Png = '.png';
    case Jpg = '.jpg';
    case Jpeg = '.jpeg';

    /** Case-insensitive, because `SCAN_01.PNG` is still a PNG. */
    public static function fromExtension(string $extension): ?self
    {
        return self::tryFrom(strtolower($extension));
    }

    /** @return list<string> the supported extensions, lower-case, with the dot */
    public static function extensions(): array
    {
        return array_map(static fn (self $format): string => $format->value, self::cases());
    }
}
