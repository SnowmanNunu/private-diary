<?php

namespace App\Support;

/**
 * Resolves the version shown in the UI.
 *
 * Priority: APP_VERSION env override (handy for production hotfixes) > VERSION
 * file (the single source of truth kept in sync with release tags).
 */
class AppVersion
{
    public function current(): string
    {
        $override = trim((string) env('APP_VERSION', ''));
        if ($override !== '') {
            return $override;
        }

        $path = base_path('VERSION');
        if (is_file($path)) {
            $version = trim((string) file_get_contents($path));
            if ($version !== '') {
                return $version;
            }
        }

        return 'dev';
    }
}
