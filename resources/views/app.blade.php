<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="content-language" content="de-CH">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Registry – Klasseneinteilung, Schullaufbahn und Statistik der Lernenden.">
        {{-- Nicht für Suchmaschinen: Fachmodul mit Personendaten --}}
        <meta name="robots" content="noindex, nofollow">
        {{-- Zugang der Klassenlehrperson und Link zum Passwort: kein Referrer (Auflage 4); die Kopfzeile setzt eduksx/core global --}}
        <meta name="referrer" content="{{ request()->is('uebertritt', 'uebertritt/*', 'anmelden/passwort/*') ? 'no-referrer' : 'strict-origin-when-cross-origin' }}">

        {{-- Hell/dunkel und Kontrast vor dem ersten Zeichnen (#38, KONZEPT-ADMIN AD21, EduKSX-UI DS19): liest nur den festen Wert aus localStorage,
             kein Cookie und bewusst weder location noch das URL-Fragment (Token #t= im Zugang, Auflage 96).
             Nonce, sobald eine Script-CSP gilt (eduksx/core setzt heute keine script-src). --}}
        <script @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
            (function () {
                var value = null;
                var system = false;
                try {
                    value = window.localStorage.getItem('eduksx:farbschema');
                } catch (e) {}
                try {
                    system = window.matchMedia('(prefers-color-scheme: dark)').matches;
                } catch (e) {}
                var dark = value === 'dark' || (value !== 'light' && system);
                if (dark) {
                    document.documentElement.classList.add('dark');
                    document.documentElement.style.colorScheme = 'dark';
                }
                // Kontrastmodus (EduKSX-UI DS19): gleicher Schlüssel wie ContrastToggle aus @eduksx/ui
                try {
                    if (window.localStorage.getItem('eduksx:kontrast') === 'an') {
                        document.documentElement.setAttribute('data-kontrast', 'an');
                    }
                } catch (e) {}
            })();
        </script>

        {{-- Abkürzungen aus dem EduKSX-Glossary (U37, Auflagen 99–106): eine Zeile, feste Version mit SRI, ohne Cookies;
             sucht nur im Browser und markiert ohne Umbau des Texts (Einbindung 1.2.0). «async»: hängt das Glossary,
             startet die Registry trotzdem (Auflage 99). Das Melden an das Glossary bleibt aus (Auflage 101). --}}
        @if (\App\Testing\TestMode::enabled())
            <meta name="registry-test-mode" content="1">
        @endif

        @if (config('registry.glossary.enabled'))
            <script id="eduksx-glossary" src="{{ config('registry.glossary.src') }}" integrity="{{ config('registry.glossary.integrity') }}" crossorigin="anonymous" referrerpolicy="no-referrer" async data-scope="main" @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif></script>
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'EduKSX-Registry') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
