<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Memory;

use AgenticAi\Ch05\MemoryData\Clock;

/**
 * In-memory implementation of the `AgentMemoryVault` pattern from §5.4.
 *
 * The chapter's production version runs this as one pgvector query inside
 * PostgreSQL. This implementation replaces the SQL with pure PHP, preserving
 * the identical alpha/beta/gamma hybrid scoring algorithm:
 *
 *     score = (alpha x cosine_similarity)
 *           + (beta  x exp(-lambda x age_in_seconds))   // recency decay
 *           + (gamma x (importance / 10))               // explicit importance
 *
 * Tunable hyperparameters of the agent's "psyche" (§5.4 commentary):
 *
 *     alpha = 0.70  semantic relevance — how well the memory matches the query
 *     beta  = 0.20  temporal recency   — newer memories score higher
 *     gamma = 0.10  explicit weight    — memories marked important are boosted
 *
 * This class is the pure core of the example: no I/O, no `$_ENV`, no wall
 * clock (the clock is injected). That is why it is held to 100 % line and
 * branch coverage — there is nothing here that a test cannot reach.
 *
 * The one deliberate difference from the TypeScript original is that `now`
 * arrives through {@see Clock} instead of `Date.now()` being called inline, so
 * the decay term can be tested against fixed past timestamps. The arithmetic
 * is otherwise line-for-line the same.
 */
final class HybridMemoryVault
{
    /** Decay constant lambda: matches §5.4's pgvector formula exp(-0.00005 * ageInSeconds). */
    public const float DECAY_LAMBDA = 0.00005;

    /** Semantic relevance weight (§5.4). */
    public const float ALPHA = 0.70;

    /** Temporal recency weight (§5.4). */
    public const float BETA = 0.20;

    /** Explicit importance weight (§5.4). */
    public const float GAMMA = 0.10;

    /** Importance is expressed on a 1-10 scale, normalised into the gamma term. */
    public const int MAX_IMPORTANCE = 10;

    private const float MS_PER_SECOND = 1000.0;

    /** @var list<MemoryEntry> */
    private array $memories = [];

    private int $nextId = 1;

    private readonly CosineSimilarity $cosine;

    public function __construct(private readonly Clock $clock)
    {
        $this->cosine = new CosineSimilarity();
    }

    /**
     * Store one memory and return its generated id (`mem_1`, `mem_2`, ...).
     *
     * @param list<float> $embedding
     * @param int         $importance 1-10; defaults to 1 as in the TypeScript original
     */
    public function store(string $content, array $embedding, int $importance = 1): string
    {
        $id = 'mem_' . $this->nextId;
        $this->nextId++;
        $this->memories[] = new MemoryEntry(
            id: $id,
            content: $content,
            embedding: $embedding,
            stamp: new MemoryStamp($this->clock->nowMs(), $importance),
        );

        return $id;
    }

    /**
     * Hybrid retrieval: cosine similarity + exponential recency decay +
     * explicit importance weighting, computed in a single pass, highest score
     * first. Mirrors the SQL in `AgentMemoryVault.retrieveRelevantContext`.
     *
     * @param list<float> $queryEmbedding
     *
     * @return list<RetrievedMemory>
     */
    public function retrieve(array $queryEmbedding, int $limit = 5): array
    {
        $now = $this->clock->nowMs();

        $scored = array_map(
            fn (MemoryEntry $entry): RetrievedMemory => $this->score($entry, $queryEmbedding, $now),
            $this->memories,
        );

        // usort is not stable across equal scores in any documented way, but the
        // TypeScript original has the same property — ties are genuinely tied.
        usort($scored, static fn (RetrievedMemory $a, RetrievedMemory $b): int => $b->hybridScore <=> $a->hybridScore);

        return array_slice($scored, 0, $limit);
    }

    public function size(): int
    {
        return count($this->memories);
    }

    /** Forget everything, including the id counter. */
    public function purge(): void
    {
        $this->memories = [];
        $this->nextId = 1;
    }

    /** @param list<float> $queryEmbedding */
    private function score(MemoryEntry $entry, array $queryEmbedding, float $nowMs): RetrievedMemory
    {
        $ageInSeconds = ($nowMs - $entry->stamp->createdAtMs) / self::MS_PER_SECOND;
        $similarity = $this->cosine->between($queryEmbedding, $entry->embedding);
        $recency = exp(-self::DECAY_LAMBDA * $ageInSeconds);
        $importanceWeight = $entry->stamp->importance / self::MAX_IMPORTANCE;

        return new RetrievedMemory(
            entry: $entry,
            hybridScore: self::ALPHA * $similarity + self::BETA * $recency + self::GAMMA * $importanceWeight,
            cosineSimilarity: $similarity,
            recencyDecay: $recency,
        );
    }
}
