<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="content-language" content="de-CH">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Registry – Klasseneinteilung, Schullaufbahn und Statistik der Lernenden.">
        {{-- Nicht für Suchmaschinen: Fachmodul mit Personendaten --}}
        <meta name="robots" content="noindex, nofollow">
        {{-- Zugang der Klassenlehrperson: kein Referrer (Auflage 4); die Kopfzeile setzt eduksx/core global --}}
        <meta name="referrer" content="{{ request()->is('uebertritt', 'uebertritt/*') ? 'no-referrer' : 'strict-origin-when-cross-origin' }}">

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
