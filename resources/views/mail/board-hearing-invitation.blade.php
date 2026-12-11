Guten Tag

@if ($changed)
Die Angaben zum Gesprächstermin haben sich geändert. Aktuelle Angaben:
@else
Sie sind zu folgendem Gespräch mit den Eltern zum Übertritt eingeladen:
@endif

Kind: {!! $childLabel !!}
Klasse: {!! $className !!}, {!! $schoolName !!}
Termin: {!! $scheduledLabel !!}
Ort: {!! $place !!}
Teilnehmende Sekundarschule: {!! implode(', ', $participants) !!}

Bei Fragen wenden Sie sich bitte an: {!! $contact !!}

Diese Mitteilung enthält keinen Link.

Freundliche Grüsse
{!! $school !!}
