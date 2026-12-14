{!! $greeting !!}

@if ($changed)
Der Termin hat sich geändert.

@endif
@if ($intro)
{!! $intro !!}
@else
Wir laden Sie zum Gespräch über den Übertritt in die Sekundarstufe ein.
@endif

@if ($appointment)
Termin: {!! $appointment !!}
@elseif ($canChoose)
Bitte wählen Sie online einen Termin.
@else
Die Klassenlehrperson teilt Ihnen den Termin mit.
@endif

Im Elternzugang sehen Sie den Ort, können Angaben prüfen und vor dem Gespräch eine Rückmeldung geben:
{!! $link !!}
@if ($provisional)

Im Elternzugang sehen Sie zudem die provisorische Zuteilung der Klassenlehrperson. Massgebend ist der Zuteilungsentscheid nach dem Gespräch.
@endif

Zum Anmelden brauchen Sie zusätzlich den Code vom Brief der Schule. Der Code steht nie in einer E-Mail.

Der Link gilt bis {!! $validUntil !!}. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.

Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.

Freundliche Grüsse
Ihre Schule
