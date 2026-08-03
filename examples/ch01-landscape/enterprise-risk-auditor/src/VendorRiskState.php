<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The one typed record the whole audit runs on (port of `lib/types.ts`).
 *
 * Every stage returns a *partial* update — a `StateFields` array, the direct
 * equivalent of the TypeScript `Partial<VendorRiskState>` — and
 * {@see self::withDelta()} is the single place those partials are merged. That
 * is the point of the Chapter 1 state-graph shape: stages cannot silently
 * desync on field names, because there is exactly one declared shape and one
 * reducer.
 *
 * The merge rules are LangGraph's channel reducers from `lib/agent/graph.ts`:
 * `messages` concatenates, everything else is `n ?? p` (last write wins, and an
 * absent key leaves the field alone).
 *
 * @phpstan-type StateFields array{
 *     messages?: list<Message>,
 *     vendorName?: string,
 *     securityData?: string|null,
 *     breachNews?: string|null,
 *     complianceGaps?: list<string>,
 *     riskScore?: int,
 *     status?: Status,
 *     approved?: bool|null,
 * }
 */
final readonly class VendorRiskState
{
    /** @var list<Message> */
    public array $messages;

    public string $vendorName;

    public ?string $securityData;

    public ?string $breachNews;

    /** @var list<string> */
    public array $complianceGaps;

    public int $riskScore;

    public Status $status;

    /** null = the CISO has not decided yet. This is what the gate waits on. */
    public ?bool $approved;

    /**
     * Takes the fields as one `StateFields` array rather than nine constructor
     * arguments: nine positional parameters would be unreadable at every call
     * site, and this shape is exactly what {@see self::withDelta()} produces.
     *
     * @param StateFields $fields
     */
    public function __construct(public string $vendorUrl, array $fields = [])
    {
        $this->messages = $fields['messages'] ?? [];
        $this->vendorName = $fields['vendorName'] ?? '';
        $this->securityData = $fields['securityData'] ?? null;
        $this->breachNews = $fields['breachNews'] ?? null;
        $this->complianceGaps = $fields['complianceGaps'] ?? [];
        $this->riskScore = $fields['riskScore'] ?? 0;
        $this->status = $fields['status'] ?? Status::Scanning;
        $this->approved = $fields['approved'] ?? null;
    }

    /**
     * The channel reducers, in one function. Returns a NEW state, so no caller
     * can ever observe a half-applied update.
     *
     * @param StateFields $delta
     */
    public function withDelta(array $delta): self
    {
        return new self($this->vendorUrl, [
            // The only accumulating channel; every other field is last-write.
            'messages' => [...$this->messages, ...($delta['messages'] ?? [])],
            'vendorName' => $delta['vendorName'] ?? $this->vendorName,
            'securityData' => $delta['securityData'] ?? $this->securityData,
            'breachNews' => $delta['breachNews'] ?? $this->breachNews,
            'complianceGaps' => $delta['complianceGaps'] ?? $this->complianceGaps,
            'riskScore' => $delta['riskScore'] ?? $this->riskScore,
            'status' => $delta['status'] ?? $this->status,
            'approved' => $delta['approved'] ?? $this->approved,
        ]);
    }

    /**
     * JSON-friendly projection for `bin/main.php --json`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'vendorUrl' => $this->vendorUrl,
            'vendorName' => $this->vendorName,
            'status' => $this->status->value,
            'riskScore' => $this->riskScore,
            'complianceGaps' => $this->complianceGaps,
            'securityData' => $this->securityData,
            'breachNews' => $this->breachNews,
            'approved' => $this->approved,
            'messages' => array_map(
                static fn (Message $message): array => [
                    'role' => $message->role->value,
                    'content' => $message->content,
                ],
                $this->messages,
            ),
        ];
    }
}
