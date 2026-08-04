<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Customer support example settings
|--------------------------------------------------------------------------
|
| The one place the application reads the environment. Nothing under
| `app/Domain` may touch `env()`, `config()` or `$_ENV` — the composition root
| (`App\Providers\SupportServiceProvider`) passes these values inward.
|
*/

return [

    // The customer whose orders the CLI uses when `--client-id` is omitted.
    'default_client_id' => 'CLT-001',

    // The message the CLI handles when no argument and no stdin is supplied.
    'default_message' => 'I want a refund for my last order',

    // The model laravel/ai should prompt. `null` means "the provider's default".
    'model' => env('AI_MODEL'),

];
