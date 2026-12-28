# Detailplan Paket 6: Vorschläge der abgebenden Schulgemeinde (#510)

**Stand:** 25.12.2026, Entwurf, geprüft durch `privacy-reviewer` («mit Auflagen» → 1537 bis 1542) und `database-designer`; Befunde eingearbeitet. Nachtrag zur Leitung (Abschnitt 3a) geprüft durch `privacy-reviewer` («mit Auflagen» → 1543 bis 1545), ebenso die Klärungen nach UT16 («mit Auflagen» → 1546); eingearbeitet. Gehört zum [Plan 510](PLAN-510-UEBERTRITT-IDENT-2026-12.md), Abschnitt 5. Massgebend ist KONZEPT-IDENT §3d (UT1 bis UT16,
IA13) in EduKSX-Architektur. Auftrag vom 25.12.2026 (Kachel «Jetzt planen, Bau nach Ident»), Bau begonnen am 28.12.2026: Gebaut wird, sobald EduKSX-Ident #37 seinen Teil hat.
**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt. «Annahme» heisst: im Konzept nicht festgelegt.

**Ziel:** Die Leitung einer abgebenden Schulgemeinde schlägt Lehrpersonen für einen Zugang über EduKSX-Ident vor, die aufnehmende Schule bestätigt je
Person. Der Link ohne Konto bleibt der Regelweg (UT9).

**Kern:** Ein Zugang über Ident gilt nur, wenn das Token ihn trägt **und** die Registry dazu eine aktive Bindung an Lehrperson und Klasse führt. So
setzt die Registry «nie beides zugleich» selbst durch, auch wenn Ident ausfällt.

**Sperre mit echten Daten:** wie im Plan 510, bis zur rechtlichen Prüfung (UT13).

## 1. Entscheide

| Nr. | Frage | Empfehlung | Folge | Status |
| --- | --- | --- | --- | --- |
| P1 | Wie erhält die Leitung ihre Rolle? IA13 überträgt nur eine Klasse oder ein einzelnes Kind, nicht die ganze Gemeinde | IA13 um die abgebende Schulgemeinde erweitern, gleicher Weg mit Einlösecode | Nachtrag in EduKSX-Architektur. Ohne ihn behält die Leitung ihr heutiges Konto in der Registry, mit Enddatum, zweitem Faktor und Bestätigung über den zweiten Kanal | 🟢 Erledigt: «Über Ident, Konzept ergänzen» (25.12.2026); Nachtrag gilt (EduKSX-Architektur #443 Punkt 1, UT6, IA13), Umsetzung in Abschnitt 3a |
| P2 | Darf eine Lehrperson mit Konto die Rückseite und die AHV-Nummer erfassen? Für Rechte dieser Schutzstufe verlangt das Rollenkonzept eine zweite Person, UT14 kennt nur eine | Zuerst ohne besonders schützenswerte Angaben (Rückseite, Zuteilungsentscheide prüfen) und ohne AHV-Nummer, die das Manifest der Registry gleich streng einstuft. Eine Ausnahme im Konzept getrennt prüfen | Weniger Risiko zum Start, dafür kein voller Ersatz des Links. Vor dem Weiterverfolgen steht immer derselbe allgemeine Hinweis; warum jemand einen Link braucht, wird nie erfragt | 🟢 Erledigt: «Vorerst nein, dafür der Link» (25.12.2026) |
| P3 | Nur Lehrpersonen vorschlagen, die bei der Klasse schon erfasst sind? | Ja | Keine neuen Personalien, eindeutige Prüfung auf doppelten Zugang | 🟢 Erledigt: «Nur bei der Klasse schon erfasste» (25.12.2026) |
| P4 | Darf die Schulverwaltung ohne Rechteverwaltung vorprüfen und den Code senden? | Ja; Auswahl und Bestätigung bleiben bei der Rechteverwaltung (UT5, UT14) | Beide sehen Name und Klasse, «eingelöst» nur die Rechteverwaltung; sonst macht sie alles | 🟢 Erledigt: «Leitung und Sekretariat» (25.12.2026) |

## 2. Ausgangslage

| Vorhanden | Fehlt | Status |
| --- | --- | --- |
| Kennungen je Übertritt, Gemeinde und Klasse (`TransitionScopes`) | Wegfall und Abschluss beenden Vorschläge und Bindungen | Im Test |
| Token gilt nur im offenen Übertritt (`TransitionTokens`) | Geltungsbereich Klasse, heute bewusst abgewiesen | Im Test |
| Client für die Meldung mit festem Ziel (`IdentTransitionClient`) | Aufrufe nach IA13 mit eigenem Token | Im Test |
| Links, Sammelversand, Adressänderung (`InvitationService`) | Prüfung auf Zuweisungen | Im Test |
| Seiten der Lehrperson | Sie hängen am Link und müssen auch mit einer Bindung gehen | Im Test |
| Neue Konten über Ident (`IdentNewAccounts`) | Weg für Personen abgebender Gemeinden, ohne sie zum Personal der Schule zu zählen | Im Test |

## 3. Ablauf

| Nr. | Wer | Schritt | Zustand | Status |
| --- | --- | --- | --- | --- |
| 1 | Schulverwaltung, Rechteverwaltung | Einladung und Bestätigung der Leitung, siehe Abschnitt 3a | Leitung bestätigt | Im Test |
| 2 | Leitung | Wählt bei einer eigenen Klasse eine erfasste Lehrperson: «Zugang vorschlagen» | vorgeschlagen | Im Test |
| 3 | Schulverwaltung | Lehnt ab, sendet stattdessen einen Link oder verfolgt weiter. Beim Weiterverfolgen wird zuerst der Code bei Ident hinterlegt, dann geht die Mail an die Lehrperson. Sie nennt, wer vorgeschlagen hat, wo es Auskunft gibt und bis wann der Code gilt | gelöscht oder weiterverfolgt | Im Test |
| 4 | Lehrperson | Meldet sich bei Ident an und löst den Code ein; noch keine Rechte. Sie kann den Vorschlag bei Ident zurückziehen | «eingelöst», nur für die Rechteverwaltung sichtbar | Im Test |
| 5 | Rechteverwaltung | Wählt in einer Sitzung über Ident eine Person, prüft Klasse und Prüfkennzeichen, übergibt | übergeben, höchstens 10 Minuten | Im Test |
| 6 | Dieselbe Person | Bestätigt auf der Seite von Ident mit Passkey | Ident entscheidet | Im Test |
| 7 | Registry | Liest das Ergebnis bei Ident, legt die Bindung an und löscht den Vorschlag | Zugang aktiv | Im Test |
| 8 | Lehrperson | Meldet sich über Ident an und sieht nur ihre Klasse | – | Im Test |

- Die Leitung sieht nur offene Vorschläge. Mit dem Entscheid der Schulverwaltung oder dem Verfall verschwinden sie aus ihrer Liste, ohne Unterschied im
  Ausgang (das «erledigt» nach UT14). Einlösen und Zurückziehen bei Ident ändern an ihrer Anzeige nichts.
- Ein erneuter Vorschlag wird immer mit demselben Text angenommen und erscheint als «offen», auch wenn schon ein Link oder ein Zugang über Ident besteht.
  Das sieht nur die Schulverwaltung; sie kann einen solchen Vorschlag nicht weiterverfolgen, nur ablehnen.
- Damit auch sonst nichts den Ausgang verrät (1537): Die Seiten der Gemeinde zeigen «eingeladen» und das Datum nicht mehr, und die Meldungen «schon
  eingeladen» werden neutral. Die Sperre von Adresse und Zuordnung hängt an der abgeschlossenen Lieferung der Gemeinde, nicht am Ausgang.
- Verfällt die Übergabe, steht der Vorschlag wieder auf «weiterverfolgt» und lässt sich neu übergeben.
- Wer keine Rechteverwaltung hat oder nicht über Ident angemeldet ist, sieht vor der Auswahl einen Hinweis statt der Schaltfläche.
- Oberfläche mit bestehenden Listen und Dialogen, WCAG 2.1 AA, Zustand immer als Text.

## 3a. Leitung der abgebenden Schulgemeinde (UT6, Nachtrag vom 25.12.2026)

| Nr. | Schritt | Status |
| --- | --- | --- |
| 1 | Leitung der Schülerverwaltung oder Sekretariat laden die Leitung je Gemeinde und Übertritt ein: Code bei Ident hinterlegen, danach Mail mit der Schule als Absenderin. Einmal gültig, 14 Tage | Im Test (6h) |
| 2 | Die Leitung löst den Code mit ihrem eigenen Konto von Mitarbeitenden ein und sieht bei Ident ein Prüfkennzeichen. Noch keine Rechte | Im Test (6h) |
| 3 | Nach dem Einlösen gleicht die Rechteverwaltung das Prüfkennzeichen über den zweiten Kanal ab, zum Beispiel am Telefon. Die Nummer stammt nie aus der Einladung oder einer Antwort darauf. Festgehalten wird nur, wer das wann getan hat. Ohne Abgleich keine Übergabe; ein neuer Code setzt ihn zurück (1545) | Im Test (6h) |
| 4 | Die Rechteverwaltung übergibt und bestätigt bei Ident mit Passkey, wie bei einer Lehrperson. Übergeben werden `transition.administration_head` und die abgebende Schulgemeinde als Bereich, nie eine Klasse; dazu die Organisation in Ident, wo die Schule sie zur Gemeinde führt | Im Test (6h) |
| 5 | Die Registry liest das Ergebnis und legt die Bindung an. Erst jetzt kann die Leitung etwas vorschlagen | Im Test (6h) |

- Höchstens drei gültige Leitungen je Gemeinde und Übertritt; offene Einladungen zählen mit, damit Ident später keine abweist.
- Endet die Rolle, werden die unbestätigten Vorschläge dieser Leitung sofort gelöscht, samt Codes bei Ident und wartenden Mails (1543). Bestätigte Zugänge der
  Lehrpersonen bleiben. Ein Dienst merkt die Codes zum Löschen vor, verwirft die Mails, protokolliert das Ende mit IDs und löscht dann; die CASCADE der
  Datenbank ist nur das Auffangnetz, und der Versand prüft Vorschlag und Bindung erneut.
- Vor dem Weiterverfolgen und Übergeben eines Vorschlags liest die Registry bei Ident, ob die Zuweisung der Leitung noch gilt.
- Fällt die Gemeinde aus der Meldung oder schliesst der Übertritt ab, endet die Rolle sofort.
- Wer kein Konto in Ident hat, behält das heutige Konto in der Registry, ohne das Recht vorzuschlagen. Nie beides zugleich (1545): geprüft bei Einladung und
  Übernahme. Mit der Übernahme wird das alte Konto gesperrt, seine Sitzungen enden, danach wird es fristgerecht gelöscht (geändert beim Bau, siehe unten). Bei abweichender Adresse prüft die
  Schule den Namen.
- Die Rolle über Ident gibt nur die Erfassung der eigenen Gemeinde und das Vorschlagen, nie das Verwalten von Personen der Gemeinde (`primary_staff.manage`)
  und kein Zurücksetzen von Passwörtern (1544). Heute gilt dieses Recht auch über Ident. `RoleModel` verwirft `primary_staff_manager` künftig aus Ident,
  unabhängig von der Zuordnung; der Test in `IdentRolesTest` wird umgekehrt. `scope_types` bleibt, sonst weist Ident die Rolle ab.

## 4. Felder

| Tabelle | Felder und Zweck | Schutz und Löschung | Status |
| --- | --- | --- | --- |
| `transition_claims` | Übertritt, Kennung des Codes, nächster Versuch; nach dem Auftrag zum Beenden auch die Kennung der Zuweisung, bis Ident es bestätigt. Gespeichert **vor** dem Aufruf an Ident, damit kein Code dort vergessen geht. Ein Code ohne Vorschlag und ohne Einladung ist zu löschen | Ohne Bezug zur Person. Löschen nach Erfolg bei Ident oder nach bestätigtem Abschluss | Im Test |
| `transition_assignment_proposals` | Klasse und Lehrperson (wer, wofür); vorgeschlagen von (Bindung der Leitung; Auskunft); Zustand und Verfall; Verweis auf den Code und Zahl der versendeten Codes; Identität bestätigt durch und am (zweiter Kanal, wenn Ident die abgebende Organisation nicht führt); Einmalwert und Ende der Übergabe (gleiche Übergabe wiederholen) | Nur Verweise, keine Kopie von Name oder Adresse, kein Freitext, keine Änderungshistorie. Löschen sofort bei Ablehnung, Rückzug durch die Schule, Abschluss und Übernahme, sonst 14 Tage nach dem Vorschlagen. Der Einmalwert endet mit der Übergabe; deren Kennung bei Ident liegt nur in der Sitzung, höchstens 10 Minuten | Im Test |
| `transition_lead_invitations` | Gemeinde im gemeldeten Übertritt; eingeladen von; Verweis auf den Code und Zahl der versendeten Codes; Zustand und Verfall; Prüfkennzeichen abgeglichen durch und am; Einmalwert und Ende der Übergabe; Adresse, damit die Schule offene Einladungen unterscheiden und prüfen kann | Adresse verschlüsselt und nie im Protokoll, kein Name, kein Freitext, keine Änderungshistorie. Löschen sofort bei Rückzug, Abschluss, Wegfall der Gemeinde und Übernahme, sonst 14 Tage nach der Einladung, zusammen mit dem Code | Im Test |
| `transition_lead_bindings` | Gemeinde im gemeldeten Übertritt, Kennung der Zuweisung, Konto (ab der ersten Anmeldung), Enddatum | Wie die Bindung der Lehrperson. Vorschläge verweisen darauf und werden mit ihr gelöscht (CASCADE) | Im Test |
| `transition_assignment_bindings` | Klasse, Lehrperson, Kennung der Zuweisung, Konto (ab der ersten Anmeldung), Enddatum | Ohne Änderungshistorie. Beim Ende sofort gelöscht; der Nachweis steht nur mit IDs im Sicherheitsprotokoll | Im Test |

`sending_municipalities` führt schon `platform_id`, eindeutig je Schule. Vor dem Bau prüfen, ob das Feld die Organisation in Ident meint; dann braucht es
keine neue Spalte (ZU PRÜFEN).

Der Code steht nie in der Datenbank ausserhalb des verschlüsselten Mailauftrags und nie in einem Protokoll. Mailaufträge mit Code enden mit dem Vorschlag,
auch fehlgeschlagene. Zwecke und Fristen kommen in das Verzeichnis und den Löschkatalog.

Ergänzt beim Bau (6b): Bindungen führen `held_at`, gesperrt nach dem Zurückspielen einer Sicherung bis zur einzelnen Bestätigung (Abschnitt 8);
Codes führen `attempts` für den Abstand der Wiederholungen. Einladung und Vorschlag führen `mail_sent_at` (Versand gelungen), der Vorschlag
`proposed_again_at` (erneut vorgeschlagen, obwohl schon entschieden) und die Gemeinde im Übertritt `proposed_at` (erster Vorschlag, Abschnitt 6). Vorschlag und Bindung nennen Klasse, Lehrperson und Kennung der Klasse, damit die
Datenbank beide Verweise auf dieselbe Klasse prüft.

**Schlüssel und Prüfungen**

| Punkt | Festlegung | Status |
| --- | --- | --- |
| Verweise | Vorschlag und Bindung zeigen mit `organization_id` auf die Lehrperson der Klasse (`transition_class_teachers`) und auf die Klasse im gemeldeten Übertritt (`transition_scope_classes`, dort neuer eindeutiger Index), je mit CASCADE. So setzt die Datenbank Lösen, Wegfall, Gemeindewechsel und Abschluss selbst durch; eine eigene Spalte «Übertritt» entfällt | Im Test |
| Leitung | Einladung und Bindung zeigen auf die Gemeinde im gemeldeten Übertritt (`transition_scope_municipalities`) mit CASCADE. Je Code eine Einladung, je Zuweisung eine Bindung. Die Höchstzahl drei wird unter der Sperre der Einschulung gezählt | Im Test |
| Eindeutig | Vorschlag je Klasse und Lehrperson, je Code, je Einmalwert; Bindung je Klasse und Lehrperson, je Zuweisung; Code je Kennung | Im Test |
| CHECK | Neuer Vorschlag ohne Code (weiterverfolgt auch zwischen altem und neuem Code ohne); Einmalwert und Übergabeende nur bei «übergeben»; «bestätigt durch» nur mit «am»; Verfall Pflicht; versendete Codes 0 bis 3 | Im Test |
| Konto | Wird das Konto gelöscht, endet die Bindung (CASCADE), sonst liesse sie sich neu belegen. Verweise auf Mitarbeitende: SET NULL | Im Test |
| Migration | Additiv und abwärtskompatibel, ohne Datenübernahme. Zurück nur ohne Codes und ohne Bindungen. Schalter erst nach vollständigem Rollout ein; vor einem Rückschritt Bindungen beenden | Im Test |

**Protokoll (1541):** Vorschlag, Entscheid, Übergabe, Beginn und Ende der Bindung nur mit IDs, ohne Adresse, Code und dessen Kennung. Zugriffe der Lehrperson
erscheinen im Leseprotokoll wie beim Link. **Auskunft (1542):** Vorschläge und Bindungen stehen in der Auskunft an die Lehrperson, Einladung, Adresse und
Bindung in jener an die Leitung.

## 5. Rechte

| Recht | Rolle | Geltungsbereich | Status |
| --- | --- | --- | --- |
| Zugang vorschlagen | Leitung der abgebenden Schulverwaltung, nur mit einer Bindung nach Abschnitt 3a | Übertritt und eigene Gemeinde | Recht Im Test (6c), Seiten Im Test (6e bis 6h) |
| Leitung einladen, eigenes Recht (das heutige Einladen hat auch die Sachbearbeitung) | Leitung der Schülerverwaltung, Sekretariat | Schule | Recht Im Test (6c), Seiten Im Test (6e bis 6h) |
| Vorschläge prüfen, Code senden | Leitung der Schülerverwaltung, Sekretariat | Schule | Recht Im Test (6c), Seiten Im Test (6e bis 6h) |
| Auswahl übergeben | Rechteverwaltung (`org_admin`), nur in einer Sitzung über Ident | Schule | Recht Im Test (6c), Seiten Im Test (6e bis 6h) |
| Eigene Klasse bearbeiten | neu: abgebende Lehrperson (`transition.teacher`), Enddatum Pflicht | nur Übertritt, Gemeinde und Klasse | Recht Im Test (6c), Seiten Im Test (6e bis 6h) |

- Die Lehrperson darf höchstens, was der Link heute erlaubt, und nur in der eigenen Klasse; Rückseite und AHV-Nummer nach P2.
- Link und Bindung führen auf dieselben Seiten. Über den Zugang entscheiden Token und Bindung, nicht die Art des Kontos; das Konto zählt nie als Personal
  der Schule und erscheint in keiner Auswahl (UT12).
- Ident nimmt eine Zuweisung nur an, wenn jedes Recht der zugeordneten Modulrollen den Bereich des Eintrags in `scope_types` führt (IA13): Für die Leitung
  `sending_organization`, für die Lehrperson `transition_class`. Keine dieser Rollen enthält ein Recht mit zweiter Person (P2). Ein Test prüft beides.
- Umgesetzt (6c): `transition_proposals.write` in `primary_proposer`, `transition_proposals.decide` und `primary_leads.invite` in der eigenen Rolle
  `transition_access_reviewer` (der Core lässt Fachrechte und Rechte der Rechteverwaltung nicht in einer Rolle zu), `transition_assignments.grant` in
  `account_manager`, `transition_classes.write_own` in `transition_teacher`. Im bisherigen Rollenmodell gibt es Vorschlagen und die eigene Klasse nicht.
- Das Manifest ändert sich einmal, alle Rechte zusammen; danach braucht es eine neue Freigabe der Rechte.

## 6. Nie Link und Zuweisung zugleich (UT9, Auflage 1514)

Eine einzige Prüfung in der Transaktion für alle Wege. Ein Index über zwei Tabellen kann das nicht sichern, deshalb gilt eine feste Reihenfolge der Sperren:
Einschulung, Lieferung, Klasse, Lehrperson, Übertritt bei Ident, dann Code, Vorschlag und Bindung.

- Link senden, Adresse ändern durch die Schule, Weiterverfolgen, Übergeben und Übernehmen sperren die Einschulung sofort exklusiv, nie zuerst geteilt.
  `InvitationService` sperrt heute nur geteilt, `changeEmail()` ändert und versendet getrennt: beides mit 6b anpassen.
- Vorschlagen und Lösen genügt die geteilte Sperre der Erfassung.
- Kein Aufruf an Ident in einer Transaktion; das Ergebnis wird danach unter Sperre neu geprüft. Kein selbsttätiges Wiederholen (geändert beim Bau): Alle Wege sperren zuerst
  die Einschulung, und ein Modell gälte nach dem Zurückrollen fälschlich als gespeichert.

| Aktion | Verhalten | Status |
| --- | --- | --- |
| Link einzeln senden | Ein neuer Vorschlag ist damit entschieden und gelöscht. Ist er weiterverfolgt oder besteht eine Bindung: abgelehnt, zuerst zurückziehen oder beenden | Im Test |
| Links gesammelt senden | Überspringt Vorschläge und Bindungen, nennt nur die Zahl | Im Test |
| Weiterverfolgen, Übergeben | Nur ohne gültigen Link und ohne bestehende Bindung, beide Male geprüft | Im Test (6e, 6f) |
| Übernahme aus Ident | Erneut geprüft; bei gültigem Link entsteht keine Bindung, Hinweis an die Rechteverwaltung, sie dort zu beenden | Im Test |
| Adresse ändern (Schulverwaltung) | Offener Vorschlag endet samt Code; bei einer Bindung geht kein neuer Link hinaus | Im Test |
| Adresse ändern, Lehrperson lösen (Gemeinde) | Bis zur abgeschlossenen Lieferung frei, danach gesperrt, unabhängig vom Ausgang (1537). Vorher endet ein offener Vorschlag samt Code | Im Test |

Restrisiko: dieselbe Person mit zwei Adressen; die Schulverwaltung prüft den Namen.

Festgelegt beim Bau (6e):

- Vorschlagen geht erst, wenn die Lieferung der Gemeinde abgeschlossen ist. Ab dem ersten Vorschlag bleiben bestehende Klassen, Zuordnungen und Adressen
  für die Gemeinde gesperrt, auch wenn die Schule die Lieferung oder die Einschulung wieder öffnet, immer mit demselben Text. Kinder, neue Klassen und neue
  Lehrpersonen erfasst sie weiter (1537, 2127).
- Alle Leitungen einer Gemeinde sehen deren offene Vorschläge, damit niemand doppelt vorschlägt.
- Ein erneuter Vorschlag ist gleich lang offen wie jeder andere. Verfällt der ältere mit seinem Code, bleibt der erneute ohne Code stehen (2125).
- Klicken zwei Personen gleichzeitig auf «Weiterverfolgen» oder «Neuer Code», geht nur ein Code hinaus; die zweite sieht einen Hinweis.
- Nach dem Ausschalten bleibt die Seite der Schulverwaltung, solange Vorschläge offen sind, zum Ablehnen und Zurückziehen.
- Beim Weiterverfolgen und bei einem neuen Code liest die Registry zuerst die Zuweisungen. Gilt jene der Leitung nicht mehr, endet sie samt Vorschlag.
- «Neuer Code» heisst auf der Seite so, weil der Link den Code enthält und «Link» schon den Zugang ohne Konto meint.

Festgelegt beim Bau (6f):

- Die Seite «Zugänge im Übertritt» gehört der Rechteverwaltung und steht im Menü unter «Übertritt», auch wenn die Person dort sonst nichts sieht: Dieses
  Recht enthält keine Fachrechte.
- Der Vergleich des Kennzeichens über einen zweiten Weg ist immer Pflicht, weil die Registry die Organisation der Gemeinde in Ident nicht kennt (2130).
- Die einzelne Freigabe nach dem Zurückspielen einer Sicherung macht die Rechteverwaltung, nicht die Schulverwaltung: Sie gibt damit wieder einen Zugang.
- Beenden geht auch ohne Sitzung über Ident und nach dem Ausschalten.

## 7. Schnittstelle zu Ident (IA13)

| Aufruf | Wann | Bei Fehlern | Status |
| --- | --- | --- | --- |
| Code hinterlegen, mit dem Fristende des Vorschlags oder der Einladung (`expires_at`) | Weiterverfolgen, Einladen, neuer Link | Mail erst nach Erfolg. Antwort unklar: Code verwerfen, Löschen vormerken, neue Kennung; das zählt nicht als Versuch | Im Test (6d; Weiterverfolgen und neuer Code 6e, Einladen 6h) |
| Stand der Codes lesen | Ansicht der Schulverwaltung | Fehlende Kennung gilt als «offen» | Im Test (6f, nur für die Rechteverwaltung) |
| Code löschen, samt offener Übergabe | Ablehnung, Rückzug, Verfall, vor einem neuen Link | Wiederholen bis Erfolg oder Abschluss | Im Test (6d, 6e) |
| Auswahl übergeben | je Person ein Eintrag mit Funktionsrolle (`function_role`), nie mit Modulrolle; den Bereich `transition` ergänzt Ident | Gleicher Einmalwert mit gleichem Inhalt hat keine zweite Wirkung. Umgesetzt: Jeder Anlauf erhält einen neuen Einmalwert; Ident ersetzt damit die vorherige offene Übergabe | Im Test (6f) |
| Zuweisung beenden | Rechteverwaltung, einzeln | Später wiederholen, auch bei 429; «unbekannt» gilt erst als beendet, wenn die Liste ohne die Kennung kommt. Der Zugang ist unabhängig davon gesperrt | Im Test (6f) |
| Zuweisungen lesen | Rückkehr von Ident, bei offener Übergabe, täglich | Ein Ausfall beendet keine Bindung | Client, täglicher Abgleich und Hinweis Im Test (6d); Rückkehr und Öffnen der Seite Im Test (6f) |

- **Neuer Link:** nur auf Auftrag der Schulverwaltung, nie von selbst. Zuerst muss der alte Code bei Ident gelöscht sein; danach
  liest die Registry die Zuweisungen und prüft Abschnitt 6 erneut. Alte Mail, Übergabe und Abgleich der Identität verfallen (1546). Höchstens drei versendete Codes je
  Vorschlag oder Einladung; die Frist verlängert sich nicht. Die Leitung sieht weder neue Codes noch ihre Zahl.
- **Adressen:** Einlöse- und Bestätigungsseite nennt Ident (`redeem_url`, `confirmation_url`). Die Registry verwendet sie nur, wenn Schema, Host und Port nach
  dem Zerlegen zum eingetragenen Ident passen und kein Benutzerteil vorkommt. Sonst geht nichts hinaus, und die Adresse steht in keinem Protokoll.
- **Rückkehr:** Die Kennung der Übergabe liegt höchstens 10 Minuten in der Sitzung der handelnden Person. Angenommen wird nur eine Rückkehr mit genau dieser
  Kennung, danach wird sie gelöscht. Ist die Übergabe bei Ident verfallen, kommt die Person nicht zurück; die Registry liest das Ergebnis dann beim Öffnen
  der Seite.
- **Prüfkennzeichen:** nach SP23, in Fall B aus Übertritt und Kennung des Codes, geprüft gegen die Prüfwerte im Architektur-Repository. Nur für die
  Rechteverwaltung sichtbar, nie in Mail, Adresse, Protokoll oder Export.
- **Einzelne Zuweisung beenden:** Die Registry sperrt den Zugang sofort selbst. Das Beenden bei Ident löst nur die Rechteverwaltung aus; bis dahin erscheint
  ein Hinweis. Person (ID) und Zeit stehen im Sicherheitsprotokoll. Fällt eine Klasse oder Gemeinde weg, genügt die Meldung.
- **Token:** je Zuweisung der Übertritt, genau ein weiterer Bereich und das Enddatum (Pflicht, sonst keine Rolle). Zuweisungen werden einzeln ausgewertet,
  nie zusammengefasst. Die Gemeinde einer Klasse nimmt die Registry aus dem eigenen
  Bestand; heute verlangt `TransitionTokens` sie im Token (angepasst in 6g).
- Eigenes Token nur für `ident:transitions.assign`, getrennt von jenem der Meldung, höchstens 90 Tage gültig (UT3).
- Vor dem Weiterverfolgen und Übergeben: Ident hat den aktuellen Stand samt Klasse bestätigt; Übertritt offen, nicht wiedergeöffnet, nicht gesperrt.
- Enddatum ist das frühere aus letztem Zugangstag und 31. Juli.
- Bei der Rückkehr zählt nur, was die Registry selbst bei Ident liest, nie Angaben aus der Adresse.
- Fehlt eine Zuweisung in einer gültigen Antwort, endet die Bindung. Beendete Bindungen leben nie auf, auch nicht durch den Abgleich (1539). Eine unbekannte Zuweisung gibt keinen Zugang und erscheint als Hinweis.
- Höchstens 1000 Codes und 1000 Zuweisungen je Übertritt, vor dem Senden geprüft.

## 8. Verhalten bei Ereignissen

| Ereignis | Vorschlag und Code | Bindung | Status |
| --- | --- | --- | --- |
| Abschluss, auch durch Ident | Sofort gelöscht, auch bei Ident; wartende Mails verworfen | Endet sofort | Im Test (6b bis 6h) |
| Wiederöffnen | Lebt nicht auf, keine neuen | Bleibt beendet, nur neuer Link | Im Test (6b bis 6h) |
| Klasse fällt weg oder wechselt die Gemeinde; Lehrperson wird gelöst | Gelöscht | Endet sofort | Im Test (6b bis 6h) |
| Ablehnung, Rückzug durch die Schule, Verfall | Gelöscht | – | Im Test |
| Rolle der Leitung endet | Ihre unbestätigten Vorschläge gelöscht, samt Codes und wartenden Mails | Jene der Lehrpersonen bleiben | Im Test |
| Sicherung zurückgespielt (1516), auch für Einladung und Bindung der Leitung | Alle offenen gelöscht, bevor die Sperre endet, auch nicht verfallene, samt Codes bei Ident und wartenden Mails. Codes, die nur noch Ident kennt, werden gelesen und gelöscht | Gesperrt, bis die Rechteverwaltung jede einzeln freigibt **und** Ident sie als gültig führt | Im Test (6b bis 6h) |

Festgelegt beim Bau (6g):

- Das Konto hat eine eigene Rolle, die für sich kein Recht gibt, und gehört zu keiner Auswahl der Schule. Ein bestehendes Konto der Schule erhält diesen
  Zugang nie; wer beides ist, arbeitet mit dem persönlichen Link.
- Hat EduKSX-Ident die Kennung der Zuweisung vor der ersten Anmeldung ausgetauscht, gibt es keinen Zugang; die Rechteverwaltung bestätigt neu.
- Mehrere Klassen: Die Lehrperson wechselt sie im Menü. Rückseite samt Unterschrift dazu, AHV-Nummer und Kalenderabo gibt es nur mit dem Link.

Festgelegt beim Bau (6h):

- Die Registry sperrt das alte Konto erst in derselben Transaktion wie die Übernahme, nicht schon vor der Übergabe. Bricht die Rechteverwaltung bei
  EduKSX-Ident ab, bleibt so niemand ohne Zugang. Beide Konten gelten trotzdem nie zugleich (1545).
- Bei der Übergabe nennt die Rechteverwaltung das bisherige Konto oder «kein Konto». Hat ein Konto dieselbe Adresse wie die Einladung, muss es dieses sein.
- Das ersetzte Konto löscht die Registry 30 Tage nach der Sperre. Wurde es verwechselt, öffnet es die Kontoverwaltung bis dahin wieder.
- Alle Rollen aus der Zuweisung der Leitung gelten nur mit gültiger Bindung, auch die Liste der Gemeinde. So wirkt «Beenden» sofort.
- Ein Konto, das schon mit EduKSX-Ident verknüpft ist, bleibt bestehen und erhält nur die Bindung.
- Das neue Konto entsteht ohne Rechte und wird erst mit der bestätigten Bindung zum Konto der Gemeinde. Es hat im Übertritt genau eine Funktion: Wer schon
  als Klassenlehrperson Zugang hat, wird damit nicht auch Leitung.
- Die Adresse der Einladung liegt in der Domain der Gemeinde. Im Versandprotokoll steht sie nur maskiert.

## 9. Pull Requests

| PR | Inhalt | Ident nötig | Manifest | Status |
| --- | --- | --- | --- | --- |
| 6a | Seiten der Lehrperson unabhängig vom Link, Verhalten unverändert | nein | nein | Im Test |
| 6b | Tabellen, Löschen, Abschluss, Sicherung, gemeinsame Prüfung (Abschnitt 6) | nein | nein | Im Test |
| 6c | Alle neuen Rechte und Rollen, noch ohne Seiten | Freigabe der Rechte | ja, einmal | Im Test |
| 6d | Client, Codes, Abgleich gegen einen Ersatz | Gesamttest | nein | Im Test, mit EduKSX-Ident noch nicht erprobt |
| 6e | Vorschlagen, prüfen, weiterverfolgen, Mail | Gesamttest | nein | Im Test |
| 6f | Übergabe, Rückkehr, Bindung | Gesamttest | nein | Im Test, mit EduKSX-Ident noch nicht erprobt |
| 6g | Konto und Anmeldung der Lehrperson | ja; im Core war nichts zu ergänzen | nein | Im Test, mit EduKSX-Ident noch nicht erprobt |
| 6h | Einladung, Bindung und Konto der Leitung; vor dem Einschalten von 6e | ja | nein | Im Test, mit EduKSX-Ident noch nicht erprobt |

Alles bleibt hinter einem Schalter, ab Werk aus.

Hinweise aus der Prüfung von 6c und 6d für die folgenden Teile:

| Hinweis | Gilt für | Status |
| --- | --- | --- |
| Schutz der Versuche (2119) vor der ersten Seite | 6e | Im Test |
| Was die Schulverwaltung vom Stand «eingelöst» sieht (1538) | 6e | Im Test: nichts; der Stand kommt mit 6f nur für die Rechteverwaltung |
| Zugänge vergeben nur in einer Sitzung über EduKSX-Ident | 6f | Im Test |
| Eine in Ident bestätigte, hier noch nicht übernommene Zuweisung zählt bis zum nächsten Abgleich als «nur EduKSX-Ident kennt» | 6f | Im Test |
| Nach dem Ausschalten auch bestehende Zugänge zählen, bevor das Token weg darf (2123) | 6f | Im Test |
| Eine in Ident ausgesetzte Zuweisung fehlt in dessen Liste und beendet die Bindung endgültig; das gehört in die Bedienhilfe | 6f | Im Test |
| Ident kann die Kennung einer Zuweisung im Token austauschen; sie nie ungeprüft mit der Bindung vergleichen | 6g | Im Test: verglichen nur beim ersten Mal, danach zählen Konto und Klasse (2136) |

## 10. Tests

SQLite und PostgreSQL, nur erfundene Daten: Link gegen Übergabe und Übernahme sowie Abschluss gegen Übernahme gleichzeitig, genau einer gewinnt; jede
Kaskade; Migration vor und zurück; Token ohne Bindung, mit fremder Klasse oder nach dem
Abschluss ohne Zugriff; gleiche Anzeige, Sperre und Meldung für die Leitung bei Link, Ident und Ablehnung; fremde Gemeinde 404; kein Code in Datenbank, Protokoll oder
Versandprotokoll; verlorene Antwort und Ausfall ohne doppelte Wirkung; Kennung eines Codes nie zweimal; Übergabe verfällt und gelingt beim zweiten Mal;
Sicherung mit altem Vorschlag; Sperre mit echten Daten bei Aktion, Versand, Abgleich und Befehl; Anfragen und Antworten gegen die Schemas;
vierte Leitung abgewiesen; Ende der Rolle löscht nur deren Vorschläge; Leitung aus Ident verwaltet keine Personen der Gemeinde; Adresse von
Ident mit fremdem Host, Port oder Benutzerteil; Rückkehr mit fremder oder abgelaufener Kennung; vierter Code abgewiesen; mehrere
Zuweisungen im Token nie zusammengefasst; Prüfwerte nach SP23.

## 11. Zurückmelden an EduKSX-Architektur

Beantwortet mit EduKSX-Architektur #443 (UT6, UT14, UT16, SP23), ausser der Frist für die Rolle der Leitung.

| Punkt | Vorschlag | Status |
| --- | --- | --- |
| Rolle der Leitung hat in IA13 keinen Weg (P1) | Geltungsbereich «abgebende Schulgemeinde» ergänzen | 🟢 Erledigt (EduKSX-Architektur #443 Punkt 1) |
| Rechte mit zweiter Person gegen UT14 (P2) | Ausnahme oder Ausschluss festhalten | 🟢 Erledigt: ausgeschlossen (#443 Punkt 2) |
| «Erledigt» (UT14) gegen sofortiges Löschen (UT6) | Die Leitung sieht nur offene Vorschläge, «erledigt» heisst: nicht mehr in der Liste | 🟢 Erledigt (UT16) |
| Frist des Vorschlags und Frist des Codes, je 14 Tage | Der Code endet mit dem Vorschlag | 🟢 Erledigt (UT16) |
| Zurückgezogener oder abgewiesener Code sieht aus wie «offen» | «Neuen Link senden» mit neuer Kennung, höchstens drei | 🟢 Erledigt (UT16) |
| Adresse der Seite von Ident, Rücksprung und Berechnung des Prüfkennzeichens | Festlegen | 🟢 Erledigt (UT16) |
| Löscht das Löschen eines Codes auch eine offene Übergabe? | Ja | 🟢 Erledigt (UT16) |
| Die Registry kann eine einzelne Zuweisung nicht beenden | Eigener Aufruf, nur durch die Rechteverwaltung ausgelöst | 🟢 Erledigt (UT16) |
| Muss die Rolle der Leitung ohne Bindung an eine Organisation in Ident kürzer befristet sein? | Im Konzept ZU PRÜFEN (UT6, UT13) | Offen |
| Trägt das Token Übertritt, Gemeinde und Klasse zusammen? | Ausdrücklich festhalten | 🟢 Erledigt (UT16) |
