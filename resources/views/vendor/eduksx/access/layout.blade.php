{{--
    Rahmen der Seiten aus eduksx/core für den Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30) und
    das Rollenmodell (#322). Ersetzt nur den Rahmen; die Inhalte kommen aus dem Core. Gestaltung der Inhalte: resources/css/app.css, Klasse «rechte».
--}}
@php($links = \App\Access\AuditHoldArea::links(auth()->user()))
@php($preparing = \App\Access\AccessFunctions::open())
<!DOCTYPE html>
<html lang="de-CH" {{ \App\Support\Appearance::htmlAttributes() }}>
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
        <nav aria-label="{{ $preparing ? 'Rechte und Sicherheitsprotokoll' : 'Sicherheitsprotokoll' }}">
            <ul>
                @foreach ([
                    ['audit_holds.open', 'eduksx.access.holds', 'Halt'],
                    ['access_assignments.open', 'eduksx.access.assignments', 'Zuweisungen'],
                    ['access_proposals.open', 'eduksx.access.proposals', 'Vorschläge'],
                    ['access_reviews.open', 'eduksx.access.reviews', 'Überprüfung'],
                    ['access_authority.open', 'eduksx.access.authority', 'Schulpräsidium'],
                    ['access_mapping.open', 'eduksx.access.mapping', 'Zuordnung'],
                    ['access_release.open', 'verwaltung.rechte.freigabe', 'Freigabe'],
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
        @php($mailNotice = auth()->user() ? \App\Access\MailSettingsNotice::for(auth()->user()) : null)
        @if ($mailNotice !== null)
            <p class="rechte-meldung">{{ $mailNotice }}</p>
        @endif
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
            @elseif (request()->routeIs('eduksx.access.authority'))
                <p>Entsperren geht nur, wenn das Konto unter Administration › Benutzer schon wieder offen ist. Die Kennung nennt Ihnen die Administration; sie steht dort auf der Seite des Kontos.</p>
            @elseif ($preparing)
                <p>{{ \App\Access\RoleModel::active() ? 'Diese Funktionen bestimmen, was eine Person in der Registry darf.' : 'Diese Funktionen gelten erst, wenn die Registry umgestellt ist. Bis dahin gelten die Rollen unter Administration › Benutzer; nur die Seiten im Menü «Sicherheitsprotokoll» richten sich schon danach.' }} Wird ein Konto unter Administration › Benutzer gesperrt, ruhen auch seine Zuweisungen; nach dem Entsperren hebt eine andere berechtigte Person die Kontosperre hier auf.</p>
                @if (! request()->routeIs('verwaltung.rechte.*'))
                    <details>
                        <summary>Was die Funktionen bedeuten</summary>
                        <dl>
                            @foreach (\App\Access\AccessFunctions::legend() as $key => $item)
                                <dt>{{ $item['label'] }} ({{ $key }})</dt><dd>{{ $item['hint'] }}</dd>
                            @endforeach
                        </dl>
                    </details>
                @endif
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
        {{-- die Seiten des Core nennen nur Kennungen: hier die Personen dazu --}}
        @php($people = $preparing ? \App\Access\AuditHoldArea::people($pending ?? [], $due ?? [], $account ?? null) : [])
        @if ($people !== [])
            <table>
                <caption>Personen auf dieser Seite</caption>
                <thead><tr><th scope="col">Kennung</th><th scope="col">Name</th><th scope="col">Bisherige Rolle</th></tr></thead>
                <tbody>
                @foreach ($people as $person)
                    <tr><th scope="row">{{ $person['id'] }}</th><td>{{ $person['name'] }}</td><td>{{ $person['role'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
        {{-- breite Tabellen scrollen in diesem Bereich, auch mit der Tastatur --}}
        <div class="rechte-inhalt" role="region" aria-labelledby="titel" tabindex="0">
            @yield('content')
        </div>
    </main>
</div>
</body>
</html>
