<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| laravel/ai configuration (trimmed)
|--------------------------------------------------------------------------
|
| The package ships a much larger default config (fourteen providers, images,
| audio, transcription, embeddings, reranking). `mergeConfigFrom` merges this
| file over it at the top level, so listing three providers here REPLACES the
| provider list — which is the point: this example only ever generates text.
|
| Embeddings and vector search in laravel/ai want pgvector. Nothing here uses
| them; the repository-wide SQLite convention is preserved.
|
*/

return [

    // The TypeScript original talks to OpenRouter's free `auto` router, so that
    // is the default here too. `AI_PROVIDER=openai` switches the whole example.
    'default' => env('AI_PROVIDER', 'openrouter'),

    'providers' => [

        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
        ],

        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
            'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
        ],

    ],

];
