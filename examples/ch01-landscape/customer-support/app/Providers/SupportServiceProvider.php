<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Support\BillingWorker;
use App\Application\Support\HandleSupportMessage;
use App\Application\Support\TechnicalWorker;
use App\Application\Support\TriageWorker;
use App\Domain\Support\ApprovalRepository;
use App\Domain\Support\KeywordRouter;
use App\Domain\Support\OrderRepository;
use App\Domain\Support\Phraser;
use App\Domain\Support\Router;
use App\Infrastructure\Ai\AgentPhraser;
use App\Infrastructure\Ai\NullPhraser;
use App\Infrastructure\Ai\SupervisorRouter;
use App\Infrastructure\Eloquent\EloquentApprovalRepository;
use App\Infrastructure\Eloquent\EloquentOrderRepository;
use App\Infrastructure\System\SystemClock;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;
use Psr\Clock\ClockInterface;

/**
 * The composition root.
 *
 * This is the ONE file that reads configuration and decides which arm of the
 * offline-fallback seam is wired. Everything inward of here receives its
 * collaborators through its constructor and cannot tell whether a key is set.
 *
 * The rule that makes the keyless invariant hold is right here: when no
 * provider key is configured, `Router` and `Phraser` resolve to the pure
 * keyword router and the null phraser, so no laravel/ai object is ever
 * constructed and no socket can be opened.
 */
final class SupportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ClockInterface::class, SystemClock::class);
        $this->app->singleton(OrderRepository::class, EloquentOrderRepository::class);
        $this->app->singleton(ApprovalRepository::class, EloquentApprovalRepository::class);

        $this->app->singleton(Router::class, fn (Container $app): Router => $this->hasProviderKey()
            ? $app->make(SupervisorRouter::class, ['model' => $this->model()])
            : $app->make(KeywordRouter::class));

        $this->app->singleton(Phraser::class, fn (Container $app): Phraser => $this->hasProviderKey()
            ? $app->make(AgentPhraser::class, ['model' => $this->model()])
            : $app->make(NullPhraser::class));

        $this->app->singleton(HandleSupportMessage::class, fn (Container $app): HandleSupportMessage => new HandleSupportMessage(
            $app->make(Router::class),
            $app->make(ApprovalRepository::class),
            [
                $app->make(BillingWorker::class),
                $app->make(TechnicalWorker::class),
                $app->make(TriageWorker::class),
            ],
        ));
    }

    /**
     * Is a key configured for the provider laravel/ai would use?
     *
     * `config()` rather than `env()`: `php artisan config:cache` blanks `env()`
     * outside the config files, and a cached config that silently forced every
     * install offline would be a genuinely nasty bug to find.
     */
    public function hasProviderKey(): bool
    {
        $default = config('ai.default');

        if (! is_string($default)) {
            return false;
        }

        $key = config('ai.providers.'.$default.'.key');

        return is_string($key) && trim($key) !== '';
    }

    private function model(): ?string
    {
        $model = config('support.model');

        return is_string($model) && $model !== '' ? $model : null;
    }
}
