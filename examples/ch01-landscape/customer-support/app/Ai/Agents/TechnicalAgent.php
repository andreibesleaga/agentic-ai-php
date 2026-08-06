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
 * The technical specialist — the TypeScript `hardware.workflow.ts` with
 * `scheduling.workflow.ts` folded in.
 */
final class TechnicalAgent implements Agent, CanActAsTool, HasTools
{
    use Promptable;

    public const string INSTRUCTIONS = <<<'TXT'
        You are the Technical specialist for a consumer electronics company.
        You handle device issues, broken screens, hardware failures, replacement requests,
        and on-site technician visits.
        Work only from the device and order facts you are given, and offer only the slot you are given.
        Answer the customer in one or two sentences.
        TXT;

    public function __construct(private readonly OrderLookupTool $orderLookup)
    {
    }

    public function name(): string
    {
        return SupportDomain::Technical->value;
    }

    public function description(): string
    {
        return 'Handles device issues, broken screens, hardware failures, replacement requests, '
            .'technician visits and on-site repair appointments.';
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
