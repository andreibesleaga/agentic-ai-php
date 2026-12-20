<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop;

use AgenticAi\Ch04\ResearchLoop\Anthropic\ContentBlocks;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedCheckpointException;
use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;

/**
 * Durable state: one JSON file per thread (port of `src/checkpoint.ts`).
 *
 * Teaching point: an agent that cannot be killed and resumed is a demo, not a
 * system. One file rewritten after every super-step is the smallest honest form
 * of checkpointing — and it is enough to make the loop crash-resumable.
 *
 * The directory is a constructor argument, not an environment read, so the loop
 * never touches `getenv()` and every test writes to its own temp directory.
 *
 * @phpstan-import-type WireMessage from Checkpoint
 */
final readonly class CheckpointStore
{
    public function __construct(private string $directory)
    {
    }

    public function path(string $threadId): string
    {
        // The id becomes part of a file name, so it must not carry a path.
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $threadId) !== 1) {
            throw new MalformedCheckpointException(
                'Thread id must be 1 to 64 characters from A-Z, a-z, 0-9, "_" and "-".',
            );
        }

        return $this->directory . DIRECTORY_SEPARATOR . $threadId . '.json';
    }

    public function load(string $threadId): Checkpoint
    {
        $path = $this->path($threadId);
        if (!is_file($path)) {
            return new Checkpoint($threadId);
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new MalformedCheckpointException("Checkpoint {$path} could not be read.");
        }

        return $this->decode($threadId, $raw);
    }

    public function save(Checkpoint $checkpoint): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o775, true) && !is_dir($this->directory)) {
            throw new MalformedCheckpointException("Checkpoint directory {$this->directory} could not be created.");
        }

        $json = json_encode($checkpoint->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        file_put_contents($this->path($checkpoint->threadId), $json);
    }

    private function decode(string $threadId, string $raw): Checkpoint
    {
        try {
            /** @var mixed $payload */
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new MalformedCheckpointException("Checkpoint {$threadId} is not valid JSON.", 0, $e);
        }

        if (!is_array($payload)) {
            throw new MalformedCheckpointException("Checkpoint {$threadId} must be a JSON object.");
        }

        $iter = $payload['iter'] ?? 0;

        return new Checkpoint(
            threadId: is_string($payload['threadId'] ?? null) ? $payload['threadId'] : $threadId,
            messages: $this->messages($payload['messages'] ?? []),
            iter: is_int($iter) ? $iter : 0,
        );
    }

    /** @return list<WireMessage> */
    private function messages(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new MalformedCheckpointException('Checkpoint "messages" must be an array.');
        }

        $messages = [];
        foreach ($raw as $message) {
            $messages[] = $this->message($message);
        }

        return $messages;
    }

    /** @return WireMessage */
    private function message(mixed $raw): array
    {
        $role = is_array($raw) ? ($raw['role'] ?? null) : null;
        if (!is_string($role)) {
            throw new MalformedCheckpointException('Every checkpoint message needs a string "role".');
        }

        $content = is_array($raw) ? ($raw['content'] ?? null) : null;
        if (is_string($content)) {
            return ['role' => $role, 'content' => $content];
        }

        // Block lists are narrowed by the same code that narrows a live
        // response — a checkpoint is just an assistant turn that went to disk.
        try {
            $blocks = (new ContentBlocks($content))->blocks;
        } catch (MalformedResponseException $e) {
            throw new MalformedCheckpointException("Checkpoint message content is malformed: {$e->getMessage()}", 0, $e);
        }

        return ['role' => $role, 'content' => $blocks];
    }
}
