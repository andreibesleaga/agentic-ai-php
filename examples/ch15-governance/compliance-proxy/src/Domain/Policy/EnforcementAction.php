<?php

declare(strict_types=1);

namespace AgenticAi\Ch15\ComplianceProxy\Domain\Policy;

/**
 * How strictly an encryption control is enforced.
 *
 * `block` turns a missing attestation into a refusal to start; `notify` turns
 * it into a warning printed at boot. It is the dial that lets one policy file
 * serve a laptop and a regulated production cluster.
 */
enum EnforcementAction: string
{
    case Block = 'block';
    case Notify = 'notify';
}
