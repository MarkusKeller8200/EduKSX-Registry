# Claude – Einstieg in EduKSX-Registry

Bitte zuerst [`AGENTS.md`](AGENTS.md) lesen: Regeln, Freigaben und Leitplanken gelten für alle KI-Agenten.

Danach den Stand übernehmen:

1. [`docs/UEBERGABE.md`](docs/UEBERGABE.md) › «Start nächster Chat» – was offen ist, worauf zu achten ist.
2. [`docs/PROJEKTSTAND.md`](docs/PROJEKTSTAND.md) – tatsächlicher Umsetzungsstand.
3. Die passende `docs/KONZEPT-*.md` für den Bereich, an dem gearbeitet wird.

Konzepte sind Entscheidungsgrundlagen, keine pauschale Freigabe: Punkte mit Status **OFFEN** oder **ZU PRÜFEN**
werden vor der Umsetzung geklärt. Antworten auf Deutsch.

<!-- blueprint:team -->
## Entwicklungsteam

Die Rollen liegen als Subagents in `.claude/agents/`: `product-owner`, `architect`, `database-designer`, `ui-designer`, `developer`, `tester`, `reviewer`, `privacy-reviewer` und `doc-writer`. Der Hauptchat ist die Teamleitung: Er verteilt die Arbeit, legt Issues an, holt pro Issue nur die nötigen Rollen dazu und fasst zusammen. Freigaben erteilt nur Projektverantwortliche:r.

Ablauf je Issue: `product-owner` (Story, Akzeptanzkriterien) → `architect` + `database-designer` + `ui-designer` (Plan; Datenbank bzw. Oberfläche nur, wenn betroffen) → `privacy-reviewer` (prüft den Plan, wenn Personendaten betroffen sind) → Freigabe durch Projektverantwortliche:r → `developer` (Umsetzung) → `tester` (Tests, Akzeptanzkriterien) → `reviewer` + `privacy-reviewer` + `ui-designer` + `database-designer` (Prüfung vor jedem Abschluss) → `doc-writer` (Doku, Übergabe).

Der `privacy-reviewer` (IDG Kanton Zürich) ist Pflicht, sobald ein Issue Personendaten, Anmeldung, Rechte, Protokolle, Exporte, Schnittstellen oder externe Dienste berührt. Ohne sein Urteil «unbedenklich» bzw. erfüllte Auflagen gilt eine solche Arbeit nicht als fertig.

Fragen zu Tabellen, Feldern, Indizes und Migrationen gehen an den `database-designer`, Fragen zu Abläufen, Bildschirmen, Texten und Barrierefreiheit an den `ui-designer`.
<!-- /blueprint:team -->
