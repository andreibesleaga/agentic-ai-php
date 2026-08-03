<?php

declare(strict_types=1);

namespace AgenticAi\Ch02\AgentConsole;

/**
 * The optional local-model reachability check — this example's second I/O seam.
 *
 * The timeout is a property of the implementation rather than a parameter of
 * the call: a probe that is allowed to hang is not a probe, and the caller has
 * no business choosing how long "quick" is.
 */
interface ConnectivityProbe
{
    /**
     * True when something answered at `$host`. Implementations must swallow
     * their own transport failures and return false — an unreachable daemon is
     * a normal, reportable state here, not an error.
     */
    public function isReachable(string $host): bool;
}
