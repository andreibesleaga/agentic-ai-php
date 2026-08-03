<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

/**
 * Cosine similarity between two equal-length vectors — the semantic-relevance
 * term of the hybrid score (§5.4).
 *
 * The TypeScript original exports this as a free function; PHP gets a tiny
 * stateless class so callers can hold it as a collaborator instead of reaching
 * for a static call. Behaviour is identical, including the two edge cases the
 * TypeScript tests pin: a zero-norm vector scores `0.0` (not NaN), and a
 * length mismatch throws.
 */
final class CosineSimilarity
{
    /**
     * @param list<float> $a
     * @param list<float> $b
     *
     * @throws DimensionMismatchException when the vectors have different lengths
     */
    public function between(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw new DimensionMismatchException('Vector dimension mismatch');
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        foreach ($a as $i => $valueA) {
            $valueB = $b[$i];
            $dot += $valueA * $valueB;
            $normA += $valueA * $valueA;
            $normB += $valueB * $valueB;
        }

        $denominator = sqrt($normA) * sqrt($normB);

        // A zero vector has no direction, so "how aligned are they?" has no
        // answer; 0.0 is the neutral one, and it keeps the hybrid score finite.
        return $denominator === 0.0 ? 0.0 : $dot / $denominator;
    }
}
