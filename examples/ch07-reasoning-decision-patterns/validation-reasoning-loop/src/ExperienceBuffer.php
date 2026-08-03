<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Ch6 §6.7 — the Experience Buffer: SumTree prioritised replay + JSON persistence.
 *
 * Four memory primitives fit in one small class: episodic capture (a validated
 * {@see Experience}), prioritised replay (a {@see SumTree} giving O(log N)
 * priority-weighted sampling), reflection augmentation (the optional
 * `reflection` field), and durable persistence (a JSON file rewritten after
 * every mutation and reloaded on construction, so an agent's reflections
 * survive a restart).
 *
 * This is an algorithm, not a bounded context. There is deliberately no
 * repository, no aggregate root and no domain event here — dressing a SumTree
 * up as DDD would teach the wrong lesson about when tactical DDD pays.
 *
 * Ch7's `validation-reasoning-loop` vendors a copy of this file (and its
 * collaborators) as its own `src/`, identical apart from the namespace line —
 * a deliberate copy rather than a shared package, so each example stays
 * self-contained. That mirrors what the TypeScript companion does with
 * `buffer.ts`. Never import across examples; copy, and say so.
 *
 * Sampling is the only random element. The draw is injected
 * ({@see Randomizer}), so demos and tests are reproducible and there is no bare
 * randomness anywhere in the logic.
 */
final class ExperienceBuffer
{
    /** @var array<int,Experience|null> `capacity` slots; null means free */
    private array $items;

    private readonly SumTree $tree;

    public function __construct(
        public readonly int $capacity,
        private readonly string $path = 'buffer.json',
        // `new` in an initialiser (PHP 8.1+); before that this would be a null
        // default resolved in the constructor body.
        private readonly Randomizer $randomizer = new NativeRandomizer(),
        private readonly ExperienceValidator $validator = new ExperienceValidator(),
    ) {
        $this->items = array_fill(0, $capacity, null);
        $this->tree = new SumTree($capacity);
        $this->load();
    }

    /**
     * Validate, write into a free (or evicted) slot, re-weight, persist.
     *
     * Accepts a raw array as well as an {@see Experience} precisely so that a
     * malformed record is rejected *here*, at the boundary — which is what the
     * TypeScript original's `ExperienceSchema.parse(e)` inside `add()` does.
     *
     * @param  Experience|array<array-key,mixed> $experience
     * @throws InvalidExperienceException on a malformed record
     */
    public function add(Experience|array $experience): void
    {
        $parsed = $experience instanceof Experience
            ? $experience
            : $this->validator->validate($experience);

        $slot = $this->freeSlot() ?? $this->lowestPriorityIndex();
        $this->items[$slot] = $parsed;
        $this->tree->update($slot, $parsed->priority);
        $this->persist();
    }

    /**
     * Stratified priority-weighted sampling: split the total priority mass into
     * `$count` segments and draw one target inside each.
     *
     * @param  int $count the TypeScript original's `k`
     * @return list<Experience>
     */
    public function sample(int $count): array
    {
        $drawn = [];
        $total = $this->tree->total();
        // The `$count <= 0` half of this guard is PHP-only: TypeScript's
        // `total / 0` is Infinity and harmlessly skips the loop; PHP raises.
        if ($total === 0.0 || $count <= 0) {
            return $drawn;
        }

        $segment = $total / $count;
        for ($i = 0; $i < $count; $i++) {
            $target = $segment * $i + $this->randomizer->nextFloat() * $segment;
            $slot = $this->tree->sample($target);
            $item = $slot >= 0 ? $this->items[$slot] : null;
            if ($item !== null) {
                $drawn[] = $item;
            }
        }

        return $drawn;
    }

    /** Re-weight a stored record. Unknown ids are ignored, as in the original. */
    public function updatePriority(string $id, float $priority): void
    {
        foreach ($this->items as $slot => $item) {
            if ($item?->id !== $id) {
                continue;
            }
            $this->items[$slot] = $item->withPriority($priority);
            $this->tree->update($slot, $priority);
            $this->persist();

            return;
        }
    }

    public function size(): int
    {
        return count($this->list());
    }

    /** @return list<Experience> every occupied slot, in slot order */
    public function list(): array
    {
        return array_values(array_filter(
            $this->items,
            static fn (?Experience $item): bool => $item !== null,
        ));
    }

    private function freeSlot(): ?int
    {
        foreach ($this->items as $slot => $item) {
            if ($item === null) {
                return $slot;
            }
        }

        return null;
    }

    /** The eviction rule: at capacity, the weakest memory is the one that goes. */
    private function lowestPriorityIndex(): int
    {
        $lowest = INF;
        $index = 0;
        foreach ($this->items as $slot => $item) {
            if ($item !== null && $item->priority < $lowest) {
                $lowest = $item->priority;
                $index = $slot;
            }
        }

        return $index;
    }

    private function persist(): void
    {
        $payload = array_map(
            static fn (?Experience $item): ?array => $item?->toArray(),
            $this->items,
        );

        file_put_contents($this->path, $this->encode($payload));
    }

    /** @param array<int,array<string,mixed>|null> $payload */
    private function encode(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        // PHP indents with four spaces; `JSON.stringify(value, null, 2)` uses two.
        // Halving the leading indent is what keeps a buffer.json written here
        // interchangeable with one written by the TypeScript or Python version.
        return preg_replace_callback(
            '/^ +/m',
            static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)),
            $json,
        ) ?? $json;
    }

    private function load(): void
    {
        if (!is_file($this->path)) {
            return;
        }

        foreach ($this->decodeFile() as $slot => $item) {
            if (!is_int($slot) || $slot >= $this->capacity || $item === null) {
                continue;
            }
            $experience = $this->validator->validate($item);
            $this->items[$slot] = $experience;
            $this->tree->update($slot, $experience->priority);
        }
    }

    /**
     * @return array<array-key,mixed>
     *
     * @throws CorruptBufferFileException when the file is unreadable or is not a JSON array
     */
    private function decodeFile(): array
    {
        $raw = file_get_contents($this->path);
        if ($raw === false) {
            throw new CorruptBufferFileException("cannot read buffer file: {$this->path}");
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CorruptBufferFileException("buffer file is not valid JSON: {$this->path}", 0, $e);
        }

        if (!is_array($decoded)) {
            throw new CorruptBufferFileException("buffer file must hold a JSON array: {$this->path}");
        }

        return $decoded;
    }
}
