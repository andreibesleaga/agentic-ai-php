<?php

declare(strict_types=1);

namespace AgenticAi\Ch05\MemoryData\Agent;

use AgenticAi\Ch05\MemoryData\Validation\BriefClassification;
use AgenticAi\Ch05\MemoryData\Validation\Category;
use AgenticAi\Ch05\MemoryData\Validation\ResearchBrief;

/**
 * The deterministic briefs used when no `OPENAI_API_KEY` is set — and when a
 * live call fails. The ch05 equivalent of ch03's scripted `MockLlm` replies.
 *
 * Real content, not lorem ipsum, and that matters: Phase 2's retrieval query
 * ("hybrid memory scoring with recency decay") genuinely overlaps the first
 * brief's vocabulary most, so the offline ranking demonstrates the scoring
 * formula rather than an accident of hashing.
 */
final class OfflineBriefs
{
    public function for(string $topic): ResearchBrief
    {
        return match ($topic) {
            'vector databases and semantic search' => $this->vectorDatabases(),
            'schema validation in LLM pipelines' => $this->schemaValidation(),
            'knowledge graphs for agentic reasoning' => $this->knowledgeGraphs(),
            default => $this->template($topic),
        };
    }

    private function vectorDatabases(): ResearchBrief
    {
        return new ResearchBrief(
            topic: 'vector databases and semantic search',
            summary: 'Vector databases store high-dimensional embeddings and answer nearest-neighbour '
                . 'queries with approximate indexes. Production retrieval rarely ranks on similarity '
                . 'alone: a hybrid scoring pass blends cosine similarity with recency decay and an '
                . 'explicit importance weight.',
            keyPoints: [
                'HNSW and IVF indexes trade recall for sub-linear query latency.',
                'pgvector puts embeddings and relational rows in one PostgreSQL transaction.',
                'Hybrid scoring beats pure similarity when memories go stale.',
            ],
            classification: new BriefClassification(
                category: Category::Technology,
                confidenceScore: 0.82,
                relatedTopics: ['approximate nearest neighbour', 'retrieval augmented generation'],
            ),
        );
    }

    private function schemaValidation(): ResearchBrief
    {
        return new ResearchBrief(
            topic: 'schema validation in LLM pipelines',
            summary: 'Every boundary between a probabilistic component and a deterministic one needs a '
                . 'schema. Validating model output before a tool or database sees it turns a '
                . 'hallucinated shape into a typed error the model can correct on the next turn.',
            keyPoints: [
                'Compile the schema into the request so decoding is constrained, not just checked.',
                'Return validation failures to the model as text it can act on.',
                'Route malformed high-frequency events to a dead-letter queue, never to a crash.',
            ],
            classification: new BriefClassification(
                category: Category::Technology,
                confidenceScore: 0.78,
                relatedTopics: ['structured output', 'dead-letter queues'],
            ),
        );
    }

    private function knowledgeGraphs(): ResearchBrief
    {
        return new ResearchBrief(
            topic: 'knowledge graphs for agentic reasoning',
            summary: 'Knowledge graphs encode entities and the typed relations between them, which lets '
                . 'an agent answer multi-hop questions that flat vector retrieval cannot. They '
                . 'complement embeddings rather than replacing them.',
            keyPoints: [
                'Typed edges make multi-hop traversal explainable.',
                'Graph plus vector retrieval covers both precise joins and fuzzy recall.',
                'Entity resolution is the hard part of building the graph.',
            ],
            classification: new BriefClassification(
                category: Category::Technology,
                confidenceScore: 0.68,
                relatedTopics: ['entity resolution', 'graph retrieval'],
            ),
        );
    }

    /** Derived from the topic string alone: no clock, no randomness. */
    private function template(string $topic): ResearchBrief
    {
        return new ResearchBrief(
            topic: $topic,
            summary: "Offline brief for {$topic}. Generated from a deterministic template because no "
                . 'OPENAI_API_KEY was available, so the pipeline shape is exercised end to end '
                . 'without a network call.',
            keyPoints: [
                "{$topic} is normalised into a NormalizedIngestionResult before any agent sees it.",
                'The brief is validated at the probabilistic/deterministic boundary.',
                'The summary is embedded and stored in the hybrid memory vault.',
            ],
            classification: new BriefClassification(
                category: Category::Technology,
                confidenceScore: 0.75,
                relatedTopics: ['schema validation', 'hybrid retrieval'],
            ),
        );
    }
}
