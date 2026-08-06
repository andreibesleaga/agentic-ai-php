<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\OrderLookupTool;
use App\Domain\Support\SupportDomain;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\CanActAsTool;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * The billing specialist — port of the TypeScript `billing.workflow.ts`.
 *
 * The instructions are deliberately restrictive: the model may word a reply,
 * never grant one. Whether a refund actually happens is decided by
 * `App\Domain\Support\RefundPolicy` and gated by a persisted approval row.
 */
final class BillingAgent implements Agent, CanActAsTool, HasTools
{
    use Promptable;

    public const string INSTRUCTIONS = <<<'TXT'
        You are the Billing specialist for a consumer electronics company.
        You handle refund requests, payment issues, order disputes and returns.
        Work only from the order facts you are given: never invent an order, an amount or a policy,
        and never promise a refund that the eligibility check did not grant.
        Answer the customer in one or two sentences.
        TXT;

    public function __construct(private readonly OrderLookupTool $orderLookup)
    {
    }

    public function name(): string
    {
        return SupportDomain::Billing->value;
    }

    public function description(): string
    {
        return 'Handles refund requests, payment issues, order disputes and returns.';
    }

    public function instructions(): string
    {
        return self::INSTRUCTIONS;
    }

    /**
     * @return list<OrderLookupTool>
     */
    public function tools(): iterable
    {
        return [$this->orderLookup];
    }
}
