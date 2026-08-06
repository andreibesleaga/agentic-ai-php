<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch17\AgenticMedicalImagingHelper\Support;

use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\ImagePart;
use AgenticAi\Ch17\AgenticMedicalImagingHelper\Infrastructure\Gemini\VisionModel;

/** A transport that returns one canned response and records every call. */
final class ScriptedVisionModel implements VisionModel
{
    /** @var list<array{prompt: string, image: ImagePart|null}> */
    public array $calls = [];

    public function __construct(
        private readonly string $response = '',
        private readonly bool $live = false,
    ) {
    }

    public function isLive(): bool
    {
        return $this->live;
    }

    public function generate(string $prompt, ?ImagePart $image = null): string
    {
        $this->calls[] = ['prompt' => $prompt, 'image' => $image];

        return $this->response;
    }

    public function callCount(): int
    {
        return count($this->calls);
    }

    public function lastPrompt(): string
    {
        return $this->calls[count($this->calls) - 1]['prompt'];
    }
}
