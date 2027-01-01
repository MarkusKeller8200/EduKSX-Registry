# Plan: Benutzerverwaltung für alle Personen mit Anmeldung (#1051)

Entscheid Projektverantwortliche:r, 01.01.2027 (Kachel): Alle Personen, die sich anmelden können, stehen in der
Benutzerverwaltung, in eigenen Registern. Bei den Eltern wird das Kind nicht genannt. Umsetzung freigegeben.

## Ausgangslage

Administration › Benutzer (`UserController::index`, Recht `users.manage`) zeigt Konten der Sekundarschule und der
Primarschulverwaltungen, ohne Suche und Filter. Klassenlehrpersonen melden sich mit persönlichem Link (`AccessLink`) oder über
EduKSX-Ident (`TransitionAssignmentBinding`) an, Eltern mit Link und Code (`ParentAccess`). Ihre Seiten sind die Klassen des
Übertritts, «Zugänge im Übertritt» und «Elternzugänge» je Einschulung. Die Administration hat diese Rechte heute schon
(`invitations.write`, `transition_assignments.grant`, `parent_access.write`).

## Lösung

| Punkt | Inhalt | Status |
| --- | --- | --- |
| Register «Konten» | `/admin/benutzer` wie heute, dazu Suche nach Name und E-Mail sowie Filter nach Rolle und Zustand, im Browser (die Liste ist schon geladen) | Im Test |
| Register «Klassenlehrpersonen» | `/admin/benutzer/klassenlehrpersonen`; Rechte `users.manage` und `invitations.write`. Je Lehrperson und Klasse: Name, E-Mail, Klasse, Schulhaus, Einschulung, Anmeldeweg (Link oder EduKSX-Ident), Zustand. Nur wer einen Link oder eine Bindung hat. Zugänge über Ident nur mit `transition_assignments.grant`. Aktionen: entsperren, widerrufen (eigene Routen des Registers, gleicher Dienst), Weg zur Klasse bzw. zu «Zugänge im Übertritt» | Im Test |
| Register «Eltern» | `/admin/benutzer/eltern`; Rechte `users.manage` und `parent_access.write`, nur mit eingeschaltetem Elternzugang (sonst 404). Name der Person, Einschulung, Zustand. Ohne Kind, Klasse, Schulhaus und E-Mail. Aktion nur «Zugang öffnen»: führt auf die Seite «Elternzugänge» der Einschulung (Kennung im Fragment), dort steht das Kind, und dort wird gehandelt | Im Test |
| Ohne Eintrag | Personen mit Vermerk «kein Elternzugang» oder ohne elterliche Sorge: Sie können sich nicht anmelden, und der Vermerk sagt etwas über die Familie. Hinweis ohne Anzahl. Ebenso abgeschlossene Einschulungen und Notfallkonten | Im Test |
| Suche | Klassenlehrpersonen und Eltern per POST, seitenweise (50); der Suchtext steht nie in Adresse oder Protokoll | Im Test |
| Protokoll | `accounts.directory_viewed` mit Register, ob gesucht wurde, Filter, Seite und Anzahl; nie Namen oder Suchtext | Im Test |
| Schutz der Seiten | `TransitionHeaders` und `EncryptHistoryMiddleware` wie bei «Personen und Auskunft»; kein Export | Im Test |
| Zweiter Faktor | Register «Eltern» sowie Entsperren und Widerrufen aus dem Register: frische Bestätigung, gilt 60 Minuten (Empfehlung). Auf den bestehenden Klassenseiten noch ohne | Offen (Kacheln bei Projektverantwortliche:r) |
| Zustand | «Nutzbar», «Gesperrt», «Widerrufen», «Nicht nutzbar»; keine Angabe, ob sich jemand schon angemeldet hat | Im Test |
| Prüfung | privacy-reviewer am Plan und an der Umsetzung: «mit Auflagen», nichts blockierend (Auflagen 2650–2652) | Erledigt |

Keine Migration, keine neuen Felder, kein neues Recht.
