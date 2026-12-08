Guten Tag

@if ($changed)
Die Angaben zum zweiten Übertrittsgespräch haben sich geändert. Geänderte Angaben:
@else
Für das zweite Übertrittsgespräch ist folgender Termin geplant:
@endif

Kind: {!! $childLabel !!}
Klasse: {!! $className !!}, {!! $schoolName !!}
Termin: {!! $scheduledLabel !!}
Ort: {!! $place !!}
Lehrperson Sekundarschule: {!! $secondaryTeacher !!}

Die Klassenlehrperson lädt die Eltern ein. Bei Fragen wenden Sie sich bitte an: {!! $contact !!}

Diese Mitteilung enthält keinen Link.

Freundliche Grüsse
{!! $school !!}
