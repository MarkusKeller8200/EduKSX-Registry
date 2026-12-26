{{--
    Seite «Vorschläge» (#322 M10). Ersetzt die Ansicht des Core: zeigt Namen statt Kennungen und die Bezeichnungen der
    Registry, der Geltungsbereich ist immer die ganze Schule. Bei jedem Core-Update mit dem Original abgleichen.
--}}
@extends('eduksx::access.layout')
@section('title', 'Vorschläge aus den bisherigen Rollen')
@section('content')
    <p>Jede bisherige Rolle wird einzeln bestätigt oder abgelehnt. Nichts gilt von selbst. Nicht entschiedene Vorschläge verfallen nach {{ $days }} Tagen. Funktionen mit besonders schützenswerten Angaben genehmigt danach eine zweite Person unter «Zuweisungen».</p>
    <p>«Lesen» und «Sonderpädagogik» stehen nicht hier: Für diese Personen wählen Sie die passende Funktion unter «Zuweisungen».</p>
    @forelse ($proposals as $item)
        @php
            $account = $accounts->get($item['subject']);
            $primary = in_array($item['role'], \App\Access\AccessFunctions::PRIMARY, true);
        @endphp
        <section aria-labelledby="v-{{ $item['id'] }}">
            <h2 id="v-{{ $item['id'] }}">{{ $account?->name ?? 'Gelöschtes Konto' }}: {{ \App\Access\AccessFunctions::label($item['role']) }}</h2>
            <p>
                {{ $account?->email }}@if ($account?->municipality !== null) · Schulgemeinde: {{ $account->municipality->name }}@endif
                · Bisherige Rolle: {{ \App\Access\RoleTakeover::label($item['previous_role']) }}
                · Verfällt am {{ $item['expires_at']->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('d.m.Y') }}
            </p>
            <form method="post" action="{{ route('eduksx.access.proposal.decide', ['id' => $item['id'], 'step' => 'bestaetigen']) }}">
                @csrf
                <input type="hidden" name="bereich_typ" value="{{ \App\Access\AuditHoldArea::SCOPE }}">
                <p>
                    <label for="b-{{ $item['id'] }}">Gültig bis{{ $primary ? '' : ' (leer: bis auf Weiteres, jährlich überprüft)' }}</label>
                    <input type="date" id="b-{{ $item['id'] }}" name="gueltig_bis" @if ($primary) required max="{{ $end->format('Y-m-d') }}" value="{{ $end->format('Y-m-d') }}" @endif>
                </p>
                <p>
                    <label for="g-{{ $item['id'] }}">Grundlage: Geschäfts- oder Beschlussnummer, ohne Namen</label>
                    <input type="text" id="g-{{ $item['id'] }}" name="grundlage" maxlength="200" autocomplete="off" @required($primary || in_array($item['role'], \App\Access\AccessFunctions::elevated(), true))>
                </p>
                <button type="submit" id="vs-{{ $item['id'] }}" aria-labelledby="vs-{{ $item['id'] }} v-{{ $item['id'] }}">Bestätigen</button>
            </form>
            <form method="post" action="{{ route('eduksx.access.proposal.decide', ['id' => $item['id'], 'step' => 'ablehnen']) }}">
                @csrf
                <button type="submit" id="va-{{ $item['id'] }}" aria-labelledby="va-{{ $item['id'] }} v-{{ $item['id'] }}">Ablehnen</button>
            </form>
        </section>
    @empty
        <p>Es sind keine Vorschläge offen.</p>
    @endforelse
@endsection
