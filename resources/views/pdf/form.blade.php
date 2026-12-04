@php
    /** @var \App\Models\TransitionStudent $student */
    $class = $student->transitionClass;
    $box = fn (bool $checked): string => $checked ? '☒' : '☐';
    $date = fn ($value): string => $value ? \Illuminate\Support\Carbon::parse($value)->format('d.m.Y') : '';
    $guardian = fn (int $position) => $student->guardians->firstWhere('position', $position);
@endphp
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <title>Übertritt Primarstufe – Sekundarstufe</title>
    <style>
        @page { margin: 14mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #000; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        h2 { font-size: 10.5pt; margin: 5mm 0 2mm; border-bottom: 0.6pt solid #000; padding-bottom: 1mm; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1mm 1.5mm; border: 0.4pt solid #777; }
        td.label { width: 32%; color: #333; }
        .sign { height: 15mm; }
        .small { font-size: 8pt; color: #333; }
        .head { font-size: 8pt; }
        .page2 { page-break-before: always; position: relative; height: 265mm; }
        .sigpage { position: absolute; left: 0; top: 0; width: 100%; height: 100%; }
        .sigbox { position: absolute; border: 0.6pt solid #000; }
        .siglabel { position: absolute; left: 1mm; bottom: 0.5mm; font-size: 7pt; color: #333; }
    </style>
</head>
<body>
    <p class="head">Schulgemeinden Bachenbülach, Bülach, Hochfelden, Höri, Winkel · Sekundarschule Bülach · Schulverwaltung, Bahnhofstrasse 3, 8180 Bülach</p>
    <h1>Übertritt Primarstufe – dreiteilige Sekundarschule</h1>
    <p class="small">Schule: {{ $class->school->name }} · Klasse: {{ $class->name }} · Klassenlehrperson(en): {{ $class->teachers->map(fn ($t) => $t->given_name.' '.$t->family_name)->implode(', ') }}</p>

    <h2>Personalien</h2>
    <table>
        <tr><td class="label">Name, Vorname</td><td>{{ $student->family_name }}, {{ $student->given_name }}</td></tr>
        <tr><td class="label">Geburtsdatum</td><td>{{ $student->born_on->format('d.m.Y') }}</td></tr>
        <tr><td class="label">AHV-Nummer</td><td>{{ $ssn }}</td></tr>
        @if ($personal)
        <tr><td class="label">Nationalität / Erstsprache</td><td>{{ $student->nationality_code }} / {{ $student->first_language_code }}</td></tr>
        <tr><td class="label">Adresse</td><td>{{ $student->street_address }}, {{ $student->postal_code }} {{ $student->locality }}</td></tr>
        <tr><td class="label">Telefon</td><td>{{ $student->phone }}</td></tr>
        @foreach ([1, 2] as $position)
            @php($g = $guardian($position))
            <tr><td class="label">Erziehungsberechtigte Person {{ $position }}</td><td>@if ($g){{ $g->relationship_type->label() }}: {{ $g->first_name }} {{ $g->last_name }} · E-Mail {{ $g->email }} · Mobile {{ $g->mobile_phone }}@endif</td></tr>
        @endforeach
        @endif
    </table>

    <h2>Zuteilungsentscheid 1</h2>
    <p>Gestützt auf die Gesamtbeurteilung, welche die schulischen Leistungen in allen Fächern, das Arbeits-, Lern- und Sozialverhalten sowie die Persönlichkeit des Kindes berücksichtigt, empfiehlt die Klassenlehrperson die Zuteilung in die Sekundarschule der Abteilung
        @foreach ($divisions as $division) {{ $box($first?->division === $division->value) }} {{ $division->value }} @endforeach</p>
    <p>Das Kind ist angemeldet für: {{ $box((bool) $form?->is_registered_gymnasium) }} Gymnasium {{ $box((bool) $form?->is_registered_private_school) }} Privatschule</p>
    <p class="small">Für sonderpädagogische Massnahmen bitte Rückseite ausfüllen.</p>
    <p>Ort und Datum: {{ $first?->decided_place }} {{ $date($first?->decided_on) }} · Unterschrift Klassenlehrperson: Seite 2</p>

    <h2>Elterngespräch</h2>
    <p>Der Zuteilungsentscheid wurde den Eltern am {{ $date($first?->conversation_held_on) }} erläutert und begründet.</p>
    <p>{{ $box($first?->parent_consent === $agreed) }} Die Eltern sind einverstanden.<br>
        {{ $box($first?->parent_consent === $disagreed) }} Die Eltern sind nicht einverstanden. Sie verlangen eine Aussprache mit Lehrpersonen der Sekundarschule und der Schulleitung der Primarschule (Elterngespräch bei Uneinigkeit).</p>
    <p>Ort und Datum: {{ $first?->parents_declared_place }} {{ $date($first?->parents_declared_on) }} · Unterschriften Klassenlehrperson und Eltern: Seite 2</p>
    <p class="small">Angaben zu Stütz- und Fördermassnahmen / Nachteilsausgleich siehe Rückseite (separates Dokument). Erstellt am {{ now()->format('d.m.Y H:i:s') }}.</p>

    <div class="page2">

    @if ($second)
        <h2>Elterngespräch bei Uneinigkeit und Zuteilungsentscheid 2</h2>
        <p>Zweites Gespräch am {{ $date($second->conversation_held_on) }}, anwesend Vertretung der Sek-Lehrerschaft ({{ $second->secondary_teacher_name }}) und Schulleitung Primarschule ({{ $second->school_head_name }}).</p>
        <p>Antrag auf Abteilung @foreach ($divisions as $division) {{ $box($second->division === $division->value) }} {{ $division->value }} @endforeach</p>
        <p>{{ $box($second->parent_consent === $agreed) }} Die Eltern sind einverstanden.<br>
            {{ $box($second->parent_consent === $disagreed) }} Die Eltern sind nicht einverstanden. Sie verlangen einen Entscheid durch die Sekundarschulpflege.</p>
        <p>Ort und Datum: {{ $second->decided_place }} {{ $date($second->decided_on) }}</p>
    @else
        <h2>Unterschriften</h2>
    @endif
        @include('pdf.signatures')
    </div>
</body>
</html>
