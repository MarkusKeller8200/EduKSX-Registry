Guten Tag {!! $accountName !!}

@if ($reminder)
Die Liste der 6. Klassen der Primarschulgemeinde {!! $municipality !!} für «{!! $roundName !!}» fehlt noch. Bitte laden Sie sie bis {!! $dueOn !!} hoch.
@else
Die Schulverwaltung der {!! $school !!} bittet Sie, für «{!! $roundName !!}» die Liste der 6. Klassen der Primarschulgemeinde {!! $municipality !!} bis {!! $dueOn !!} hochzuladen (Schülerinnen und Schüler, Erziehungsberechtigte, Klassenlehrpersonen mit E-Mail-Adresse und Klassenbezeichnung).
@endif

Zur Übersicht Ihrer Aufträge (Anmeldung mit Ihrem Konto): {!! $link !!}

Bei Fragen: {!! $contact !!}

Freundliche Grüsse
{!! $school !!}
