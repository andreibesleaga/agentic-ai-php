<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Framework-level defaults. The application's own wiring lives in
 * {@see SupportServiceProvider}.
 */
final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Reading an attribute that was never selected is a bug, not a `null`.
        Model::preventAccessingMissingAttributes();
        Model::unguard(false);
    }
}
