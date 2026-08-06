<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent;

/**
 * Exactly the four media types the Anthropic Messages API accepts as a base64
 * image — the TypeScript original's `ImageMime` union, as an enum.
 *
 * It deliberately knows nothing about the SDK. A channel adapter reports what
 * it received; who eventually looks at the bytes is not its business, and the
 * string values here are the wire values, so the request mapper needs no
 * translation table.
 */
enum ImageMime: string
{
    case Png = 'image/png';

    case Jpeg = 'image/jpeg';

    case Gif = 'image/gif';

    case Webp = 'image/webp';
}
