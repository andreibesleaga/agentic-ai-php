<?php

declare(strict_types=1);

namespace AgenticAi\Ch13\PersonalAgent\Llm;

use AgenticAi\Ch13\PersonalAgent\ImageMime;

/** A base64 image forwarded to the vision model — the multi-modal half of §13.10. */
final readonly class ImageBlock implements ContentBlock
{
    public function __construct(
        public ImageMime $mime,
        public string $data,
    ) {
    }

    public function type(): string
    {
        return 'image';
    }
}
