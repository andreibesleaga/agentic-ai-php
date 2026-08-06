<?php

declare(strict_types=1);

namespace App\Bootstrap;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

/**
 * Load `.env` when there is one, and say nothing when there is not.
 *
 * This example deliberately ships **no** `.env`: every setting it needs has a
 * working default in `config/`, so a fresh clone runs offline with nothing to
 * copy and nothing to fill in (see `.env.example` for the live-mode variables).
 *
 * Laravel's own bootstrapper hands the missing path to phpdotenv regardless.
 * `safeLoad()` swallows the resulting exception, but the underlying
 * `file_get_contents` still raises a PHP warning — which PHPUnit dutifully
 * attributes to whichever test happened to boot the application. Sixty-odd
 * warnings for a file we never wanted is noise, not information.
 *
 * `checkForSpecificEnvironmentFile()` runs first and only rewrites the path
 * when the `.env.<APP_ENV>` file it is looking for actually exists, so by the
 * time we test `environmentFilePath()` it names the file Laravel would really
 * have read.
 */
final class LoadEnvironmentVariablesIfPresent extends LoadEnvironmentVariables
{
    public function bootstrap(Application $app): void
    {
        $this->checkForSpecificEnvironmentFile($app);

        if (! is_file($app->environmentFilePath())) {
            return;
        }

        parent::bootstrap($app);
    }
}
