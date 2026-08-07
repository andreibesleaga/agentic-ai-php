<?php

declare(strict_types=1);

namespace AgenticAi\Ch01\EnterpriseRiskAuditor;

/**
 * The audit pipeline and its approval gate (port of `lib/agent/graph.ts`).
 *
 * The TypeScript builds a LangGraph.js `StateGraph` with declared channels,
 * `interruptAfter: ['approval_gate']` and a `MemorySaver`. This class keeps
 * every observable property of that graph and drops the framework:
 *
 *  - **Channels → one reducer.** {@see VendorRiskState::withDelta()} is the
 *    single place state is merged, so nodes stay pure delta producers.
 *  - **Interrupt → return + checkpoint.** {@see self::invoke()} runs the nodes
 *    in order and then *stops* at `approval_gate`, saving the state under a
 *    thread id. Nothing is finalised without a human.
 *  - **Resume → `updateState()` + `invoke(null)`.** Recording the decision and
 *    re-invoking continues from the checkpoint: only `finalize` or `reject`
 *    runs. Research, compliance and analysis are **not** re-executed — no
 *    second fetch, no second LLM bill. That property is the entire point of a
 *    halting gate, so it is implemented literally and tested directly.
 *
 * `finalize` and `reject` live here as private methods because that is where
 * the TypeScript declares them too — inline in `graph.ts`, not in `nodes.ts`.
 *
 * PHP has no LangGraph, and at four sequential nodes a framework would hide the
 * lesson rather than carry it (§6 of the port plan). This is about sixty lines;
 * read it top to bottom.
 *
 * @phpstan-import-type StateFields from VendorRiskState
 */
final class RiskGraph
{
    public const string END = '__end__';

    public const string FINALIZE = 'finalize';

    public const string REJECT = 'reject';

    /** The node after which the run halts, mirroring `interruptAfter`. */
    public const string INTERRUPT_AFTER = Nodes::APPROVAL_GATE;

    /**
     * The checkpointer, i.e. LangGraph's `MemorySaver`. The TypeScript keeps one
     * module-level instance so that both API routes see the same threads; a
     * plain property does the same job for two calls on one graph, without the
     * process-wide mutable state this repo bans. In memory on purpose — the
     * README's "Production notes" says what a real deployment changes.
     *
     * @var array<string, VendorRiskState>
     */
    private array $checkpoints = [];

    /** @param array<string, callable(VendorRiskState): StateFields> $nodes */
    public function __construct(private readonly array $nodes)
    {
    }

    /**
     * `$state` given → a fresh run that halts at the gate.
     * `$state === null` → resume the checkpoint saved under `$threadId`.
     */
    public function invoke(?VendorRiskState $state, string $threadId): VendorRiskState
    {
        if ($state === null) {
            return $this->resume($threadId);
        }

        $current = $state;
        foreach ($this->nodes as $name => $node) {
            $current = $current->withDelta($node($current));
            if ($name === self::INTERRUPT_AFTER) {
                $this->checkpoints[$threadId] = $current;

                return $current;
            }
        }

        return $current;
    }

    /**
     * Routes after the approval gate on the CISO's decision. No decision
     * recorded → nothing to route to; the real halt is the interrupt in
     * {@see self::invoke()}, which stops the run before this is ever reached.
     */
    public function route(VendorRiskState $state): string
    {
        return match ($state->approved) {
            true => self::FINALIZE,
            false => self::REJECT,
            null => self::END,
        };
    }

    /**
     * Writes the CISO's decision into the checkpointed state — exactly what
     * LangGraph's `graph.updateState(config, { approved })` does.
     *
     * @throws UnknownThreadException when the thread was never checkpointed.
     */
    public function updateState(string $threadId, bool $approved): VendorRiskState
    {
        $updated = $this->checkpoint($threadId)->withDelta(['approved' => $approved]);
        $this->checkpoints[$threadId] = $updated;

        return $updated;
    }

    private function resume(string $threadId): VendorRiskState
    {
        $state = $this->checkpoint($threadId);
        $target = $this->route($state);
        if ($target === self::END) {
            return $state;
        }

        $next = $state->withDelta($target === self::REJECT ? $this->reject() : $this->finalize());
        $this->checkpoints[$threadId] = $next;

        return $next;
    }

    /** @return StateFields */
    private function finalize(): array
    {
        return [
            'status' => Status::Complete,
            'messages' => [new Message('CISO approved. Final vendor risk report generated.')],
        ];
    }

    /** @return StateFields */
    private function reject(): array
    {
        return [
            'status' => Status::Rejected,
            'messages' => [new Message('CISO rejected. Vendor flagged for manual security review.')],
        ];
    }

    /** @throws UnknownThreadException */
    private function checkpoint(string $threadId): VendorRiskState
    {
        return $this->checkpoints[$threadId] ?? throw new UnknownThreadException($threadId);
    }
}
