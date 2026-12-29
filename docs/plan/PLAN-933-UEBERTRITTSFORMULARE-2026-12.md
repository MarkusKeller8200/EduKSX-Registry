# Plan #933: Übertrittsformulare selbst hochladen und bearbeiten

Freigabe Projektverantwortliche:r am 29.12.2026 («Freigeben und umsetzen»). Entscheid U146, Auflagen 2331–2340.

## Stand

| Punkt | Status |
|---|---|
| Ablage, Prüfung der Datei, Fassungen | Im Test |
| Ausfüllen, Drucken und Unterschreiben mit der festgehaltenen Fassung | Im Test |
| Übersicht, Editor, Beispiel, Freigabe in «Campus» und «Klassisch» | Im Test |
| Klärung der Schule: eigene Formulare für die Entscheide (#45) | Offen |

## Ziel

Die vier Formulare V8 (Personaldaten, Zuteilungsentscheid 1 und 2, Fördermassnahmen; U114) lassen sich unter Übertritt ›
Übertrittsformulare als PDF hochladen; Registry legt die Einträge als Felder darüber (Technik U26 bleibt).

## Datenmodell

Neue Tabelle `form_templates` (je Organisation, keine Personendaten vorgesehen):

| Feld | Bedeutung |
|---|---|
| `document` | `personaldaten`, `ze1`, `ze2`, `rueckseite` (CHECK) |
| `version`, `released_at` | leer = Entwurf; höchstens ein Entwurf je Dokument (partieller UNIQUE), Nummer fortlaufend je Dokument |
| `withdrawn_at` | gelöschte Fassung: Inhalt, Prüfsumme und Felder leer, Nummer und Tag bleiben, solange ein Blatt darauf verweist |
| `content`, `sha256` | bereinigtes PDF als Base64; beide leer = mitgelieferter Hintergrund |
| `layout` | JSON: Stellen in mm je Seite (`fields`, `signatures`, `code`) und bewusst weggelassene Felder (`omitted`); leer = Standard |
| `lock_version` | gegen gleichzeitiges Bearbeiten |

`document_codes.form_template_id` (nullable, zusammengesetzter FK mit Organisation und Dokument): Fassung, mit der das Blatt gedruckt wurde; leer = Standard. Bestehende
Zeilen bleiben leer, das ist richtig: Vorher gab es nur den Standard.

Geltende Fassung: die zuletzt freigegebene; ohne eine der Standard. «Standard wiederherstellen» gibt eine Zeile ohne `content` und
`layout` frei. Es bleiben die letzten 10 freigegebenen Fassungen je Dokument und alle, auf die ein Dokumentcode verweist.

## Welche Fassung erhält ein Kind?

1. Das Dokument ist vor Ort, digital oder auf Papier unterschrieben: die Fassung des unterschriebenen Blatts (`document_codes.signed_at`).
2. Sonst: Es gibt einen Dokumentcode für den heutigen Stand: dessen Fassung (erneut drucken ergibt dasselbe Blatt).
3. Sonst die geltende Fassung.

Die Unterschrift vor Ort legt den Code an (heute erst beim Drucken), damit die Fassung feststeht. Die Seite schickt die gezeigte
Fassung mit; ist inzwischen eine neue freigegeben, wird nicht unterschrieben, sondern neu geladen.

## Hochladen

- Nur PDF bis 5 MB, genau zwei Seiten, A4 hoch (±2 mm), ohne Passwort.
- Gespeichert wird nie die hochgeladene Datei, sondern ein neu geschriebenes PDF nur mit den Seiteninhalten: ohne Formularfelder,
  Skripte, Anhänge, Links und Metadaten (Name der Verfasserin). Lässt sich die Datei nicht so einlesen, wird sie abgelehnt.
- Abgelehnt werden auch Befehle für DeepSign und Text, den die Prüfung nicht lesen kann.
- Der Browser liest die Formularfelder (pdf.js, gebündelt) und schlägt Stellen vor; der Server prüft alles unabhängig davon.

## Felder

- Je Dokument nur die Felder, die das mitgelieferte Formular schon kennt (feste Liste). Ein Entscheid kann so keine zusätzlichen
  Angaben erhalten, und die Rechte (`FormsV8::limit`, `protect`) gelten unverändert, weil sie über die Schlüssel laufen.
- Dokumentcode auf beiden Seiten und alle Unterschriftsfelder sind Pflicht und liegen frei (keine Überdeckung).
- Freigeben erst, wenn jedes Feld platziert oder bewusst weggelassen ist. Pflichtangaben lassen sich nicht weglassen.
- Bei einem eigenen PDF bestätigt die Schule zudem: leer, keine Fragen nach AHV-Nummer, Gesundheit oder Konfession, bei Entscheiden kein Hinweis auf
  die Fördermassnahmen.
- Entwürfe verschwinden nach 90 Tagen ohne Änderung.

## Rechte und Nachweis

Übersicht, Vorschau und leere Formulare: `transition_rounds.write`. Bearbeiten: `settings.write`; Hochladen, Freigeben, Verwerfen
mit frischem zweitem Faktor. Sicherheitsprotokoll `settings.updated` nur mit Dokument, Aktion, Fassung und Prüfsumme. Vorschau nur mit
erfundenen Angaben, nie mit einem Kind.

## Oberfläche

`/verwaltung/formulare` (Übersicht), `/verwaltung/formulare/{document}` (Editor), in «Campus» und «Klassisch». Bedienung mit Maus,
Tastatur (Pfeiltasten) und Zahlenfeldern.
