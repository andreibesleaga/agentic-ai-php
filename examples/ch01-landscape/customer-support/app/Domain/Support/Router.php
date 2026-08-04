<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The routing seam.
 *
 * Two implementations, and that is the §7.1 offline-fallback invariant made
 * concrete rather than decoration:
 *
 *  - {@see KeywordRouter} — pure, deterministic, no network. Bound when no
 *    provider key is set, and used as the fallback by the other one.
 *  - `App\Infrastructure\Ai\SupervisorRouter` — prompts the laravel/ai
 *    supervisor agent, and degrades into the keyword router when the call
 *    fails or the model delegates to nothing.
 */
interface Router
{
    public function route(Ticket $ticket): RoutingDecision;
}
