# Plan #322, Teil 5: Herkunft, Verständigung und Aufenthalt nach Zweck trennen

Grundlage: EduKSX-Architektur DB-E36, `KONZEPT-DB-GUIDELINE` B2b RS7 bis RS9 (#355, entschieden am 23.12.2026). Setzt die
Auflagen 1349, 1352 und 1357 ([DATENSCHUTZ](../DATENSCHUTZ.md)) um. Ohne sie lässt sich das Manifest mit echten Daten nicht
freigeben. Fortsetzung von [PLAN-322-ROLLENMODELL](PLAN-322-ROLLENMODELL-2026-12.md).

Datenschutzprüfung vom 23.12.2026: mit Auflagen 1419–1424, Befunde eingearbeitet.

Status dieses Plans: **In Arbeit** – freigegeben am 23.12.2026 (Kachel «Ja, Nationalität bleibt im Formular»). Für das Formular
gelten RS10 und RS11 (DB-E37, EduKSX-Architektur #368, entschieden am 23.12.2026).

## 1. Stand heute

| Gruppe | Felder | Ablage | Leserecht heute |
| --- | --- | --- | --- |
| Verständigung | Erstsprache (Code und Wortlaut), Umgangssprache | `transition_students`, `transition_student_details.personal` | Code: `read_protected`; Umgangssprache: `read_personal` |
| Herkunft | Nationalität (Code und Wortlaut), Heimatort, Herkunftsland | ebenso | Code: `read_protected`; Heimatort, Herkunftsland: `read_personal` |
| Aufenthalt | Aufenthaltsbewilligung | `transition_student_details.personal` | `read_personal` |

Klassenlehrpersonen lesen und schreiben über ihren Link Nationalität, Erstsprache und AHV-Nummer der eigenen Klasse, ohne Recht
aus dem Manifest. Der Dolmetschbedarf wird nicht gespeichert. Der Import prüft nur `imports.write` bzw. `primary_deliveries.write`.

## 2. Festlegungen

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| Z1 | Rechte zum Lesen | `transition_students.read_protected` gilt nur noch für das Formular als Ganzes, bis Z8a entschieden ist. Neu `student_languages.read_protected` (Verständigung) und `student_origins.read_protected` (Herkunft), beide `elevated`, mit Protokoll je Kind (im bisherigen Rollenmodell noch ohne Eintrag). Der Core verlangt je Ressource ein Grundrecht (`student_languages.read`, `student_origins.read`); allein zeigt es nichts | Im Test |
| Z2 | Rollen | Beide Gruppen: nur Schulverwaltung für Lernende (`administration.pupils`, `administration.pupils_head`); im bisherigen Modell `secretariat` und bis zum Umschalten `admin`. Verständigung dazu die Klassenlehrperson für die eigene Klasse. Schulleitung, Sonderpädagogik und `administration.clerk` verlieren beide Gruppen (RS7, 1419) | Im Test |
| Z3 | Export | `export_protected` wird gleich geteilt (`student_languages.export_protected`, `student_origins.export_protected`). Die Importdateien für CMI und Escola verlangen beide | Im Test |
| Z4 | Schreiben | Neu `student_languages.write_protected` und `student_origins.write_protected`; für die AHV-Nummer `transition_students.write_ahv_sensitive`. Rollen wie beim Lesen, sofern sie `imports.write` haben; die AHV-Nummer damit nur `administration.pupils` bzw. `secretariat` (U15). Besondere Angaben K5 mit `transition_students.write_special_details` für `administration.pupils` und `administration.pupils_head` bzw. `secretariat` und `admin` (1432, Entscheid 23.12.2026) | Im Test |
| Z5 | Import | Prüft je Feldgruppe das Schreibrecht. Fehlt es, wird die Spalte vor dem ersten Speichern verworfen und mit Namen genannt; sie lässt sich keinem anderen Feld zuordnen. Fehlt ein Schreibrecht, verwirft der Import auch jede Spalte mit unklarem Namen; sie wird in der Datei umbenannt und neu hochgeladen. Einen Lauf führt nur weiter, wer nicht weniger schreiben darf als beim Einlesen. Bestehende Werte bleiben. Protokoll: geschriebene und abgewiesene Gruppen, keine Werte (1420) | Im Test |
| Z6 | Aufenthalt | Ab Werk aus: Die Spalte wird beim Import abgewiesen, nichts wird gespeichert, gezeigt oder ausgegeben. Bestehende Werte: O3. Einschalten (Aufgabe, Rechtsgrundlage, zweite Person, eigenes Recht `*_sensitive`) ist nicht Teil dieses Plans | Im Test |
| Z7 | Primarverwaltung | Keine Rechte aus Z1 und Z4, sondern die Ausnahme nach RS9, auch für ihren Import: Sie erfasst Verständigung, Herkunft, AHV-Nummer und besondere Angaben (Aufenthalt nie) und sieht nur Werte, die sie in dieser Lieferung selbst erfasst hat und die niemand geändert hat. Dafür hält ein Vermerk je Feld fest, wer es erfasst hat. Die AHV-Nummer erscheint nach dem Speichern nie mehr. Nach der Frist (O2) schliesst die Lieferung selbsttätig, auch mit BISTA-Lücken; ein Import der Sek öffnet die Sicht nicht wieder. BISTA-Nachtrag und Klassenzuteilung sind danach gesperrt (1421). Der Abschluss löscht die Vermerke, darum bleibt Früheres auch nach einem Öffnen unsichtbar (1433). Der Vermerk gilt für alle Angaben ausser Name, Vorname und Geburtsdatum des Kindes, auch für die Erziehungsberechtigten (1434) | Im Test |
| Z8 | Ausgaben | Auskunft und alle übrigen Ausgaben ausser dem Formular lassen eine Gruppe ohne Recht weg und nennen das; Umgangssprache, Heimatort und Herkunftsland gehören dort neu zu ihrer Gruppe. In den Importdateien bleibt die Spalte Aufenthalt leer. Unterschriebene Formulare, Scans, ihre Kopien und die Übertragung ins Escola-Dossier: siehe Z8a | Im Test |
| Z8a | Formular | Nationalität und Erstsprache bleiben im Formular (O1), als Dokument nach RS10. Die Klassenlehrperson sieht die Nationalität auf Seite und PDF nur bis zum Abschluss der Klasse; danach wird sie auch beim Speichern nicht berührt. Unterschriebene Originale öffnen Schulleitung und Administration, nach dem Umschalten Schulleitung und `administration.pupils_head`, je mit Eintrag; «Bearbeiten» (`administration.clerk`) und die Fachstelle verlieren das Recht. Die Fachstelle öffnet wie bisher nur die Rückseite. Die AHV-Nummer steht nicht mehr im Formular; die Klassenlehrperson trägt nur eine fehlende nach (RS11), korrigieren und löschen kann die Schulverwaltung für Lernende (1422, 1423, 1438). Steckbrief: `docs/DATENSCHUTZ.md` Abschnitt 3a | Im Test |
| Z9 | Umstellung | Die Rollen erhalten die neuen Rechte nach Z2. Datenklassen und Maskierung (`mask_keys`) gelten neu auch für die Felder aus `personal`. Das Manifest braucht eine neue Freigabe. `RoleModel::OPEN_BEFORE_RELEASE` nennt nur noch 1424 (Zahlen je Umgebung, Sicherungen) und 1440 (Aufgabe für die Nationalität) | Im Test |

## 3. Offene Fragen

| Nr. | Frage | Empfehlung | Status |
| --- | --- | --- | --- |
| O1 | Das Übertrittsformular enthält Nationalität und Erstsprache (Entscheid U17). Die Klassenlehrperson füllt es aus, die Schulleitung und die sonderpädagogische Fachstelle öffnen das unterschriebene Original. Nach RS7 sehen sie die Herkunft nicht | Entschieden gegen die Empfehlung: Die Nationalität bleibt im Formular, U17 gilt weiter. Dafür braucht es eine Ausnahme von RS7 in EduKSX-Architektur | 🟢 Erledigt – 23.12.2026 |
| O2 | Bis wann sieht die Primarverwaltung ihre Angaben längstens, wenn sie die Lieferung nie abschliesst (RS9)? | bis 30 Tage nach dem Liefertermin, spätestens am Stichtag der Einschulung | 🟢 Erledigt – nach Empfehlung, 23.12.2026 |
| O3 | Was geschieht mit schon gespeicherten Aufenthaltsbewilligungen? | zuerst je Umgebung zählen, ohne Werte, dann mit einer Migration löschen, auch in offenen Importen (1424). Echte Daten gibt es nach heutigem Wissen keine | 🟢 Erledigt – nach Empfehlung, 23.12.2026 |
| O4 | Die AHV-Nummer gilt als besonders schützenswert (SE1). Was sieht die Klassenlehrperson? | Sie trägt eine fehlende Nummer nach und sieht sie nach dem Speichern nicht mehr. Braucht einen Nachtrag in EduKSX-Architektur (1423) | 🟢 Erledigt – nach Empfehlung, EduKSX-Architektur RS11, 23.12.2026 |

## 4. Pakete

| Paket | Inhalt | Status |
| --- | --- | --- |
| 5a | Rechte und Leseseite: Z1 bis Z3, Z8 | Im Test |
| 5b | Import und Schreibrechte: Z4 bis Z6 | Im Test |
| 5c | Primarverwaltung: Z7 | Im Test |
| 5d | Formular nach der Ausnahme (Z8a, O4), danach Z9 | Im Test |

## 5. Tests

Je Rolle und Gruppe lesen, exportieren und importieren; abgewiesene Spalte ohne Wert in `import_rows`, Vorschau und Protokoll;
bestehende Werte bleiben; Primar-Maske vor und nach dem Abschluss und nach der Frist; AHV-Nummer nach dem Speichern verborgen.
