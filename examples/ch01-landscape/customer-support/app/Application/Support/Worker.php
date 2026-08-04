<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Domain\Support\SupportDomain;
use App\Domain\Support\Ticket;

/**
 * A worker is the smallest honest thing an "agent" can be: a name, a domain,
 * and a `handle()` that turns one ticket into one reply.
 *
 * The division of labour inside every `handle()` is the pattern worth copying:
 *
 *   1. **facts come from repositories** — orders, statuses, amounts;
 *   2. **decisions come from code** — eligibility, recommended action, whether
 *      a human has to approve;
 *   3. **only the wording comes from the model**, through the `Phraser` seam,
 *      and if the model is absent or fails the templated wording is used.
 *
 * So the offline run and the live run take the same decisions and record the
 * same tool calls; only the prose differs. That is what makes an end-to-end
 * transcript assertable in a keyless test.
 */
interface Worker
{
    public function domain(): SupportDomain;

    public function handle(Ticket $ticket): WorkerReply;
}
