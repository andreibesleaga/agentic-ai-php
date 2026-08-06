<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Throwable;

/**
 * The marker for every failure this domain declares. Catching it catches all of
 * them and nothing the framework throws.
 *
 * An interface rather than an abstract base class, deliberately: each error can
 * then extend the SPL exception that describes it most accurately — a malformed
 * customer id really is an `InvalidArgumentException`, a missing approval really
 * is a `RuntimeException` — while callers still have exactly one type to catch.
 * A shared base would force all of them onto one SPL parent and buy a third
 * level of inheritance for nothing.
 */
interface SupportException extends Throwable
{
}
