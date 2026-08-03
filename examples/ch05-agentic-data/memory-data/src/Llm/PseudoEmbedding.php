<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Llm;

/**
 * The load-bearing piece of the offline mode: a deterministic stand-in for a
 * real embedding, built with the hashing trick.
 *
 * Every feature of the text (see {@see features()}) is hashed into one of
 * `dim` buckets, with its sign taken from a further bit of the same digest;
 * the vector is then L2-normalised. Three properties matter here:
 *
 *   - **pure** — same text in, byte-identical vector out, forever;
 *   - **normalised** — `cosine(v, v)` is exactly 1.0;
 *   - **lexically meaningful** — texts sharing vocabulary land in shared
 *     buckets and score higher, so the offline retrieval demo ranks for a real
 *     reason instead of returning noise.
 *
 * It is *not* semantic: "car" and "automobile" share only incidental trigrams
 * here, where a real embedding would put them next to each other. That is the
 * honest limit of running this example without a key.
 *
 * The algorithm is identical to the Python replica's `pseudo_embedding`, so
 * the two repos produce the same vectors for the same text.
 */
final class PseudoEmbedding
{
    /** `text-embedding-3-small` returns 1536 dimensions; the stand-in matches. */
    public const int DIMENSIONS = 1536;

    /** @return list<float> */
    public function vectorFor(string $text, int $dimensions = self::DIMENSIONS): array
    {
        $vector = array_fill(0, $dimensions, 0.0);

        foreach ($this->features($text) as $feature) {
            $digest = hash('sha256', $feature, true);
            /** @var array{1: int} $unpacked */
            $unpacked = unpack('N', substr($digest, 0, 4));
            $bucket = $unpacked[1] % $dimensions;
            $sign = (ord($digest[4]) & 1) === 1 ? 1.0 : -1.0;
            $vector[$bucket] += $sign;
        }

        return $this->normalise($vector);
    }

    /**
     * Whole words, plus character trigrams over the normalised text. Words
     * carry the topical signal; trigrams keep near-misses ("graph"/"graphs",
     * "score"/"scoring") from being perfectly orthogonal, the way a real
     * embedding would not be.
     *
     * @return list<string>
     */
    public function features(string $text): array
    {
        preg_match_all('/[a-z0-9]+/', strtolower($text), $matches);
        /** @var list<string> $words */
        $words = $matches[0];

        $features = array_map(static fn (string $word): string => 'w:' . $word, $words);

        $squashed = implode(' ', $words);
        $length = strlen($squashed);
        for ($i = 0; $i + 3 <= $length; $i++) {
            $features[] = '3:' . substr($squashed, $i, 3);
        }

        return $features;
    }

    /**
     * @param array<int, float> $vector
     *
     * @return list<float>
     */
    private function normalise(array $vector): array
    {
        $norm = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $vector)));
        if ($norm === 0.0) {
            // Empty / punctuation-only text -> the zero vector, which cosine
            // similarity then scores as 0.0 rather than dividing by zero.
            return array_values($vector);
        }

        return array_values(array_map(static fn (float $v): float => $v / $norm, $vector));
    }
}
