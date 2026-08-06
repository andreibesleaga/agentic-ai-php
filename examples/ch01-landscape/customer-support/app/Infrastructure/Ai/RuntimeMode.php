<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use Illuminate\Contracts\Config\Repository;

/**
 * Which arm of the offline-fallback seam this process is on, and how to say so.
 *
 * There is exactly one question that decides it — "is a key configured for the
 * provider laravel/ai would use?" — and exactly one object allowed to ask it.
 * `SupportServiceProvider` asks it to choose bindings, and the console commands
 * ask it to print the `mode:` banner. Nothing else may.
 *
 * `config()` rather than `env()`: `php artisan config:cache` blanks `env()`
 * outside the config files, and a cached config that silently forced every
 * install offline would be a genuinely nasty bug to find.
 */
final readonly class RuntimeMode
{
    private const string OFFLINE = 'offline (keyword router, templated replies)';

    public function __construct(private Repository $config)
    {
    }

    /**
     * True when a real provider call is possible; false means no socket exists.
     */
    public function isLive(): bool
    {
        $key = $this->config->get('ai.providers.'.$this->provider().'.key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * The model to prompt, or `null` for "whatever the provider defaults to".
     */
    public function model(): ?string
    {
        $model = $this->config->get('support.model');

        return is_string($model) && $model !== '' ? $model : null;
    }

    /**
     * The one line the CLI prints before the transcript, so a reader can always
     * tell whether they are watching a model or a lookup table.
     */
    public function describe(): string
    {
        if (! $this->isLive()) {
            return self::OFFLINE;
        }

        return sprintf('live -> %s (%s)', $this->provider(), $this->model() ?? 'provider default');
    }

    private function provider(): string
    {
        $default = $this->config->get('ai.default');

        return is_string($default) ? $default : '';
    }
}
