<?php

declare(strict_types=1);

namespace AgenticAi\Tests\Ch06\ExperienceBuffer\Unit;

use AgenticAi\Ch06\ExperienceBuffer\SumTree;
use PHPUnit\Framework\TestCase;

/**
 * The tree on its own — pure arithmetic, no file, no randomness.
 *
 * The TypeScript original has no test at this level; it only exercises the tree
 * through the buffer. Testing it directly is what pins the two properties the
 * rest of the example rests on: `total()` stays consistent under repeated
 * updates, and `sample()` maps a target onto the leaf whose cumulative range
 * contains it.
 */
final class SumTreeTest extends TestCase
{
    public function testAnEmptyTreeHasZeroTotal(): void
    {
        self::assertSame(0.0, (new SumTree(4))->total());
    }

    public function testAnEmptyTreeSamplesToMinusOne(): void
    {
        // The guard the §6.7 listing already specifies.
        self::assertSame(-1, (new SumTree(4))->sample(0.5));
    }

    public function testUpdatingALeafPropagatesToTheRoot(): void
    {
        $tree = new SumTree(4);
        $tree->update(0, 1.5);
        $tree->update(3, 2.5);

        self::assertSame(4.0, $tree->total());
    }

    public function testUpdatingTheSameLeafReplacesRatherThanAccumulates(): void
    {
        $tree = new SumTree(4);
        $tree->update(2, 5.0);
        $tree->update(2, 1.0);

        self::assertSame(1.0, $tree->total());
    }

    public function testUpdatingALeafToZeroRemovesItsWeight(): void
    {
        $tree = new SumTree(4);
        $tree->update(1, 3.0);
        $tree->update(1, 0.0);

        self::assertSame(-1, $tree->sample(0.5), 'a tree of zero weight is an empty tree');
    }

    public function testSampleMapsATargetOntoTheLeafOwningThatRange(): void
    {
        // Cumulative ranges: leaf 0 = [0,1), leaf 1 = [1,3), leaf 2 = [3,6), leaf 3 = [6,10).
        $tree = new SumTree(4);
        $tree->update(0, 1.0);
        $tree->update(1, 2.0);
        $tree->update(2, 3.0);
        $tree->update(3, 4.0);

        self::assertSame(0, $tree->sample(0.5));
        self::assertSame(1, $tree->sample(2.0));
        self::assertSame(2, $tree->sample(4.0));
        self::assertSame(3, $tree->sample(9.9));
    }

    public function testAZeroWeightLeafIsSkippedForEveryTargetAboveZero(): void
    {
        $tree = new SumTree(4);
        $tree->update(0, 0.0);
        $tree->update(1, 1.0);
        $tree->update(2, 0.0);
        $tree->update(3, 1.0);

        $selected = [];
        foreach ([0.5, 1.0, 1.5, 1.99] as $target) {
            $selected[] = $tree->sample($target);
        }

        self::assertSame([1, 1, 3, 3], $selected);
    }

    public function testATargetOfExactlyZeroFallsToTheFirstLeafEvenIfItIsEmpty(): void
    {
        // `target <= nodes[left]` is true when both are 0, so the descent keeps
        // going left. This is the TypeScript original's behaviour verbatim, and
        // it is harmless: `ExperienceBuffer::sample()` drops the null slot the
        // empty leaf points at. Worth pinning so a "tidy-up" of the comparison
        // does not silently change which record a boundary draw returns.
        $tree = new SumTree(4);
        $tree->update(0, 0.0);
        $tree->update(1, 1.0);

        self::assertSame(0, $tree->sample(0.0));
    }

    public function testCapacityIsExposedForCallersThatSizeTheirOwnSlots(): void
    {
        self::assertSame(8, (new SumTree(8))->capacity);
    }
}
