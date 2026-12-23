@extends('eduksx::access.layout')
@section('title', 'Rechte der Registry freigeben')
@section('content')
    <p>Neue und geänderte Rechte wirken erst nach dieser Freigabe. Die Datenverantwortung beantragt sie, eine zweite Person bestätigt. Solange die Registry nicht umgestellt ist, gelten die bisherigen Rollen.</p>
    @if ($conditions !== [])
        <h2>Vorher zu klären</h2>
        <p>{{ $blocked ? 'Bis dahin ist keine Freigabe möglich.' : 'Auf dieser Umgebung ist die Freigabe zum Erproben trotzdem möglich, nur mit erfundenen Daten.' }}</p>
        <ul>
            @foreach ($conditions as $number => $text)
                <li>Auflage {{ $number }}: {{ $text }}</li>
            @endforeach
        </ul>
    @endif
    @if (! $installed)
        <p>Es gibt noch keinen freigegebenen Stand. Den ersten hält die Einrichtung fest (DEPLOY.md).</p>
    @elseif (! $waiting)
        <p>Alles freigegeben, es wartet nichts.</p>
    @else
        <table>
            <caption>Was sich mit der Freigabe je Funktion ändert</caption>
            <thead>
            <tr><th scope="col">Funktion</th><th scope="col">Neue Rechte</th><th scope="col">Wegfallende Rechte</th></tr>
            </thead>
            <tbody>
            @foreach ($functions as $function => $change)
                <tr>
                    <th scope="row">{{ $function }}</th>
                    @foreach (['gained', 'lost'] as $side)
                        <td>
                            @if ($change[$side] === [])
                                –
                            @else
                                <ul>
                                    @foreach ($change[$side] as $label)
                                        <li>{{ $label }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if ($open !== null)
        <h2>Offener Antrag vom {{ \Illuminate\Support\Carbon::parse($open->created_at, 'UTC')->timezone('Europe/Zurich')->format('d.m.Y, H:i') }}</h2>
        @if ($outdated)
            <p>Die Rechte haben sich seither geändert. Bitte die Freigabe neu beantragen.</p>
        @elseif (! $decidable)
            <p>Eine zweite Person bestätigt den Antrag.</p>
        @endif
        @if ($decidable)
            @foreach (['bestaetigen' => 'Freigabe bestätigen', 'ablehnen' => 'Antrag ablehnen'] as $step => $label)
                @if ($step === 'ablehnen' || (! $outdated && ! $blocked))
                    <form method="post" action="{{ route('verwaltung.rechte.freigabe.decide', ['id' => $open->id, 'step' => $step]) }}">
                        @csrf
                        <button type="submit">{{ $label }}</button>
                    </form>
                @endif
            @endforeach
        @endif
    @endif
    @if ($requestable && $installed && $waiting && ! $blocked && ($open === null || $outdated))
        <form method="post" action="{{ route('verwaltung.rechte.freigabe.store') }}">
            @csrf
            <button type="submit">Freigabe beantragen</button>
        </form>
    @endif
@endsection
