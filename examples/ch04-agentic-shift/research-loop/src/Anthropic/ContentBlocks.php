<?php

declare(strict_types=1);

namespace AgenticAi\Ch04\ResearchLoop\Anthropic;

use AgenticAi\Ch04\ResearchLoop\Exception\MalformedResponseException;

/**
 * An Anthropic assistant turn's `content` array, narrowed once and read many
 * times.
 *
 * This is the single place in the example where `mixed` — from an HTTP body or
 * from a checkpoint file — becomes a typed shape. PHPStan runs at level 9, so
 * that narrowing is not optional; it is the boundary-validation lesson the
 * chapter is making. Blocks stay as plain arrays on purpose: they are the
 * *provider's* schema, and keeping them verbatim is what makes the JSON
 * checkpoint byte-compatible with the TypeScript and Python ports.
 */
final readonly class ContentBlocks
{
    /** @var list<array<string, mixed>> */
    public array $blocks;

    /** @param mixed $raw the decoded `content` value, from any source */
    public function __construct(mixed $raw)
    {
        $this->blocks = $this->narrow($raw);
    }

    /** Joined text of every `text` block — the model's answer. */
    public function text(): string
    {
        $parts = [];
        foreach ($this->blocks as $block) {
            if (($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $parts[] = $block['text'];
            }
        }

        return implode("\n", $parts);
    }

    /**
     * Every `tool_use` block, typed. The real model may emit more than one in a
     * single turn (parallel tool calls), so this is always a list.
     *
     * @return list<ToolUse>
     */
    public function toolUses(): array
    {
        $uses = [];
        foreach ($this->blocks as $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                $uses[] = $this->toolUse($block);
            }
        }

        return $uses;
    }

    public function hasToolUse(): bool
    {
        foreach ($this->blocks as $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $block */
    private function toolUse(array $block): ToolUse
    {
        $id = $block['id'] ?? null;
        $name = $block['name'] ?? null;
        $input = $block['input'] ?? null;
        if (!is_string($id) || !is_string($name) || !is_array($input)) {
            throw new MalformedResponseException('tool_use block needs string id, string name and object input.');
        }

        return new ToolUse($id, $name, $this->stringKeyed($input));
    }

    /** @return list<array<string, mixed>> */
    private function narrow(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new MalformedResponseException('Message content must be an array of blocks.');
        }

        $blocks = [];
        foreach ($raw as $block) {
            if (!is_array($block)) {
                throw new MalformedResponseException('Every content block must be an object.');
            }
            $blocks[] = $this->stringKeyed($block);
        }

        return $blocks;
    }

    /**
     * @param  array<array-key, mixed> $raw
     * @return array<string, mixed>
     */
    private function stringKeyed(array $raw): array
    {
        $out = [];
        foreach ($raw as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
