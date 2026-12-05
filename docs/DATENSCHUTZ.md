# Datenschutz – EduKSX-Registry

Arbeitsgrundlage für den Datenschutz in diesem Projekt (aus der Start-Checkliste des GitHub-Blueprints). Sie hält
fest, was zu klären ist – sie ist **keine Aussage, dass das Projekt datenschutzkonform ist**. Jeder Punkt startet mit
Status **OFFEN** und wird erst nach Klärung durch Projektverantwortliche:r auf **BESCHLOSSEN** gesetzt (mit Datum und
Quelle bzw. Entscheid).

| Grundlage | Wert |
|---|---|
| Daten | besonders schützenswert |
| Schutzbedarf | vertraulich |
| Anwendbares Recht | IDG (Kanton Zürich) |

Werte ändern: `[datenschutz]` in `.github/blueprint.toml`.

> **DSFA bzw. Vorabkontrolle:** Wegen besonders schützenswerter Daten ist zu klären, ob eine Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nötig ist – dazu gibt es das Issue «Datenschutz: DSFA bzw. Vorabkontrolle klären».

## 1. Datenfluss

**Status: OFFEN**

- Welche Personendaten werden erhoben, von wem, zu welchem Zweck?
- Wo werden sie gespeichert (Server, Region, Anbieter) und wohin fliessen sie (Schnittstellen, Exporte, E-Mail)?
- Skizze oder Tabelle: Quelle → Verarbeitung → Ablage → Empfänger.

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

- Aufbewahrungsfrist je Datenart (gesetzliche Grundlage bzw. Archivpflicht).
- Wer löscht wann und wie (automatisch, von Hand)? Wie werden Löschungen nachgewiesen?
- Umgang mit Daten ausgetretener Personen und mit Testdaten.

## 3. Zugriffskonzept

**Status: OFFEN**

- Rollen und Rechte: wer sieht und ändert welche Daten?
- Anmeldung, Mehrfaktor, Protokollierung der Zugriffe.
- Administratorzugänge und Notfallzugriff.

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

- Welche externen Dienste (Hosting, E-Mail, Analyse, Bibliotheken mit Netzwerkzugriff) erhalten Daten?
- KI-Dienste: Werden Personendaten an KI-Dienste übermittelt? Wenn ja, mit welcher Rechtsgrundlage und welchem Vertrag
  (Auftragsbearbeitung, Datenstandort, keine Nutzung zum Training)?
- Verträge und Auftragsbearbeitungen sind festgehalten (Ablageort).

## 5. Backups und Wiederherstellung

**Status: OFFEN**

- Was wird wie oft gesichert, wo liegen die Sicherungen, wie lange werden sie aufbewahrt?
- Sind Sicherungen verschlüsselt? Wann wurde die Wiederherstellung zuletzt getestet?

## 6. Rechte der betroffenen Personen

**Status: OFFEN**

- Auskunft, Berichtigung, Löschung: Ablauf und zuständige Stelle.
- Information der betroffenen Personen (Datenschutzerklärung bzw. Hinweis in der Anwendung).

## 7. Textvorschläge (Administration, Signatur, Schulpflege)

**Status: OFFEN** – Vorschläge des Entwicklungsteams vom 2026-12-05 (#37) aus den Datenschutz-Auflagen 52–97; sie
gelten erst, wenn Projektverantwortliche:r sie bestätigt und die Datenschutzbeauftragte sie im Rahmen der DSFA geprüft
hat. Grundlagen: [KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) (U18–U35), [KONZEPT-ADMIN.md](KONZEPT-ADMIN.md).

**Zu § 1 Datenfluss (Vorschlag):** Die Schulgemeinden liefern die Listen der 6. Klassen; die Primar-Klassenlehrperson
erfasst mit den Eltern das Übertrittsformular; die Unterschriften laufen über Deepsign (DeepCloud AG, Hosting in der
Schweiz); das unterschriebene Formular wird verschlüsselt in registry abgelegt und über EduKSX-Connectors ins
Escola-Schülerdossier übertragen; bei Uneinigkeit erfasst die Sek die Überweisung an die Schulpflege und deren
Entscheid (Abteilung, Daten, Referenz – keine Begründung, keine Akten).

**Zu § 2 Aufbewahrung und Löschung (Vorschlag):** Tritt ein Kind nicht in die Sek Bülach ein, werden erweiterte
Personalien, AHV-Nummer und Rückseite sofort gelöscht. Die Rückseite wird spätestens am 31. Oktober des ersten
Sek-Jahres gelöscht. Das unterschriebene Formular wird 30 Tage nach der Übertragung nach Escola gelöscht, spätestens
6 Monate nach Ende der Runde. Bei Deepsign wird das Dokument nach dem Abholen aktiv gelöscht. Statistiken bleiben nur
als Zahlen mit Kleinzahlregel.

**Zu § 3 Zugriffskonzept (Vorschlag):** Die Verwaltung und die Administration sind nur mit zweitem Faktor erreichbar.
Administratorinnen und Administratoren sehen weder AHV-Nummer noch Rückseite, auch nicht als Zählung. Die Rollen
Schulleitung und Sonderpädagogik werden nur nach dem Vier-Augen-Prinzip vergeben; niemand kann sich selbst Rechte
geben. Bei Konten mit diesen Rollen und bei anderen Admin-Konten können Administratorinnen und Administratoren weder
E-Mail ändern noch Passwort oder zweiten Faktor zurücksetzen. Heikle Aktionen verlangen eine frische Bestätigung mit
dem zweiten Faktor (höchstens 10 Minuten alt). In Test und Produktion gibt es kein Super-Admin-Konto mit Zugriff auf
AHV-Nummer oder Rückseite. Rollenänderungen, Sperren und Zurücksetzen werden im Sicherheitsprotokoll festgehalten und
der betroffenen Person per E-Mail mitgeteilt.

**Zu § 4 Drittanbieter (Vorschlag):** Deepsign (Unterschriften, Auftragsbearbeitung nach § 25 IDV, Vertrag
ausstehend) und Escola (Schülerdossier, Vertrag ausstehend). Die Einstellung «Ansicht» und «hell/dunkel» wird nur im
Browser gespeichert (feste Werte, kein Cookie, keine Personendaten).

**Zu § 5 Backups (Vorschlag):** Die Administration zeigt Sicherungen nur als Liste (Datum, Grösse, Status); Herunterladen
und Wiederherstellen sind nur auf dem Server durch den Betrieb möglich.

**Zu § 6 Information (Vorschlag, Elterninformation):** «Die Sekundarschule Bülach bearbeitet für den Übertritt Ihres
Kindes die Angaben aus dem Übertrittsformular. Sie unterschreiben das Formular digital über Deepsign; dazu erhalten Sie
eine E-Mail und einen Code auf Ihr Mobiltelefon. Das unterschriebene Formular wird im Schülerdossier der Sekundarschule
abgelegt. Angaben zu sonderpädagogischen Massnahmen sehen nur die Schulleitung und die Fachpersonen Sonderpädagogik.»

## Entscheide

| Datum | Punkt | Entscheid | Quelle |
|---|---|---|---|
| | | | |
