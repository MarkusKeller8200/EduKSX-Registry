@php
    $box = fn (bool $checked): string => $checked ? '☒' : '☐';
    $date = fn ($value): string => $value ? \Illuminate\Support\Carbon::parse($value)->format('d.m.Y') : '';
@endphp
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <title>Übertritt – Sonderpädagogische Massnahmen</title>
    <style>
        @page { margin: 14mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #000; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        h2 { font-size: 10.5pt; margin: 5mm 0 2mm; border-bottom: 0.6pt solid #000; padding-bottom: 1mm; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 1mm 1.5mm; border: 0.4pt solid #777; text-align: left; }
        .sign { height: 15mm; }
        .small { font-size: 8pt; color: #333; }
        .page2 { page-break-before: always; position: relative; height: 265mm; }
        .sigpage { position: absolute; left: 0; top: 0; width: 100%; height: 100%; }
        .sigbox { position: absolute; border: 0.6pt solid #000; }
        .siglabel { position: absolute; left: 1mm; bottom: 0.5mm; font-size: 7pt; color: #333; }
    </style>
</head>
<body>
    <h1>Sonderpädagogische Massnahmen (Ist-Zustand 6. Klasse)</h1>
    <p class="small">{{ $student->family_name }}, {{ $student->given_name }} · Klasse {{ $student->transitionClass->name }}, {{ $student->transitionClass->school->name }} · vertraulich</p>
    <table>
        <tr><th>Massnahme</th><th>seit</th><th>Person</th><th>Empfehlung</th></tr>
        @forelse ($measures as $measure)
            <tr>
                <td>{{ $types::tryFrom($measure->measure_type)?->label() ?? $measure->measure_type }} {{ $measure->detail }}</td>
                <td>{{ $measure->started_in }}</td>
                <td>{{ $measure->provider_name }}</td>
                <td>{{ $measure->recommendation ? $recommendations::tryFrom($measure->recommendation)?->label() : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="4">Keine Massnahmen.</td></tr>
        @endforelse
    </table>
    <h2>Nachteilsausgleich</h2>
    <p>{{ $box((bool) $form?->disadvantage_compensation) }} {{ $form?->disadvantage_compensation_note }}</p>
    <h2>Beim Übertritt sollte auf Folgendes besonderes Augenmerk gelegt werden</h2>
    <p>{{ $box((bool) $form?->special_attention) }} {{ $form?->special_attention_note }}</p>
    <p class="small">Die Sekundarschule Bülach hat keine Kenntnis von in der Primarschule bereits hinterlegten Angaben.</p>
    <p>Datum Lehrperson(en) 6. Klasse: {{ $date($form?->special_needs_teacher_signed_on) }} · «Wir bestätigen die Vollständigkeit der obenstehenden Angaben» – Datum Eltern: {{ $date($form?->parents_confirmed_completeness_on) }} (Unterschriften Seite 2)</p>
    <h2>Bemerkungen</h2>
    <p>{{ $form?->remarks }}</p>
    <p>Ort und Datum: {{ $form?->remarks_signed_place }} {{ $date($form?->remarks_signed_on) }} · Unterschrift Klassenlehrperson: Seite 2</p>
    <h2>Einsicht in Abklärungsakten</h2>
    <p class="small">Die Eltern nehmen zur Kenntnis, dass Informationen zu bisherigen Stütz- und Fördermassnahmen (Abklärungsberichte, Verlaufsberichte, Förderpläne, Stellungnahmen der Lehrperson oder des SPD, Vereinbarungen zum Nachteilsausgleich) an zuständige Lehrpersonen, Schulleitungen oder Behördenvertreter weitergegeben werden.</p>
    <p>Datum: {{ $date($form?->records_access_acknowledged_on) }} · Unterschrift Eltern: Seite 2</p>
    <p class="small">Einteilungsgesuche: Gut begründete Wünsche bitte schriftlich bis zur Frist der Einschulung an die Sekundarschule. Erstellt am {{ now()->format('d.m.Y H:i:s') }}.</p>

    <div class="page2">
        <h2>Unterschriften – Sonderpädagogische Massnahmen</h2>
        @include('pdf.signatures')
    </div>
</body>
</html>
