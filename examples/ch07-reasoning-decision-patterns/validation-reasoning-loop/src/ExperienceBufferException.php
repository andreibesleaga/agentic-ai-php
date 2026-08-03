<?php

declare(strict_types=1);

namespace AgenticAi\Ch07\ValidationReasoningLoop;

/**
 * The per-example exception marker: everything this example throws implements
 * it, so a caller can catch the whole example with one `catch` and nothing else
 * with it.
 *
 * An interface rather than an abstract base class — the same convention the
 * other examples in this repository use. It lets each concrete exception extend
 * the SPL class that actually describes it (a malformed record really is an
 * invalid argument; a corrupt file really is a runtime fault) instead of
 * forcing both under one arbitrary parent.
 */
interface ExperienceBufferException extends \Throwable
{
}
