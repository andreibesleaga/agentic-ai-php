<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * Minimal SumTree for O(log N) priority-weighted sampling — a direct port of the
 * §6.7 manuscript listing.
 *
 * Total nodes = `2 * capacity - 1`; the leaves are nodes
 * `capacity - 1 ... 2 * capacity - 2`, and every internal node holds the sum of
 * its subtree. `update()` writes a leaf and walks the delta to the root;
 * `sample()` walks down from the root, which is why drawing a priority-weighted
 * index costs log N rather than a linear scan.
 *
 * The empty-buffer guard in `sample()` (`total() === 0 → -1`) is the one the
 * printed listing already specifies — it is not a porting addition.
 */
final class SumTree
{
    /** @var array<int,float> node values; index 0 is the root, leaves start at capacity-1 */
    private array $nodes;

    public function __construct(public readonly int $capacity)
    {
        $this->nodes = array_fill(0, 2 * $capacity - 1, 0.0);
    }

    public function update(int $leaf, float $value): void
    {
        $index = $leaf + $this->capacity - 1;
        $delta = $value - $this->nodes[$index];
        $this->nodes[$index] = $value;

        while ($index > 0) {
            // `>> 1` is an integer halve: the parent of node i is (i - 1) / 2.
            $index = ($index - 1) >> 1;
            $this->nodes[$index] += $delta;
        }
    }

    public function total(): float
    {
        return $this->nodes[0];
    }

    /**
     * The leaf whose cumulative priority range contains `$target`, or -1 when
     * the tree is empty.
     */
    public function sample(float $target): int
    {
        if ($this->total() === 0.0) {
            return -1;
        }

        $index = 0;
        while ($index < $this->capacity - 1) {
            $left = 2 * $index + 1;
            if ($target <= $this->nodes[$left]) {
                $index = $left;
                continue;
            }
            $target -= $this->nodes[$left];
            $index = $left + 1;
        }

        return $index - ($this->capacity - 1);
    }
}
