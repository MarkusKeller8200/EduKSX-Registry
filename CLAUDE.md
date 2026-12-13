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

- **Subagents** in `.claude/agents/` (eigener Kontext, eingeschränkte Rechte, unabhängiger Blick): `architect`, `database-designer`, `tester`, `reviewer` und `privacy-reviewer`.
- **Skills** in `.claude/skills/` (Wissen und Abläufe, nur bei Bedarf geladen): `user-story`, `idg-zh-datenschutz`, `db-standards`, `ui-richtlinien` und `doku-nachfuehren`.

Der Hauptchat ist Teamleitung und Umsetzung zugleich: Er legt Issues an, schreibt den Code, holt pro Issue nur die nötigen Subagents dazu und fasst zusammen. Subagents können einander nicht aufrufen; Rückfragen zwischen ihnen laufen über den Hauptchat. Kleine Issues brauchen keine Planungsrollen. Freigaben erteilt nur Projektverantwortliche:r.

Ablauf je Issue: Story nach Skill `user-story` → bei grösseren Vorhaben `architect` + `database-designer` (Plan; Datenbank nur, wenn betroffen) → `privacy-reviewer` (prüft den Plan, wenn Personendaten betroffen sind) → Freigabe durch Projektverantwortliche:r → Umsetzung im Hauptchat → `tester` (Tests, Akzeptanzkriterien) → `reviewer` + `privacy-reviewer` (Prüfung vor jedem Abschluss) → Doku nach Skill `doku-nachfuehren`.

Der `privacy-reviewer` (IDG Kanton Zürich) ist Pflicht, sobald ein Issue Personendaten, Anmeldung, Rechte, Protokolle, Exporte, Schnittstellen oder externe Dienste berührt. Ohne sein Urteil «unbedenklich» bzw. erfüllte Auflagen gilt eine solche Arbeit nicht als fertig.

Tabellen, Felder und Migrationen folgen dem Skill `db-standards`, Oberflächen dem Skill `ui-richtlinien` und Personendaten schon beim Entwerfen dem Skill `idg-zh-datenschutz`.
<!-- /blueprint:team -->
