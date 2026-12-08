Guten Tag {!! $accountName !!}

@if ($roundName !== null)
Die Schulverwaltung der {!! $school !!} bittet Sie, für «{!! $roundName !!}» die Liste der 6. Klassen der Primarschulgemeinde {!! $municipality !!} bis {!! $dueOn !!} hochzuladen (Schülerinnen und Schüler, Erziehungsberechtigte, Klassenlehrpersonen mit E-Mail-Adresse und Klassenbezeichnung).

Dafür wurde ein persönliches Konto für Sie angelegt. Bitte setzen Sie über diesen Link Ihr Passwort:
@else
Für Sie wurde ein persönliches Konto eingerichtet, mit dem Sie für die Primarschulgemeinde {!! $municipality !!} die Listen der 6. Klassen an die {!! $school !!} liefern. Bitte setzen Sie über diesen Link Ihr Passwort:
@endif

{!! $link !!}

Der Link gilt bis {!! $validUntil !!} und nur einmal. Beim ersten Anmelden richten Sie den zweiten Faktor mit einer Authenticator-App ein. Danach finden Sie nach jeder Anmeldung die Übersicht Ihrer Aufträge. Bitte leiten Sie diese E-Mail nicht weiter; das Konto ist nur für Sie.

Haben Sie kein Konto erwartet? Dann ignorieren Sie diese E-Mail und melden Sie sich bei: {!! $contact !!}

Freundliche Grüsse
{!! $school !!}
