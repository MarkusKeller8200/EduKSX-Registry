<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Laufende Version für den Hinweis «Neue Version verfügbar» (EduKSX-UI KONZEPT-BAUSTEINE §2.48, DS30): dieselben Werte
 * wie in `public/version.json`, die das Startskript des Containers schreibt (docker/entrypoint.sh). Version aus der
 * Datei VERSION, Build = kurzer Commit aus REGISTRY_BUILD (sonst null). Keine Personendaten.
 */
final class AppVersion
{
    /**
     * @return array{version: string, stage: string, build: string|null}
     */
    public static function current(): array
    {
        $build = strtolower(trim((string) config('registry.footer.build')));

        return [
            'version' => trim((string) File::get(base_path('VERSION'))),
            'stage' => 'beta',
            'build' => preg_match('/^[0-9a-f]{7,40}$/', $build) === 1 ? substr($build, 0, 7) : null,
        ];
    }
}
