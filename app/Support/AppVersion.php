<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Laufende Version nach dem Schema von EduKSX-Core (docs/GITHUB-ABLAUF.md › «Stufe in der Anwendung anzeigen»): die
 * Stufe kommt je Umgebung aus `APP_STUFE` (dev auf DEV, beta/rc auf TEST, stabil auf PROD; fehlt sie, gilt «dev»),
 * weil TEST dasselbe Image wie main bekommt. Auf «dev» zeigt die Anwendung die künftige Version aus dem Build
 * (`APP_VERSION` von `release.py build-info --stufe dev`, ohne Build-Info nach «+»), sonst die Datei VERSION. Eine
 * Vorabversion läuft nie als «stabil» (kein Stand ohne Stempel). Build = kurzer Commit aus REGISTRY_BUILD (sonst
 * null). Dieselben Werte schreibt docker/entrypoint.sh in `public/version.json` (Hinweis «Neue Version verfügbar»,
 * EduKSX-UI DS30). Keine Personendaten.
 */
final class AppVersion
{
    public const STAGES = ['dev', 'beta', 'rc', 'stabil'];

    /**
     * @return array{version: string, stage: string, build: string|null}
     */
    public static function current(): array
    {
        $build = strtolower(trim((string) config('registry.footer.build')));
        $release = self::release();
        $stage = strtolower(trim((string) config('registry.version.stage')));
        $stage = in_array($stage, self::STAGES, true) ? $stage : 'dev';

        $version = $release;
        if ($stage === 'dev') {
            $dev = explode('+', trim((string) config('registry.version.dev')), 2)[0];
            if (preg_match('/^\d+\.\d+\.\d+-dev\.\d+$/', $dev) === 1) {
                $version = $dev;
            }
        } elseif (str_contains(explode('+', $release, 2)[0], '-')) {
            // Vorabversion in VERSION: Stempel aus der Version (nie ohne Stempel, nie «Beta» auf einer RC)
            $stage = preg_match('/-(beta|rc)\b/', $release, $m) === 1 ? $m[1] : 'dev';
        }

        return [
            'version' => $version,
            'stage' => $stage,
            'build' => preg_match('/^[0-9a-f]{7,40}$/', $build) === 1 ? substr($build, 0, 7) : null,
        ];
    }

    /** Version aus der Datei VERSION (Tag des Releases, z. B. für Links auf GitHub). */
    public static function release(): string
    {
        return trim((string) File::get(base_path('VERSION')));
    }
}
