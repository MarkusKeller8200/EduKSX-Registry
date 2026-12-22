{{--
    Rahmen der Seiten aus eduksx/core für den Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30). Ersetzt nur den
    Rahmen; die Inhalte kommen aus dem Core. Gestaltung der Inhalte: resources/css/app.css, Klasse «rechte».
--}}
@php($appearance = \App\Support\Appearance::current())
@php($links = \App\Access\AuditHoldArea::links(auth()->user()))
<!DOCTYPE html>
<html lang="de-CH" @if ($appearance['theme'] !== \App\Support\Appearance::STANDARD) data-theme="{{ $appearance['theme'] }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') – {{ config('app.name', 'EduKSX-Registry') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @include('partials.color-scheme')
    @vite(['resources/css/app.css'])
</head>
<body class="bg-background font-sans text-foreground antialiased">
<div class="rechte">
    <a class="rechte-sprung" href="#inhalt">Zum Inhalt springen</a>
    <header>
        <a href="/verwaltung">Zurück zur Verwaltung</a>
        <nav aria-label="Sicherheitsprotokoll">
            <ul>
                @foreach ([
                    ['audit_holds.open', 'eduksx.access.holds', 'Halt'],
                    ['access_assignments.open', 'eduksx.access.assignments', 'Zuweisungen'],
                    ['access_reviews.open', 'eduksx.access.reviews', 'Überprüfung'],
                ] as [$right, $name, $label])
                    @if ($links[$right])
                        <li><a href="{{ route($name) }}" @if (request()->routeIs($name, $name.'.*')) aria-current="page" @endif>{{ $label }}</a></li>
                    @endif
                @endforeach
            </ul>
        </nav>
    </header>
    <main id="inhalt">
        <h1 id="titel">@yield('title')</h1>
        @if (session('status'))
            <p class="rechte-meldung" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="rechte-fehler" role="alert">
                <ul>
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="rechte-hinweis">
            @if (request()->routeIs('eduksx.access.holds'))
                <p>Konten werden hier mit ihrer Kennung genannt, nie mit Namen. </p>
            @else
                <p>Diese Zuweisungen gelten nur für den Halt im Sicherheitsprotokoll. Die Rollen der Registry stehen unter Administration › Benutzer. Wird ein Konto dort gesperrt, ruhen auch seine Zuweisungen; nach dem Entsperren hebt eine andere berechtigte Person die Kontosperre hier auf.</p>
                <dl>
                    <dt>org_admin</dt><dd>vergibt und genehmigt diese Zuweisungen</dd>
                    <dt>board.president</dt><dd>Schulpräsidium, genehmigt als zweite Person</dd>
                    <dt>governance.data_protection_officer</dt><dd>Datenschutz, setzt und bestätigt einen Halt</dd>
                    <dt>governance.security_officer</dt><dd>Informationssicherheit, setzt und bestätigt einen Halt</dd>
                </dl>
            @endif
        </div>
        @if ($links['audit_holds.open'] || $links['access_reviews.open'])
            <form method="post" action="{{ route('verwaltung.halt.kennung') }}">
                @csrf
                <p>
                    <label for="kennung-email">Kennung eines Kontos suchen (E-Mail-Adresse)</label>
                    <input id="kennung-email" name="email" type="email" maxlength="254" required autocomplete="off" aria-describedby="kennung-hinweis">
                    <span id="kennung-hinweis">Die Suche steht im Sicherheitsprotokoll, ohne die Adresse.</span>
                </p>
                <button type="submit">Kennung suchen</button>
            </form>
            @if (session('kennung'))
                <p class="rechte-meldung" role="status">Kennung: <strong>{{ session('kennung') }}</strong></p>
            @endif
        @endif
        {{-- breite Tabellen scrollen in diesem Bereich, auch mit der Tastatur --}}
        <div class="rechte-inhalt" role="region" aria-labelledby="titel" tabindex="0">
            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
