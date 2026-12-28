# Inventar vor dem Echtbetrieb (Dezember 2026)

Stand 17.12.2026, Issue #336. Grundlage für den Entschlackungsplan, den Markus und Claude gemeinsam festlegen.

**Was das ist:** eine Liste der gebauten Bereiche mit Umfang und einem Vorschlag. **Was es nicht ist:** ein Entscheid;
das gilt für die Abschnitte 1 bis 5, die Entscheide von Markus stehen in Abschnitt 6. Die Spalte «Vorschlag» ist eine Einschätzung aus Code und Dokumentation; was die Fassung für den Januar wirklich
braucht, entscheidet Markus. Entfernt wird nichts ohne Rückfrage und eigenes Issue.

Umfang gemessen am Stand `main` vom 17.12.2026: rund 56 000 Zeilen PHP, 55 Modelle, 109 Migrationen, 83 Controller-Dateien,
95 Seiten (TSX), 21 Konsolenbefehle. Die Zeilenangaben in den Tabellen sind gerundet und zählen nur PHP unter `app/`;
Controller liegen unter `app/Http/Controllers/` in den Ordnern `Verwaltung`, `Uebertritt`, `Primar`, `Eltern` und `Admin`.

Vorschläge: **Kern** = braucht der Übertritt im Januar. **Schalter** = bleibt im Code, ist aber abgeschaltet.
**Später** = aus der Januar-Fassung nehmen und später wieder aufnehmen. **Entscheid** = hier gibt es zwei oder drei
Wege für dasselbe; einer genügt vermutlich.

## 1. Kern des Übertritts

| Bereich | Wo | Umfang | Vorschlag |
|---|---|---|---|
| Einschulungen, Terminplan, Abschluss | `Transition/Process`, `TransitionRoundController`, `RoundScheduleController` | 3100 | Kern |
| Klassen und Zugänge der Klassenlehrpersonen (Link, Einmalcode) | `Transition/Access`, `TransitionClassController`, `Uebertritt/AccessController` | 1400 | Kern |
| Formular je Kind (ZE1, Elterngespräch, ZE2), PDF nach Vorlage | `Transition/Form`, `Uebertritt/StudentController` | 2600 | Kern |
| Zusatzformular (Rückseite) mit eigenem Schlüssel | `Uebertritt/SpecialNeedsController`, `Casts` | 300 | Kern |
| Import der Gemeindelisten (CSV, Excel) | `Transition/Import`, `ImportController` | 2800 | Kern; Excel ist Beta, siehe 3 |
| Zuteilung, Schulpflege (Stufe 3), Rekurs, «nicht eintretend» | `AllocationController`, `BoardDecisionController`, `NotEnteringController` | 500 | Kern |
| Klasseneinteilung Sek (Schulhäuser, Klassen, Regeln) | `Transition/ClassAssignment`, `ClassAssignmentController`, `SecondarySchoolController` | 1500 | Kern, falls die Einteilung im Januar schon über die Registry läuft |
| E-Mails und Erinnerungen | `Mail`, `Jobs/Send*`, `registry:erinnerungen` | 2500 | Kern |
| Löschfristen und Lösch-Job | `Retention` | 1900 | Kern (Pflicht) |
| Auskunft nach § 20 IDG | `Transition/SubjectAccess`, `SubjectAccessController` | 2000 | Kern (Pflicht); Umfang prüfen: Kopien als ZIP, Auskunft aus der Schullaufbahn |
| Anmeldung, Benutzer, Rollen, Vier-Augen | `Access`, `Auth`, `Admin/UserController` | 1900 | Kern |
| Administration: Einstellungen, Organisation, Mail-Verbindungen | `Admin/*` | 1300 | Kern |

## 2. Mehrere Wege für dasselbe

| Thema | Wege heute | Umfang | Vorschlag |
|---|---|---|---|
| Unterschrift | Deepsign (digital), Papier mit Dokumentcode und Scan, Unterschrift vor Ort am Gerät | `Signature` 2400, `PaperScan`/`PaperCode` 540, `Transition/Scan` 250, 4 Jobs | **Entscheid:** Für Januar einen Hauptweg und höchstens einen Ersatzweg. Die Rechtswirkung der Unterschrift vor Ort ist laut Projektstand noch offen. |
| Übergabe an Escola und CMI | Direkte Übertragung ins Escola-Dossier, Sammellauf je Einschulung, CSV «Für CMI», CSV «Für Escola» | `Escola` 2000, `EscolaController` und `EscolaBatchController` 900, `Transition/Export` 500 | **Entscheid:** Die CSV-Dateien decken den Januar ab. Direkte Übertragung und Sammellauf hängen an der Escola-Anbindung der Connectors und könnten später folgen. |
| Mandanten | Mehrere Schulen in einer Instanz (`REGISTRY_TENANTS`) und «eine Schule, eine Instanz» | verteilt über Modelle und Jobs | **Entscheid:** Für Januar genügt «eine Schule, eine Instanz». Die Trennung im Datenmodell bleibt als Schutz; die Oberfläche für mehrere Schulen kann ruhen. |
| Gespräche planen | Terminliste der KLP, Terminfenster mit Buchung durch Eltern, Kalender-Abo (ICS) | `Uebertritt/Appointment*`, `SlotController`, `Calendar` 500 | **Entscheid:** Terminliste ist Kern; Buchung durch Eltern hängt am Elternzugang (siehe 3). |
| Zweitgespräche | Planung durch die Sek, Planung durch die KLP, Liste der Sek-Lehrpersonen, Anfragen | `SecondTalk*` 600 | Kern, aber auf den Weg kürzen, der im Leitfaden gilt. |

## 3. Abgeschaltet oder nur für bestimmte Umgebungen

| Bereich | Schalter | Umfang | Vorschlag |
|---|---|---|---|
| Elternzugang ohne Konto (Übersicht, Angaben, Buchung, Rückmeldung) | `REGISTRY_PARENT_ACCESS`, Vorgabe aus | `Transition/Parents` 2900, `Eltern/*` 420, 7 Seiten | **Später.** Grösster einzelner Block, der im Januar nicht eingeschaltet ist. |
| Entscheid als PDF per Mail an Eltern | `REGISTRY_PARENT_DECISION_MAIL`, Vorgabe aus | in `Mail` | Später, zusammen mit dem Elternzugang |
| Demo-Modus mit Rundgang, Demo-Postfach und Sandkästen | `REGISTRY_DEMO`, nur Umgebung «demo» | `Demo` 1900, 4 Seiten, 3 Befehle | **Später oder eigenes Image.** Gehört nicht in das produktive Image (Issue #339). |
| Testmodus mit Super-Testperson und Test-Postfach | `REGISTRY_TEST_MODE`, nur in den Umgebungen für Entwicklung und Test, in Produktion fest aus | `Testing` 350, Banner | Für dev und test behalten, vom produktiven Stand trennen (#339) |
| Excel-Import | – | Teil von `Transition/Import` | Beta; CSV genügt, wenn die Gemeinden CSV liefern |

## 4. Geht über den Übertritt hinaus

| Bereich | Wo | Umfang | Vorschlag |
|---|---|---|---|
| Schullaufbahn (Lernende, Ereignisse, Massnahmen, Übernahme, Löschvorschlag) | `Career`, `Career*Controller` | 1400 | **Entscheid:** Das ist der Anfang der Stammdaten. Für den Übertritt im Januar nicht nötig; wegen des Entscheids «Registry führt Stammdaten selbst» aber strategisch wichtig. Vorschlag: behalten, nicht weiter ausbauen bis nach dem Echtbetrieb. |
| Ereignisse an connect über die Outbox | `Outbox`, 2 Befehle | 200 | Später; es gibt noch keinen Empfänger |
| Schulverwaltung Primar (eigene Rolle, eigener Upload, Gemeinden) | `Primar/*` | 1450 | Kern, falls die Gemeinden im Januar selbst hochladen; sonst Später |
| Assistent «Ablauf» mit Prüflisten | `Transition/Assistant`, `AssistantController` | 1600 | Kern für die Bedienung, Umfang prüfen |
| Statistik mit Kleinzahlregel | `Statistics`, `Admin/StatisticsController` | 700 | Später möglich |
| Entwickler- und Umgebungsseiten, Sitemap | `Admin/DeveloperController`, `EnvironmentController` | 100 | In Produktion ohnehin für niemanden sichtbar; klein, bleibt |
| OpenAPI-Vertrag ohne Routen | `openapi/registry-v1.json` | – | Als Entwurf kennzeichnen (#337) |

## 5. Was der Vorschlag ergäbe

Würden alle Punkte «Später» und die jeweils zweiten Wege unter «Entscheid» aus der Januar-Fassung genommen, wären
das grob 10 000 bis 12 000 Zeilen PHP von 56 000, dazu rund 15 Seiten und 10 Befehle. Wichtiger als die Zeilen: Es
entfallen offene Auflagen aus dem Datenschutz, die nur an diesen Bereichen hängen (Elternzugang, Unterschrift vor
Ort, Demo), und die abschliessende Prüfung vor dem Echtbetrieb (#45) wird kleiner.

Nach den Entscheiden in Abschnitt 6 bleiben Elternzugang und Demo; die Auflagen dazu fallen also nicht weg, und die
Zahlen oben werden entsprechend kleiner.

«Aus der Januar-Fassung nehmen» heisst nicht löschen. Zwei Wege sind möglich: der Code bleibt und ist fest
abgeschaltet (schnell, aber er wird weiter mitgepflegt und mitgeprüft), oder er wandert auf einen eigenen Zweig und
kommt später zurück (sauberer, kostet einmal Aufwand). Das ist je Bereich zu entscheiden.

## 6. Entscheide von Markus (17.12.2026)

Die Fragen aus der ersten Fassung sind beantwortet. Wo ein Entscheid vom Vorschlag in den Tabellen oben abweicht,
gilt der Entscheid.

| Nr. | Frage | Entscheid | Folge |
|---|---|---|---|
| 1 | Unterschrift: Hauptweg im Januar | Die Unterschrift auf Papier gilt immer. Das Unterschriftsfeld in der Anwendung ist optional. Deepsign bleibt eine konfigurierbare Option ohne Priorität. | Papier mit Dokumentcode und Scan ist Kern. Einschätzung von Claude, vom `privacy-reviewer` zu bestätigen: Die offene Frage zur Rechtswirkung der Unterschrift vor Ort (#45) wiegt weniger schwer, weil Papier immer gilt. Deepsign hat keine Priorität. |
| 2 | Escola und CMI: genügen die CSV-Dateien? | Ja, nur CSV. | Direkte Übertragung ins Escola-Dossier und Sammellauf folgen später. |
| 3 | Elternzugang im Januar | Wird eingeschaltet (abweichend vom Vorschlag «Später»). | Der Elternzugang zählt zum Kern. Seine Auflagen aus dem Datenschutz und seine Härtung gehören in die Arbeiten vor dem Echtbetrieb; die Buchung von Gesprächen durch Eltern ebenfalls. Ob der Entscheid als PDF per Mail (`REGISTRY_PARENT_DECISION_MAIL`) dazugehört, ist damit nicht entschieden. |
| 4 | Wer lädt die Gemeindelisten hoch? | Die Primarschulverwaltungen selbst; bei technischen Problemen die Sek. | Die Schulverwaltung Primar (`Primar/*`) ist Kern, der Import durch die Sek bleibt als Ersatzweg. |
| 5 | Klasseneinteilung über die Registry | Nein, später. | Die Klasseneinteilung Sek zählt im Januar nicht zum Kern. |
| 6 | Demo-Modus | Bleibt, wie er ist. | Kein eigenes Image, kein Zurückstellen; der Vorschlag in Abschnitt 3 ist damit überholt. Für #339 bleibt zu zeigen, dass Demo und Testmodus in Produktion fest aus sind. |
| 7 | Schullaufbahn | Kommt aus der Januar-Fassung. | Eigenes Issue; dabei prüfen, was die Auskunft nach § 20 IDG aus der Schullaufbahn bezieht. |
| 8 | Was im Januar nicht gebraucht wird | Je Bereich entscheiden (abschalten oder eigener Zweig). | Jedes Folge-Issue nennt den Weg für seinen Bereich. |

**Gewählter Weg je Bereich (Entscheid 8, umgesetzt mit #344, #345, #346):** Schalter mit Vorgabe aus statt eigener
Zweig (`App\Support\Features`). Der Code bleibt auf `main`, die Tests laufen mit eingeschalteten Bereichen weiter, und
die Wiederaufnahme ist eine Variable in der Server-Umgebung.

| Bereich | Schalter | Aus heisst | Bleibt |
|---|---|---|---|
| Klasseneinteilung Sek (#344) | `REGISTRY_CLASS_ASSIGNMENT` | Lernende einteilen (Liste, visuelle Einteilung, Varianten), Stand der Einteilung und Klassenlisten 404; kein Schritt 11 im Ablauf | Schulhäuser, Schulleitungen, Klassen, Regel Schulhäuser (Zweitgespräche und Wünsche brauchen sie); CSV-Dateien sofort, Klassenspalten leer |
| Schullaufbahn (#345) | `REGISTRY_CAREER` | Übersicht, Person, Übernahme, Massnahmen, Löschvorschlag 404; kein Menüpunkt | Auskunft nach § 20 IDG (Kind und Person der Schullaufbahn) liest die Tabellen weiter |
| Direkte Übertragung an Escola (#346) | `REGISTRY_ESCOLA_TRANSFER` | Escola-Übersicht und Sammellauf 404; kein Menüpunkt | CSV «Für CMI» und «Für Escola»; Protokoll der Übertragungen für Auskunft und Löschfristen |

Unterschrift (Entscheid 1, #347): Papier mit Dokumentcode und Scan gilt immer und lässt sich nicht abschalten. Deepsign
(`REGISTRY_SIGNATURE_DEEPSIGN`) und das Unterschriftsfeld vor Ort (`REGISTRY_SIGNATURE_ONSITE`) sind Optionen über
denselben Mechanismus, einzeln einstellbar, Vorgabe aus.

Folge für die Löschfristen: Ohne Übernahme in die Schullaufbahn entfällt auch deren Schaltfläche «Übertrittsdaten
löschen». Kinder mit Zuteilungsentscheid bleiben damit bis zum Entscheid über die Fristen (#22, #255) bestehen.

Nicht gefragt und darum weiterhin offen: Mandanten (mehrere Schulen in einer Instanz), der Weg bei den
Zweitgesprächen, Statistik, Outbox, Excel-Import und der Entscheid als PDF per Mail an Eltern. Hier gilt bis auf Weiteres der Vorschlag aus den Tabellen.

## 7. Nächste Schritte

1. Je Bereich, der aus der Januar-Fassung kommt oder ruht (Klasseneinteilung, Schullaufbahn, direkte Übertragung an
   Escola), ein eigenes Issue mit Testliste und dem gewählten Weg; `privacy-reviewer` prüft, welche Auflagen damit
   wegfallen.
2. Elternzugang: Auflagen und Härtung als eigenes Issue vor dem Echtbetrieb, mit Prüfung durch den `privacy-reviewer`.
3. Danach die Härtung (#338, #339, #340), die Datenbank (#333) und der Endtest (#341).
