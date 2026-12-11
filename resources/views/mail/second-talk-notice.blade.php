Guten Tag

@if ($changed)
Die Angaben zum zweiten Übertrittsgespräch haben sich geändert. Aktuelle Angaben:
@elseif ($scheduledLabel === null && $audience === 'secondary')
Sie sind als Lehrperson der Sekundarschule für ein zweites Übertrittsgespräch vorgesehen:
@elseif ($scheduledLabel === null)
Für das zweite Übertrittsgespräch ist folgende Lehrperson der Sekundarschule vorgesehen:
@elseif ($byTeacher)
Die Klassenlehrperson hat den Termin für das zweite Übertrittsgespräch festgelegt:
@else
Für das zweite Übertrittsgespräch ist folgender Termin geplant:
@endif

Kind: {!! $childLabel !!}
Klasse: {!! $className !!}, {!! $schoolName !!}
@if ($scheduledLabel !== null)
Termin: {!! $scheduledLabel !!}
Ort: {!! $place !!}
@else
Termin: wird von der Klassenlehrperson festgelegt
@endif
Lehrperson Sekundarschule: {!! $secondaryTeacher !!}

@if ($audience === 'secondary')
@if (count($contacts) > 0)
Klassenlehrperson für das Vorgespräch:
@foreach ($contacts as $line)
- {!! $line !!}
@endforeach

@endif
@if ($scheduledLabel === null)
Die Klassenlehrperson nimmt für ein Vorgespräch mit Ihnen Kontakt auf. Dabei suchen Sie gemeinsam mögliche Termine; die Klassenlehrperson lädt die Eltern ein und trägt den Termin ein.
@else
Die Klassenlehrperson lädt die Eltern ein.
@endif
@else
@if (count($contacts) > 0)
Kontakt der Lehrperson Sekundarschule für das Vorgespräch:
@foreach ($contacts as $line)
- {!! $line !!}
@endforeach

@endif
@if ($scheduledLabel === null)
Bitte nehmen Sie für das Vorgespräch Kontakt auf, laden Sie die Eltern ein und tragen Sie den vereinbarten Termin auf der Seite des Kindes ein.
@else
Die Klassenlehrperson lädt die Eltern ein.
@endif
@endif
Bei Fragen wenden Sie sich bitte an: {!! $contact !!}

Diese Mitteilung enthält keinen Link.

Freundliche Grüsse
{!! $school !!}
