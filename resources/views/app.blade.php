<!DOCTYPE html>
{{-- Vorgabe-Theme der Schule (#251) schon im HTML; eine eigene Wahl im Browser setzt das Skript unten darüber --}}
@php($appearance = \App\Support\Appearance::current())
<html lang="de-CH" @if ($appearance['theme'] !== \App\Support\Appearance::STANDARD) data-theme="{{ $appearance['theme'] }}" @endif>
    <head>
        <meta charset="utf-8">
        <meta http-equiv="content-language" content="de-CH">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Registry – Klasseneinteilung, Schullaufbahn und Statistik der Lernenden.">
        {{-- Suchmaschinen (#238): nur öffentliche Seiten in Produktion; alles mit Personendaten bzw. Zugang bleibt noindex --}}
        <meta name="robots" content="{{ \EduKSX\Core\Http\SearchIndex::meta(request()) }}">

        {{-- Icon und Web-Manifest (#73): Dateien aus @eduksx/ui, erzeugt von scripts/eduksx-icons.mjs --}}
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="apple-mobile-web-app-title" content="Registry">
        <meta name="theme-color" content="#222222">
        {{-- Zugang der Klassenlehrperson, Elternzugang (#224, Auflage 734) und Link zum Passwort: kein Referrer (Auflage 4); Info-Seite mit Link zum Leitfaden (Auflage 689); die Kopfzeile setzt eduksx/core global --}}
        <meta name="referrer" content="{{ request()->is('uebertritt', 'uebertritt/*', 'eltern', 'eltern/*', 'anmelden/passwort/*', 'info/lehrpersonen/details') ? 'no-referrer' : 'strict-origin-when-cross-origin' }}">

        {{-- Farbschema und Kontrast vor dem ersten Zeichnen (#38, KONZEPT-ADMIN AD21, EduKSX-UI DS19): wörtlich
             `colorSchemeInitScript()` aus @eduksx/ui (Gleichheit prüft AppearanceScriptTest). Liest nur feste Werte aus
             localStorage, kein Cookie und weder location noch das URL-Fragment (Token #t= im Zugang, Auflage 96).
             Nonce, sobald eine Script-CSP gilt (eduksx/core setzt heute keine script-src). --}}
        @include('partials.color-scheme')

        {{-- Laufende Version für den Hinweis «Neue Version verfügbar» (DS30); Vergleich mit /version.json (docker/entrypoint.sh) --}}
        @php($appVersion = \App\Support\AppVersion::current())
        <meta name="registry-version" content="{{ $appVersion['version'] }}" data-stage="{{ $appVersion['stage'] }}" data-build="{{ $appVersion['build'] ?? '' }}">

        {{-- Abkürzungen aus dem EduKSX-Glossary (U37, Auflagen 99–106): eine Zeile, feste Version mit SRI, ohne Cookies;
             sucht nur im Browser und markiert ohne Umbau des Texts (Einbindung 1.2.0). «async»: hängt das Glossary,
             startet die Registry trotzdem (Auflage 99). Das Melden an das Glossary bleibt aus (Auflage 101). --}}
        @if (\App\Testing\TestMode::enabled())
            <meta name="registry-test-mode" content="1">
        @endif

        {{-- Nicht auf den Elternseiten (#224): dort keine Einbindung von aussen (Datensparsamkeit, Auflage 734) --}}
        @if (config('registry.glossary.enabled') && ! request()->is('eltern', 'eltern/*'))
            <script id="eduksx-glossary" src="{{ config('registry.glossary.src') }}" integrity="{{ config('registry.glossary.integrity') }}" crossorigin="anonymous" referrerpolicy="no-referrer" async data-scope="main" @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif></script>
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'EduKSX-Registry') }}</title>
        </x-inertia::head>
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        {{-- Banner «Neue Version verfügbar» ganz oben, eigener React-Baum (resources/js/new-version.tsx) --}}
        <div id="neue-version"></div>
        <x-inertia::app />
        {{-- Erneute Bestätigung über der Seite (#584), eigener React-Baum (resources/js/step-up.tsx) --}}
        <div id="bestaetigung"></div>
        {{-- Antwort auf ein Formular: zu viele Anfragen oder keine Berechtigung (request-notice.tsx) --}}
        <div id="meldung-anfrage"></div>
    </body>
</html>
