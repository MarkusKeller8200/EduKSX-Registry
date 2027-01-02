<?php

namespace App\Data;

/**
 * Zweck, Rechtsgrundlage und Löschfrist je Tabelle (DB-Standard B2/B9, IDG Kanton Zürich). Fristen ausserhalb des
 * Lösch-Jobs sind ein VORSCHLAG aus dem Datenmodell- und Architekturplan vom 2026-12-04 (ZU PRÜFEN, Konzept registry R9). Der Lösch-Job
 * registry:loeschfristen (#22, App\Retention) setzt die Fristen der Übertrittsdaten um; Kategorien und Status in
 * App\Retention\RetentionCatalog und DATENSCHUTZ § 2 «Frist je Datenkategorie». Stichtag ist der Beginn des
 * Sek-Schuljahrs (nie closed_at, Auflage 144). Die Fristen des Lösch-Jobs sind am 26. und 28.12.2026 beschlossen,
 * Einzelheiten nach DATENSCHUTZ § 2 noch offen.
 */
final class Purposes
{
    private const LEGAL_BASIS = '§ 32 VSG, § 39 VSV';

    private const TRANSITION = 'Übertrittsverfahren Primar → Sek und Grundlage der Klasseneinteilung';

    /** @return array<string, array{purpose: string, legal_basis: string, retention: string, proposal: bool}> */
    public static function all(): array
    {
        return [
            'role_requests' => [
                'purpose' => 'Vier-Augen-Vergabe von Administration und sensiblen Rollen mit Auftragsreferenz (U32, Auflagen 84, 85)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => '1 Jahr nach Entscheid (Löschjob registry:rollenantraege-aufraeumen, täglich), mit dem Konto der Zielperson; antragstellende bzw. bestätigende Person bei Löschung ihres Kontos leer',
                'proposal' => true,
            ],
            'users' => [
                'purpose' => 'Anmeldung der Verwaltung Sek (Notfall- und Verwaltungskonten, Entscheid U6) und der Schulverwaltungen der Primarschulgemeinden für die Lieferung der Listen (#111, an eine Schulgemeinde gebunden); Name und dienstliche Adresse neuer Konten aus EduKSX-Ident, nur einmal beim Anlegen und nach eigener Bestätigung der Person (#432, ab Werk aus); Grund der Sperre (Funktion entfallen, ungenutzt, nach dem Öffnen nicht angemeldet), Beginn des Ruhens davor und letzte Meldung aus Ident dazu, für die Frist zur Prüfung und das Wecken, wenn Ident die Person wieder nennt; danach das Datum, bis zu dem sie sich anmelden muss, die Zahl der Öffnungen von Hand in Folge und ob es das letzte war (#481) oder nach einer Prüfung zu zweit erfolgte, dafür Grund aus fester Liste und antragstellendes Konto; wann und aus welchem Grund (feste Liste) die Schule es nach einer Löschmeldung behielt, ob ein Antrag auf Löschung ein Konto einer lernenden Person betrifft (#488) und wie viele Tage die Frist wegen eines Ausfalls der Anmeldung ruhte (#484); seit wann sich die Person nur noch mit einer Funktion für den Halt anmeldet, damit allein dessen Seiten offen bleiben (#508); seit wann die Bestätigung der E-Mail-Adresse aussteht, damit ein Konto erst danach aktiv ist (#593), nach einer Änderung die letzte bestätigte Adresse für Mitteilungen bis zur Bestätigung der neuen und das Datum der Änderung (Auflagen 1643, 1647); wann das Passwort zuletzt über einen Link oder von einer anderen Person gesetzt wurde, damit das Postfach nie der einzige Faktor ist, Grund einer Sperre aus fester Liste, seit wann EduKSX-Ident das Konto sperrt, und, nur bei geschützten Konten nach einem Sicherheitsvorfall, das Konto, das gesperrt hat, damit eine andere Person entsperrt (#532, Auflagen 2110–2117); Anmeldung abgebender Klassenlehrpersonen mit bestätigtem Zugang aus EduKSX-Ident zu den Formularen ihrer Klasse und der Leitungen abgebender Schulgemeinden zur Liste ihrer Gemeinde, und seit wann, damit ein Konto ohne Zugang gleich verschwindet (#510, ab Werk aus); dazu zwei Notfallkonten ohne Bezug zu einer Person für den Ausfall von EduKSX-Ident (#432, bis sie auf dem Server entfernt werden)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit); für Name und Adresse § 8 IDG, gesetzliche Aufgabe der Schule (Übertritt, § 32 VSG, § 39 VSV) – ZU PRÜFEN',
                'retention' => 'bis zur Umstellung auf Entra-OIDC bzw. Austritt der Person; direkt angelegte Konten ohne bestätigte Adresse gelöscht nach 30 Tagen (#593, Auflage 1646); ungenutzte Konten der Verwaltung Sek ohne wirksame Zuweisung, auch verknüpfte, gesperrt nach 12 Monaten ohne Anmeldung (#432, Auflagen 1314, 1448, 2165); Konten aus Ident auch gesperrt, wenn ihre Funktion wegfällt, Prüfung innert 90 Tagen (Auflage 1452, Frist ZU PRÜFEN); Datum für die Anmeldung nach dem Öffnen bis zur Anmeldung mit passender Funktion, längstens bis zur erneuten Sperre am Tag nach Ablauf oder, nur für den Halt, bis zum Ablauf (90 Tage, Auflage 1469, ZU PRÜFEN); Zahl der Öffnungen von Hand und das Merkmal «letztes Öffnen» bis zur nächsten Anmeldung mit passender Funktion oder mit dem Konto, wie die Ruhetage spätestens 12 Monate nach dem Ende der Zuordnung zu EduKSX-Ident, wenn keine neue besteht (Auflage 1472, Dauer ZU PRÜFEN); Beginn der Anmeldungen nur für den Halt bis zur nächsten Anmeldung mit passender Funktion, zum Sperren oder zum Ende der Zuordnung (Auflage 1505); Antrag und Grund bis zum Entscheid, längstens 7 Tage, «Behalten» bis zum Öffnen (nach 12 Monaten erneut geprüft, Auflage 1495, Frist ZU PRÜFEN), Ruhen bis zum Ende der Frist, nach dem letzten Öffnen bis zum nächsten Öffnen, zur nächsten Anmeldung mit passender Funktion oder mit dem Konto (Auflagen 1482, 1491, 1493); gesperrte Konten der Verwaltung Sek löscht die Schule nach Prüfung frühestens 30 Tage nach der Sperre (#436, Auflage 1296), Konten lernender Personen aus EduKSX-Ident ohne Wartezeit, zu zweit (#488, Auflage 1453); Anträge auf Löschung höchstens 7 Tage; Grund der Sperre und sperrendes Konto bis zum Entsperren, Sperre aus EduKSX-Ident bis zur nächsten Anmeldung darüber (#532); Konten abgebender Klassenlehrpersonen gelöscht 30 Tage nach der letzten Anmeldung, wenn kein Zugang mehr besteht, ohne passenden Zugang bei der Anmeldung, spätestens am Folgetag (#510, Auflagen 2135, 2139); Konten der Leitungen, die mit einem Zugang aus EduKSX-Ident entstanden sind, gelöscht 30 Tage nach der letzten Anmeldung, wenn kein Zugang mehr besteht, ein dabei ersetztes Konto 30 Tage nach der Sperre (#510, Auflagen 2143, 2145, Frist ZU PRÜFEN); Konten der Primar-Verwaltung gesperrt mit der Archivierung der Schulgemeinde; nach dem Übertritt (Stichtag + 3 Monate) oder nach 12 Monaten ohne Anmeldung, je 30 Tage vorher angekündigt: persönliche Konten gelöscht, Zugang der Schulgemeinde ausgesetzt und mit der nächsten Einladung oder nach weiteren 12 Monaten gelöscht (Löschjob registry:loeschfristen (#257, täglich), Auflagen 960, 961, 1630; Entscheid 26.12.2026)',
                'proposal' => true,
            ],
            // Anmeldung mit EduKSX-Ident (#430, Auflage 1303)
            'identity_links' => [
                'purpose' => 'Anmeldung bestehender und aus EduKSX-Ident angelegter Konten der Verwaltung Sek (#432), der Schulverwaltungen der Primarschulgemeinden (#433), ihrer Leitungen und abgebender Klassenlehrpersonen (#510) über EduKSX-Ident: Aussteller, Kennung der Person bei Ident und Zeitpunkt der Verknüpfung; keine E-Mail-Adresse, kein Name, kein Token',
                'legal_basis' => '§ 7 IDG (Informationssicherheit); § 8 IDG, gesetzliche Aufgabe der Schule (Übertritt, § 32 VSG, § 39 VSV) – ZU PRÜFEN',
                'retention' => 'bis zum Lösen durch die Person oder die Benutzerverwaltung, bis zur Änderung der E-Mail-Adresse, zum Zurücksetzen des zweiten Faktors, zum Wechsel zwischen Verwaltung Sek und Primar-Verwaltung oder zum Wechsel der Schulgemeinde, spätestens mit dem Konto; bei Konten ohne eigenes Passwort nur durch das Umstellen auf dem Server, durch «Behalten» nach einer gemeldeten Löschung oder mit dem Konto',
                'proposal' => true,
            ],
            // Zweiten Faktor zurücksetzen (#532)
            'account_factor_resets' => [
                'purpose' => 'Verlorenen zweiten Faktor sicher ersetzen: Konto, antragstellende und bestätigende Person, Stand, Zeitpunkte, Fehlversuche; Link und Code nur als Prüfwert',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'Antrag höchstens 7 Tage, Link und Code 60 Minuten, abgeschlossene Vorgänge 30 Tage; der letzte bleibt, bis die Person einen neuen zweiten Faktor hat, spätestens mit dem Konto',
                'proposal' => true,
            ],
            // Bestandsabgleich mit EduKSX-Ident (#431)
            'ident_reconciliation_marks' => [
                'purpose' => 'Verpasste Löschungen und Entzüge aus EduKSX-Ident nachholen und den Zugang bis zur Klärung ruhen lassen: Konto, Schule, Status und Zeitpunkte, dazu beim Abgleich je Konto, wer freigegeben hat (hier ungenutzt, bleibt leer); keine Kennung aus Ident',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis Ident die Person wieder nennt, bis zum bestätigten Austritt, zum Entscheid der Schule oder zum Lösen der Verknüpfung, spätestens mit dem Konto; bei ausgeschaltetem Abgleich bis zum Aufheben durch den Betrieb',
                'proposal' => true,
            ],
            // Sperre nach dem Lösen durch die Verwaltung (#442, Auflage 1336)
            'identity_link_blocks' => [
                'purpose' => 'Neue Verknüpfung mit EduKSX-Ident erst nach Freigabe durch die Benutzerverwaltung, damit nach einem verlorenen oder übernommenen Konto nur die richtige Person verknüpft: Konto, Aussteller, Zeitpunkte und wer das Konto geändert oder nach einer gemeldeten Löschung behalten hat (gibt nicht frei); dazu, wer gelöst oder freigegeben hat (entscheidet nicht über ein neues oder anderes Konto); bei einer falschen Verknüpfung das Konto, für das die Freigabe gilt; keine Kennung aus Ident',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis zur Klärung oder zur neuen Verknüpfung nach einer Freigabe (7 Tage gültig, ebenso die Angabe des anderen Kontos), spätestens mit dem Konto; die Konto-ID dieser Personen zusätzlich mit der Löschung ihres eigenen Kontos',
                'proposal' => true,
            ],
            'identity_link_requests' => [
                'purpose' => 'Anfrage einer Person an die Benutzerverwaltung, wenn sie ihr bisheriges Konto nicht selbst bestätigen kann: Prüfwerte der Kennung aus Ident und des Codes, bisheriges und allenfalls neu zugeordnetes Konto und Entscheid (#477)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis zur neuen Verknüpfung, mit dem Konto, höchstens 7 Tage (täglicher Lauf)',
                'proposal' => true,
            ],
            // Gelöste Identitäten zur Sperre (#432, Auflage 1455)
            'identity_link_block_identities' => [
                'purpose' => 'Eine gelöste Anmeldung bei EduKSX-Ident lässt sich nur wieder mit dem bisherigen Konto verknüpfen, auch nach der Freigabe; ein neues oder anderes ist ausgeschlossen, bis das bisherige gelöscht oder die Frist abgelaufen ist: Konto, Aussteller und Verweis auf die Kennung aus Ident, nur als Prüfwert mit eigenem Schlüssel; dient nur dieser Sperre',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis zur neuen Verknüpfung nach einer Freigabe, mit dem Konto, spätestens 12 Monate nach dem Lösen (täglicher Lauf; Frist ZU PRÜFEN)',
                'proposal' => true,
            ],
            // Personen der Primar-Verwaltung (#159 Teil A, Auflagen 430–436)
            'primary_office_profiles' => [
                'purpose' => 'Personen der Schulverwaltung einer Primarschulgemeinde: Name, Funktion, Ansprechperson und Telefon für die Zusammenarbeit mit der Sek; Bestätigung neuer Personen durch die Sek',
                'legal_basis' => '§ 7 IDG (Informationssicherheit); § 32 VSG, § 39 VSV (Übertritt)',
                'retention' => 'mit dem Konto bzw. beim Aussetzen des Zugangs der Schulgemeinde (Löschjob registry:loeschfristen, #257, Auflage 1630); unbestätigte Personen nach 30 Tagen (Löschjob registry:primar-personen-aufraeumen, täglich)',
                'proposal' => true,
            ],
            'transition_rounds' => [
                'purpose' => self::TRANSITION,
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Einschulung selbst ohne Kinderdaten, bleibt, ebenso bestätigte Überschneidungen im Terminplan (schedule_confirmations, #666) und Fristen, an die erinnert ist (schedule_reminders, #668), und die geplante Klassengrösse je Abteilung (planned_class_sizes, #709); Hinweise je Termin (schedule_notes) sowie Zeit und Ort der Infoveranstaltung (info_event_place, #724) Stichtag + 30 Tage (Löschjob registry:loeschfristen (#22, täglich), Auflage 1570; Entscheid Projektverantwortliche:r 28.12.2026), sofort mit «Übertrittsdaten löschen»; verantwortliche Personen samt Funktion und Telefon ebenso (#571), bei Löschung des Kontos sofort',
                'proposal' => true,
            ],
            'transition_planning_confirmations' => [
                'purpose' => 'Planung vor dem Eröffnen (#571): wer welchen Punkt wann bestätigt hat, mit Prüfwert über die bestätigten Angaben',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Einschulung; die bestätigende Person wird 30 Tage nach dem Stichtag (Löschjob registry:loeschfristen), mit «Übertrittsdaten löschen» oder mit ihrem Konto entfernt',
                'proposal' => true,
            ],
            'transition_data_transfers' => [
                'purpose' => 'Datenübernahme in die Schulverwaltung (#645): letzter Download je Datei mit Anzahl Kinder und Bestätigung der Übernahme, ohne Person',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Einschulung; Einschulungen werden derzeit nicht gelöscht, es bleiben nur Zeit und Anzahl',
                'proposal' => true,
            ],
            'transition_scopes' => [
                'purpose' => 'Übertritt für EduKSX-Ident (#510): zufällige Kennung, Schuljahr, Zustand, Nummer, bestätigter Stand und Versand sowie letzter Abgleich der Zugänge (Zeitpunkt, Ursache, Anzahl); Meldung ab Werk aus, nur ohne echte Daten einschaltbar',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'mit der Einschulung, bei gemeldeten Übertritten frühestens 30 Tage nach dem bestätigten Abschluss; letzter Stand (nur Kennungen) 30 Tage nach der Bestätigung (Dauer ZU PRÜFEN)',
                'proposal' => true,
            ],
            'transition_scope_municipalities' => [
                'purpose' => 'Zufällige Kennung der abgebenden Schulgemeinde in einem Übertritt (#510)',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis zum Abschluss der Einschulung',
                'proposal' => true,
            ],
            'transition_scope_classes' => [
                'purpose' => 'Zufällige Kennung der Klasse in einem Übertritt (#510)',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis zum Abschluss der Einschulung, mit der Klasse',
                'proposal' => true,
            ],
            'transition_claims' => [
                'purpose' => 'Codes und Zuweisungen, die EduKSX-Ident kennen kann (#510): nur Kennungen, damit dort nichts vergessen geht; der Code selbst steht nirgends',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis EduKSX-Ident das Löschen oder den Abschluss bestätigt hat, nach einem Austritt auch das Ende der Zuweisung',
                'proposal' => true,
            ],
            'transition_lead_invitations' => [
                'purpose' => 'Einladung der Leitung einer abgebenden Schulgemeinde an EduKSX-Ident (#510): Adresse verschlüsselt, Stand, wer eingeladen und das Prüfkennzeichen abgeglichen hat, während der Übergabe das bisherige Konto dieser Person, damit es die Registry mit der Übernahme sperrt',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis zur Übernahme, zum Rückzug oder Abschluss, höchstens 14 Tage',
                'proposal' => true,
            ],
            'transition_lead_bindings' => [
                'purpose' => 'Zugang der Leitung einer abgebenden Schulgemeinde über EduKSX-Ident (#510): Gemeinde, Konto, Enddatum',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis die Zuweisung endet, längstens bis zum Enddatum oder Abschluss der Einschulung',
                'proposal' => true,
            ],
            'restriction_periods' => [
                'purpose' => 'Löschfristen bei eingeschränkter Bearbeitung einhalten (#506, DB-Standard B13 EB6): Beginn und Ende je Kind, Person der Schullaufbahn oder Konto',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Konten und Schullaufbahn bis zum Ende der Nachfrist (30 Tage nach dem Aufheben), Kinder bis sie gelöscht sind',
                'proposal' => true,
            ],
            'transition_assignment_proposals' => [
                'purpose' => 'Vorschlag der Leitung, einer Lehrperson ihrer Gemeinde den Zugang über EduKSX-Ident zu geben (#510): nur Verweise und Stand',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis zum Entscheid oder Abschluss, höchstens 14 Tage',
                'proposal' => true,
            ],
            'transition_assignment_bindings' => [
                'purpose' => 'Zugang einer Lehrperson zu ihrer Klasse über EduKSX-Ident (#510): Klasse, Konto, Enddatum',
                'legal_basis' => self::LEGAL_BASIS.' (Bekanntgabe an EduKSX-Ident ZU PRÜFEN, KONZEPT-IDENT UT13)',
                'retention' => 'bis die Zuweisung endet, längstens bis zum Enddatum oder Abschluss der Einschulung',
                'proposal' => true,
            ],
            'sending_municipalities' => [
                'purpose' => 'Abgebende Primarschulgemeinden, Importprofil, Funktionskontakte und Anschrift für Briefe und Informationen zum Übertritt; Organisation in EduKSX-Ident, an der Zugänge enden (#1045)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange die Schulgemeinde zum Schulkreis gehört',
                'proposal' => true,
            ],
            'sending_schools' => [
                'purpose' => 'Abgebende Schulen und Schulhäuser, Anschrift für Briefe und Einladungen zum Übertritt',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange die Schule zur Schulgemeinde gehört',
                'proposal' => true,
            ],
            'transition_statistics' => [
                'purpose' => 'Statistik je Schuljahr nach der Löschung der Kinder (#615, Auflage 1629): nur Anzahlen, keine Namen von Personen, kein Verweis auf ein Kind',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'unbefristet; nur Anzahlen, Werte unter 5 werden nicht angezeigt (Entscheid 26.12.2026)',
                'proposal' => false,
            ],
            // Schulleitungen der Primar je Einschulung (#596, Auflage 1595)
            'sending_school_heads' => [
                'purpose' => 'Kontakt der Schulleitungen der Primarschulhäuser für Einladungen zu Übertrittsgesprächen (freiwillig, kein Zugang); Name bei den Teilnehmenden des Zweitgesprächs (#702) und knappe Mitteilung über Termin, Ort und Lehrperson Sek (#703); Einladung zur Anhörung (#735) und digitale Unterschrift des Zuteilungsentscheids 2',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Stichtag + 3 Monate wie die Klassenlehrpersonen, spätestens mit der Einschulung; Historie 30 Tage nach der Löschung (Löschjob registry:loeschfristen; Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => false,
            ],
            'transition_teachers' => [
                'purpose' => 'Zugang und Kontakt der Primar-Klassenlehrpersonen; Schulgemeinde für den Abgleich beim Import (#159 Teil B); Liste je Schulgemeinde mit protokolliertem Export ohne Notiz (#1029, Auflage 2639); Zeitpunkt eines gemeldeten Austritts, damit keine Zugänge mehr entstehen (#1045)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Stichtag + 3 Monate (Beginn des Sek-Schuljahrs); zurückgestellt bei Rekurs-Sperre, solange Unterzeichnende, ein gültiger Link oder Versandprotokoll bzw. Unterschriftsauftrag zu ihren Links darauf verweisen; Historie 30 Tage nach der Löschung (Löschjob registry:loeschfristen (#257, täglich), Auflagen 146, 962, 964; Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => true,
            ],
            'transition_classes' => [
                'purpose' => self::TRANSITION,
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Einschulung',
                'proposal' => true,
            ],
            'transition_class_teachers' => [
                'purpose' => 'Klassenlehrpersonen je Klasse (Formular, Zugang)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Klassenlehrperson bzw. der Einschulung (Löschjob registry:loeschfristen (#257, täglich))',
                'proposal' => true,
            ],
            'transition_students' => [
                'purpose' => self::TRANSITION.'; Personalien nach Formular der Sekundarschule (U12, U13); Schulgemeinde und BISTA-Ampel auch ohne Klasse (#159 Teil B); Resultat nach dem Abschluss (Gymiprüfung, Sportschule, Privatschule) nur, damit das Kind nicht eingeteilt wird (#324, Auflagen 1231–1233; Zweck «nicht bestanden» ZU PRÜFEN); Liste je Schulgemeinde für Vollständigkeit, Rückfragen und Übernahme durch die Schulverwaltung, mit protokolliertem Export (#1029, Auflage 2631)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Kind mit allen Übertrittsdaten Stichtag + 3 Monate, übernommen oder nicht (Entscheid 26.12.2026, Auflage 1628); früher von Hand mit «Übertrittsdaten löschen», frühestens Stichtag + 30 Tage (R9, #363); Rekurs-Sperre; Löschjob registry:loeschfristen (#22, täglich); K2–K4 sofort bei Nicht-Eintritt; Stichtag = Beginn des Sek-Schuljahrs; weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'transition_student_details' => [
                'purpose' => 'Weitere Angaben der Gemeindeliste für die Übernahme in Escola und die BISTA (#159 Teil B, Entscheid 09.12.2026); das Geschlecht zusätzlich für gemischte Klassen im Vorschlag der Klasseneinteilung (#742, Entscheid 28.12.2026, Auflage 2050), nur zur Berechnung; K5 besondere Angaben: Ansicht nur Sekretariat, in der Liste der Lernenden je Schulgemeinde und ihrer Excel-Datei auch Administration (#1029, U187, Auflagen 2630–2643, ZU PRÜFEN), Import auch Administration',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflagen 450–457)',
                'retention' => 'Stichtag + 3 Monate wie K2, Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid 26.12.2026); früher nach dem Escola-Export ZU PRÜFEN (Auflage 456); sofort bei Nicht-Eintritt; weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'transition_guardians' => [
                'purpose' => 'Erziehungsberechtigte und Kontakte (Formular der Sekundarschule); Name und Anschrift im Brief «Klassenzuteilung» (#739); Vermerk «keine Zustellung» nur als Zeitpunkt, ohne Grund (#327, Auflage 1235); Antworten zur Bildverwendung, damit die Schule nur erlaubte Aufnahmen macht (#878, Auflage 2235); Antwort zu den weiteren Angaben an die neue Schule mit Zeitpunkt und Fassung des Textes (#1081, UT13)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Stichtag + 3 Monate (Beginn des Sek-Schuljahrs), Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid 26.12.2026); sofort bei Nicht-Eintritt',
                'proposal' => true,
            ],
            'transition_forms' => [
                'purpose' => 'Formular der Sekundarschule: Gymnasium/Privatschule, Bemerkungen, Beilage «Fördermassnahmen» (U14); Vermerk «Mit den Eltern geprüft» nur als Zeitpunkt (#193, Auflage 602); Prüfstand der Verwaltung mit Anlass der erneuten Prüfung (#691); Anmeldung Sportschule (#324, U67); geplantes Datum des Standortgesprächs, mit Freigabe im Elternzugang (#744, U103), und mit welcher erziehungsberechtigten Person es vereinbart ist, nur damit bei geschützten Kontaktangaben allein sie es sieht (#1080, Auflage 2742)',
                'legal_basis' => self::LEGAL_BASIS.', VSM (ZU PRÜFEN)',
                'retention' => 'Beilage «Fördermassnahmen» (K4), «erforderlich», Papierbestätigung und Grund des Wiederöffnens (reopen_reason_category, #86) am 31.10. des ersten Sek-Jahres (U14; Löschjob registry:loeschfristen (#22, täglich)); Prüfstand (reviewed_at/by, review_cause) und geplantes Datum des Standortgesprächs (sonst leer, sobald das Gespräch stattgefunden hat) Stichtag + 30 Tage (Entscheid Projektverantwortliche:r 28.12.2026); übrige Angaben mit dem Kind; Beilage «Fördermassnahmen», Bemerkungen, Grund des Wiederöffnens und Gespräch voraussichtliche Zuteilung (geplant und durchgeführt) sofort bei «nicht eintretend» (#67, U31); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'transition_measures' => [
                'purpose' => 'Sonderpädagogische Massnahmen der 6. Klasse (Beilage «Fördermassnahmen», befristete Ausnahme U14)',
                'legal_basis' => 'VSG §§ 33 ff., VSM (ZU PRÜFEN)',
                'retention' => 'spätestens 31.10. des ersten Sek-Jahres (Löschjob registry:loeschfristen (#22, täglich), U14); keine Übernahme in die Schullaufbahn; sofort bei «nicht eintretend» (#67, U31); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'transition_special_needs' => [
                'purpose' => 'Beilage «Fördermassnahmen» je abgebende Lehrperson, damit jede nur Angaben der eigenen Klasse sieht und die Herkunft belegt ist (#1044, KONZEPT-IDENT UT9)',
                'legal_basis' => 'VSG §§ 33 ff., VSM (ZU PRÜFEN)',
                'retention' => 'wie transition_measures und immer zusammen damit (Löschjob registry:loeschfristen (#22, täglich), U14)',
                'proposal' => true,
            ],
            'import_runs' => [
                'purpose' => 'Nachvollziehbarkeit der Importe (ohne Dateiinhalt), Importprotokoll je Zeile ohne Namen und Werte',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Stichtag + 30 Tage, zurückgestellt bis der Lieferauftrag der Schulgemeinde abgeschlossen ist; spätestens mit der Einschulung (Löschjob registry:loeschfristen (#257, täglich), Auflagen 136, 965; Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => true,
            ],
            'import_rows' => [
                'purpose' => 'Vorschau, Fehler und Dubletten eines Imports',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'bei Übernahme oder Verwerfen, spätestens nach 24 Stunden',
                'proposal' => false,
            ],
            'access_links' => [
                'purpose' => 'Zugang der Klassenlehrperson zu ihrer Klasse; Link, Einmalcodes, Fehlversuche und Sitzung führt der Zugang ohne Konto im Core (#440, Tabellen guest_accesses, guest_access_codes, guest_access_sessions, guest_access_steps)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => '30 Tage nach Ablauf bzw. Widerruf; im Core Zugang mit dem Eintrag, widerrufene Hüllen und Sitzungen 30 Tage, Codes und Schritte 1 Tag nach Ablauf; zurückgestellt, solange Versandprotokoll oder Unterschriftsauftrag darauf verweisen (Löschjob registry:loeschfristen (#257, täglich), Auflagen 962, 963; Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => true,
            ],
            'one_time_codes' => [
                'purpose' => 'Zweiter Schritt beim Zugang (Einmalcode); seit #440 leer, die Codes stehen in guest_access_codes',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'Seit #440 leer; früher Code 10 Minuten gültig, gelöscht nach 24 Stunden, spätestens mit dem Zugangslink (Löschjob registry:loeschfristen (#257, täglich), Auflage 963)',
                'proposal' => true,
            ],
            'placement_decisions' => [
                'purpose' => 'Zuteilungsentscheid 1 und 2 nach VSA-Vorlage; Stufe 3: Überweisung mit Nachweis, wer sie veranlasst hat (feste Auswahl, ohne Namen) und wann sie erfasst wurde (#829, U155), Entscheid und Eröffnung der Schulpflege der Sekundarstufe mit Rekurs (#66, U29, U38), von der Anhörung nur das Datum (#706, U92) oder der Grund, warum keine stattfand (feste Auswahl, #830, U126), ohne Begründung und Akten; Abteilungswunsch der Eltern beim ZE1 «nicht einverstanden» nur zur Vorbereitung des zweiten Gesprächs (#214, U50, Auflage 675); Aktennotiz zum Zweitgespräch (Zuteilungsentscheid 2, höchstens 1000 Zeichen, verschlüsselt, nicht für die Eltern; #325, Auflage 1234, Archivpflicht ZU PRÜFEN); bei zwei erfassten Personen, wer am Gespräch dabei war, nur um die nötigen Unterschriften zu bestimmen (#831, U129, Auflage 2243); Brief zum Entscheid der Schulpflege je Elternteil, nicht gespeichert (#740)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit dem Kind, Stichtag + 3 Monate, nie bei erfasster Überweisung, laufendem Rekurs oder laufender Rekursfrist (Entscheid 26.12.2026, Auflage 1628); Aufbewahrung danach im Schülerdossier der Sekundarschule; Gesprächsbemerkung, Anwesenheit, Nachweis der Überweisung, Adressen ZE2 und Abteilungswunsch der Eltern sofort bei «nicht eintretend» (#67, U31, Auflage 673); Abteilungswunsch geleert, sobald die Eltern einverstanden sind; Anwesenheit geleert, sobald eine erfasste Person wechselt; Löschjob registry:loeschfristen (#22, täglich); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'learners' => [
                'purpose' => 'Schullaufbahn der Lernenden (#32); Personalien nur zum Erkennen, bis connect sie liefert',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Löschvorschlag nach dem Austritt, sobald das folgende Schuljahr seit 30 Tagen läuft und keine Rekurs-Sperre besteht (R9); gelöscht auf Knopfdruck mit frischem zweitem Faktor (Schullaufbahn › Löschvorschlag, #256) samt Ereignissen, Klassenzuteilungen, Massnahmen und Historie; der Lösch-Job registry:loeschfristen zählt nur (Kategorie «career»); archiviert in der Schulverwaltungsanwendung, nicht in der Registry (Auflage 977)',
                'proposal' => true,
            ],
            'career_events' => [
                'purpose' => 'Ereignisse der Schullaufbahn: Eintritt, Übertritt, Promotion, Repetition, Wechsel, Austritt (#32)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der lernenden Person (Löschvorschlag R9, #256; Lösch-Job registry:loeschfristen zählt nur); einzeln gelöschte Ereignisse: Historie 30 Tage nach der Löschung (U58); archiviert in der Schulverwaltungsanwendung, nicht in der Registry (Auflage 977)',
                'proposal' => true,
            ],
            'career_measures' => [
                'purpose' => 'Sonderpädagogische Massnahmen je Lernende mit Zeitraum (#83, Konzept registry §1)',
                'legal_basis' => 'VSG §§ 33 ff., VSM (ZU PRÜFEN, Auflage 223)',
                'retention' => 'mit der lernenden Person (Löschvorschlag R9, #256; Lösch-Job registry:loeschfristen zählt nur); eigene Frist 1 Jahr nach Ende der Massnahme für weiterhin aktive Personen ZU PRÜFEN (Auflage 225)',
                'proposal' => true,
            ],
            'outbox_events' => [
                'purpose' => 'Meldung von Änderungen der Schullaufbahn an connect als Ereignisse registry.* (#82), nur IDs',
                'legal_basis' => self::LEGAL_BASIS.' (Abgleich mit connect, Auflage 226 ZU PRÜFEN)',
                'retention' => 'zugestellt 30 Tage nach Zustellung, sonst 90 Tage nach Erfassung (Löschjob registry:ereignisse-aufraeumen, täglich)',
                'proposal' => true,
            ],
            'mail_connections' => [
                'purpose' => 'Verbindungen für den E-Mail-Versand (Server bzw. Anbieter, Absender, Zugangsdaten verschlüsselt; #107; auch die Anmeldung des Versandkontos bei Microsoft, #1071)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'bis die Administration die Verbindung löscht; Zugangsdaten beim Entfernen oder Trennen sofort',
                'proposal' => true,
            ],
            // Lieferaufträge an die Primarschulgemeinden (#111, Auflage 256)
            'municipality_deliveries' => [
                'purpose' => 'Einladung der Schulverwaltung einer Primarschulgemeinde zur Lieferung der Liste, Frist, Erinnerung, Stand «geliefert» und «abgeschlossen» (BISTA vollständig, #159 Teil B)',
                'legal_basis' => '§ 32 VSG, § 39 VSV (Übertritt); Rechtsgrundlage der direkten Lieferung ZU PRÜFEN (Auflage 257)',
                'retention' => 'mit der Einschulung',
                'proposal' => true,
            ],
            'email_dispatches' => [
                'purpose' => 'Nachweis des Versands von Zugang, Code, Erinnerung und Lieferaufträgen an die Primarschulgemeinden sowie des PDF an die Eltern (#205: nur gekürzte Adresse; ohne Inhalt, ohne Passwort)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'Stichtag + 30 Tage, inkl. Erinnerungen; PDF an die Eltern und Einladung zur Anhörung 30 Tage nach Versand (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => true,
            ],
            // Digitale Unterschrift über Deepsign (#16, U18–U23, Auflagen 147–166)
            'signature_requests' => [
                'purpose' => 'Auftrag und Nachweis der digitalen Unterschrift (Prüfsummen, Zeitpunkte, ohne Personendaten)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Beilage «Fördermassnahmen» am 31.10. des ersten Sek-Jahres (wenn beim Dienst gelöscht); Nachweis der übrigen Aufträge Stichtag + 3 Monate, Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid 26.12.2026); mit dem Kind; bei «nicht eintretend» (U31) sofort nur die signierten Dokumente, der Nachweis bleibt bis zu diesen Fristen (ZU PRÜFEN, Auflage 1504); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'signature_signees' => [
                'purpose' => 'Unterzeichnende Personen je Auftrag (Rolle, Stand, ohne Adressen)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit dem Auftrag (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            'signed_documents' => [
                'purpose' => 'Signiertes Formular und signierte Beilage «Fördermassnahmen» bis zur Ablage im Schülerdossier, über Escola oder als Download je Kind bzw. je Klasse (#732; ohne Beilage «Fördermassnahmen»), verschlüsselt',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => '30 Tage nach Übertragung nach Escola, spätestens 3 Monate nach dem Stichtag (Beginn des Sek-Schuljahrs), Rekurs-Sperre; Beilage «Fördermassnahmen» spätestens 31. Oktober des ersten Sek-Jahres (Auflage 154; Beilage «Fördermassnahmen» zusätzlich Löschjob registry:loeschfristen (#22, täglich)); sofort bei «nicht eintretend» (#67, U31); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            // Unterschriebene Blätter im Original (#833, U157, Auflagen 2434–2442)
            'signed_originals' => [
                'purpose' => 'Vor Ort unterschriebenes Blatt in unveränderter Form sowie ersetzte Fassungen unterschriebener Formulare und Entscheide (vor Ort, Scan, Deepsign) als Nachweis, was wann unterschrieben war und was eine Korrektur geändert hat; verschlüsselt, ersetzte nur für die Verwaltung',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflagen 260, 610)',
                'retention' => 'wie das Blatt vor der Korrektur, nie länger: 3 Monate nach Beginn des Sek-Schuljahrs bzw. 30 Tage nach der Übertragung nach Escola, Rekurs-Sperre (Löschjob registry:scans-aufraeumen); Beilage «Fördermassnahmen» spätestens 31. Oktober des ersten Sek-Jahres (Löschjob registry:loeschfristen), beim Wiederöffnen sofort; alles sofort bei «nicht eintretend» (U31); einzelne ersetzte Fassungen jederzeit löschbar; weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'escola_transfers' => [
                'purpose' => 'Nachweis der Übertragung signierter Dokumente ins Escola-Dossier und Rückgängigmachen (Escola-IDs, Stand, feste Fehlercodes, ohne Namen und Inhalte)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'spätestens mit dem Kind, Stichtag + 3 Monate (Löschjob registry:loeschfristen (#22, täglich), Auflage 1628); 1 Jahr nach der Übertragung (Löschjob registry:escola-protokoll-aufraeumen, täglich); Verweis auf das Kind wird mit dem Kind geleert (vorläufig)',
                'proposal' => true,
            ],
            // Assistent Übertritt (#112, Auflage 247)
            'transition_municipality_reviews' => [
                'purpose' => 'Bestätigung der Sek-Verwaltung, dass Klassen und Klassenlehrpersonen einer Schulgemeinde geprüft sind (Voraussetzung Sammelversand), nur IDs, Zeitpunkt, Prüfsumme des Klassenbestands und Prüfstand mit Klassennamen und Prüfwerten (HMAC) zu Name und Adresse der Lehrpersonen, um Änderungen seit der Bestätigung zu zeigen (#690)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Stichtag + 30 Tage (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026)',
                'proposal' => true,
            ],
            // Paket P3 (#114, #115, Datenschutz-Auflagen 260–269); Rechtsgrundlage ZU PRÜFEN (Auflage 260, #45)
            'second_talk_plans' => [
                'purpose' => 'Planung des zweiten Übertrittsgesprächs mit einer Lehrperson der Sekundarschule (Termin, Ort; Termin auch durch die Klassenlehrperson, #215; Anzeige im Terminplan der eigenen Klasse, #676) und Mitteilung ohne Link an die Lehrpersonen (#114) und zur Information an die Schulleitung des Primarschulhauses (#703)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 260)',
                'retention' => 'Stichtag + 30 Tage, Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026); sofort bei «nicht eintretend» (U31)',
                'proposal' => true,
            ],
            // Betriebsvertrag (#1061, AD122, Auflagen 2660–2665)
            'operating_contracts' => [
                'purpose' => 'Angaben zum Vertrag über das Bearbeiten im Auftrag mit der Firma, welche die Registry betreibt (Parteien, Beauftragte, Fristen, Beträge), zum Erzeugen des Vertrags; bei einer Einzelfirma Name und Adresse ihrer Inhaberin oder ihres Inhabers',
                'legal_basis' => '§ 6 IDG, § 25 IDV (Bearbeiten im Auftrag)',
                'retention' => 'Name und Adresse der Firma bis 30 Tage nach dem Vertragsende (Löschjob registry:loeschfristen, Auflage 2663); übrige Angaben ohne Personenbezug, solange die Schule die Registry nutzt. Der unterschriebene Vertrag liegt bei der Schule, nicht in der Registry',
                'proposal' => true,
            ],
            'prior_checks' => [
                'purpose' => 'Angaben der Schule zur Vorabkontrolle und Datenschutz-Folgenabschätzung (Vorhaben, genutzte Funktionen, Begründungen, Regeln, Sicherheit) zum Erzeugen des Dokuments, dazu der Beginn der Vorbereitung; nur Funktionen, keine Namen vorgesehen (#1070, Auflage 2670)',
                'legal_basis' => '§ 10 IDG, § 24 IDV (Vorabkontrolle)',
                'retention' => 'solange die Schule die Registry nutzt; ohne Personenbezug. Das eingereichte Dokument liegt bei der Schule, nicht in der Registry',
                'proposal' => true,
            ],
            'operating_contract_people' => [
                'purpose' => 'Unterzeichnende des Betriebsvertrags und Kontakte bei Vorfällen (Name, dienstliches Telefon); nur die Administration sieht sie',
                'legal_basis' => '§ 6 IDG, § 25 IDV (Bearbeiten im Auftrag), § 12a IDG (Meldung von Vorfällen)',
                'retention' => '30 Tage nach dem Vertragsende (Löschjob registry:loeschfristen); sofort beim Leeren des Namens; Historie 30 Tage nach der Löschung (Entscheid Projektverantwortliche:r 02.01.2027)',
                'proposal' => false,
            ],
            // Lehrpersonen für Zweitgespräche (#216, U52, Auflagen 682–684, 691); Rechtsgrundlage wie Auflage 260 (ZU PRÜFEN, #45)
            'second_talk_teachers' => [
                'purpose' => 'Liste der Lehrpersonen der Sekundarschule, die die Schulleitung Sek für Zweitgespräche meldet (Name, dienstliche Adresse, optional dienstliches Telefon und Erreichbarkeit, #222; optional Schulhaus, unterrichtete Abteilungen und Übernahme einer 1. Klasse, #702), zur Auswahl in der Planung des zweiten Gesprächs (#216); mit Freigabe der Schulleitung zusätzlich, damit die Klassenlehrperson das Datum eines Standortgesprächs mailen kann (#744; sie sieht nur Name und Schulhaus); befristet bis connect Lehrpersonen liefert',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 260)',
                'retention' => 'Stichtag + 3 Monate (Löschjob registry:loeschfristen (#22, täglich), Auflage 1628); Eintrag sofort beim Entfernen durch die Schulleitung',
                'proposal' => true,
            ],
            // Anfrage Zweitgespräch der Klassenlehrperson (#229, Auflagen 715–722); Rechtsgrundlage wie Auflage 260 (ZU PRÜFEN, #45)
            'second_talk_requests' => [
                'purpose' => 'Anfrage für ein Zweitgespräch, automatisch beim Speichern der Uneinigkeit im ZE1 (#703), mit freiwilliger kurzer Nachricht der Klassenlehrperson und Weiterleitung an die zuständige Schulleitung bzw. die Verwaltung Sek (#229); Stand offen, geplant, erledigt',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 260)',
                'retention' => '30 Tage nach «erledigt», spätestens Stichtag + 30 Tage, Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026); sofort bei «nicht eintretend» (U31); weitere Angaben bzw. Nachricht ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            // Gespräche planen (#198, Paket Z3, Auflage 603); Rechtsgrundlage wie Auflage 260 (ZU PRÜFEN, #45)
            'conversation_appointments' => [
                'purpose' => 'Planung des Zuteilungsgesprächs (ZE1) mit Eltern und Kind durch die Klassenlehrperson der eigenen Klasse (Datum, Zeit, Dauer, Ort); die Verwaltung Sek sieht nur die Anzahl (#198); ob eine Buchung der Eltern einen Verzicht aufgehoben hat (#1046); welche erziehungsberechtigte Person gebucht hat bzw. mit welcher der Termin vereinbart ist, nur damit bei geschützten Kontaktangaben allein sie ihn sieht (#1074, Auflagen 2734, 2735)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 260)',
                'retention' => 'Stichtag + 30 Tage, Rekurs-Sperre (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026); sofort bei «nicht eintretend» (U31)',
                'proposal' => true,
            ],
            // Anhörung vor der Schulpflege (#203, Paket Z8, Entscheid U45, Auflage 637); Rechtsgrundlage wie die Stufe 3 (U29)
            'board_hearings' => [
                'purpose' => 'Termin der Anhörung der Eltern vor der Schulpflege der Sekundarstufe (Datum, Zeit, Ort) und Einladung ohne Link an die Schulleitung der Primarschule und die Lehrperson der Sekundarschule (#203, #735, U45)',
                'legal_basis' => self::LEGAL_BASIS.' (wie Stufe 3, U29; ZU PRÜFEN, Auflage 637)',
                'retention' => 'sobald der Entscheid der Schulpflege erfasst ist (Auflage 637), sonst mit dem Kind (Einschulung); sofort bei «nicht eintretend» (U31)',
                'proposal' => true,
            ],
            // PDF des Zuteilungsentscheids per E-Mail an die Eltern (#205, Paket Z6, Entscheid D6, Auflagen 623–630)
            'parent_mail_requests' => [
                'purpose' => 'Vermerk, dass die Eltern im Gespräch den Zuteilungsentscheid (ZE1/ZE2) als PDF mit Passwort per E-Mail wünschen (wann, von wem, zuletzt gesendet); Grundlage für den Versand nur an erfasste Erziehungsberechtigte (#205)',
                'legal_basis' => self::LEGAL_BASIS.' (elektronische Zustellung an die Eltern ZU PRÜFEN, Auflage 630)',
                'retention' => 'mit dem Kind (Einschulung); sofort bei «nicht eintretend» (U31)',
                'proposal' => true,
            ],
            // Elternzugang ohne Konto (#224, Paket E1, Entscheid U55, Auflagen 730–750)
            'parent_accesses' => [
                'purpose' => 'Zugang der Erziehungsberechtigten ohne Konto je Kind und Person mit Link aus der Mail (bestätigte Adresse) und Papiercode; nur Hashes und Zeitpunkte, Link, Codes, Fehlversuche und Sitzung führt der Zugang ohne Konto im Core (#440), Vermerk «kein Elternzugang» ohne Grund (#224); Zeitpunkt der Mail zur Klassenzuteilung (#739) und der Mail mit dem Datum des Standortgesprächs samt diesem Datum (#744); Anmeldung mit oder ohne Brief und wann die Klassenlehrperson bzw. die Verwaltung das festgelegt hat (#745)',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang und elektronische Kommunikation ZU PRÜFEN, Auflagen 732, 733)',
                'retention' => 'mit der Person bzw. dem Kind (Einschulung); sofort bei «nicht eintretend» (U31) und beim Abschluss der Einschulung (Auflage 744); spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Gesprächsfenster für Eltern (#227, Paket E4, Auflage 748)
            'conversation_slots' => [
                'purpose' => 'Zeitfenster der Klassenlehrperson für das Zuteilungsgespräch (Beginn, Dauer, Ort, Nummer der Serie zum gemeinsamen Verschieben oder Löschen, #680), die Eltern im Elternzugang buchen (#227); ohne Bezug zu einem Kind',
                'legal_basis' => self::LEGAL_BASIS.' (wie Gespräche planen, ZU PRÜFEN, Auflage 260; Elternzugang Auflagen 732, 733)',
                'retention' => 'mit der Klasse (Einschulung); beim Abschluss der Einschulung',
                'proposal' => true,
            ],
            'conversation_slot_bookings' => [
                'purpose' => 'Buchung eines Gesprächsfensters durch die Eltern oder die Klassenlehrperson: Verbindung Fenster ↔ Termin des Kindes und wer gebucht hat (#227, #684)',
                'legal_basis' => self::LEGAL_BASIS.' (wie Gespräche planen, ZU PRÜFEN, Auflage 260; Elternzugang Auflagen 732, 733)',
                'retention' => 'mit dem Termin (Absage, Löschen durch die KLP, «nicht eintretend» U31) bzw. mit dem Fenster',
                'proposal' => true,
            ],
            // Provisorische Zuteilung der Klassenlehrperson (#288, Paket L2, Auflage 1100)
            'provisional_placements' => [
                'purpose' => 'Vorschlag der Klassenlehrperson für Abteilung und Stufen vor dem Zuteilungsgespräch, zur Vorbereitung des Gesprächs; wird im Schritt ZE1 nur zur Übernahme angeboten (ein ZE1 entsteht erst, wenn die KLP übernimmt und speichert), ohne Rechtswirkung (massgebend ist der ZE1); nie bei der Verwaltung, in Export, Statistik, PDF oder Escola (#288)',
                'legal_basis' => self::LEGAL_BASIS.' (wie ZE1, ZU PRÜFEN mit Auflagen 310, 326, 1100)',
                'retention' => 'bis der ZE1 mit Abteilung gespeichert ist; sofort bei «nicht eintretend» (U31) und beim Abschluss der Einschulung; mit Kind und Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Elterninfo der Klasse (#291 L5, #294 L8, Auflagen 1110, 1120–1122)
            'class_parent_infos' => [
                'purpose' => 'Betreff und Einleitung der Einladung an die Eltern, frei formuliert von der Klassenlehrperson (ohne Namen, Noten oder Angaben zu Kindern), und Freigabe der provisorischen Zuteilung für die Eltern der Klasse (#291, #294)',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang ZU PRÜFEN, Auflagen 732, 733, 1114)',
                'retention' => 'bis zum Abschluss der Einschulung; mit Klasse und Einschulung',
                'proposal' => true,
            ],
            // Verzicht auf einen Gesprächstermin (#294 L8, Auflage 1132)
            'conversation_waivers' => [
                'purpose' => 'Die Eltern teilen mit, dass sie auf einen Gesprächstermin verzichten, damit die Klassenlehrperson das Kind nicht mehr einplanen muss bzw. Kontakt aufnehmen kann (#294); nur der Zeitpunkt und die Person, damit bei geschützten Kontaktangaben jede nur ihren eigenen Verzicht sieht und die Klassenlehrperson ihn klären kann (#1074, Auflage 2738), kein Grund',
                'legal_basis' => self::LEGAL_BASIS.' (Pflicht zum Gespräch ZU PRÜFEN, Auflage 1132)',
                'retention' => 'sofort bei «nicht eintretend» (U31) und beim Abschluss der Einschulung; mit Kind und Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Vorinformation der Eltern vor dem Gespräch (#228, Paket E5, Auflage 743)
            'parent_preliminary_responses' => [
                'purpose' => 'Vorinformation einer erziehungsberechtigten Person vor dem Zuteilungsgespräch («einverstanden» bzw. «im Gespräch besprechen»), damit sich die Klassenlehrperson vorbereiten kann (#228); ohne Rechtswirkung, nie in Druck, Export, PDF oder Escola',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang ZU PRÜFEN, Auflagen 732, 733)',
                'retention' => 'bis der ZE1 mit der Erklärung der Eltern erfasst ist; mit Zugang und Kind (Einschulung), sofort bei «nicht eintretend» (U31) und beim Abschluss der Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Gelieferter Stand der Primarschulgemeinde (#1031, RS12)
            'delivered_students' => [
                'purpose' => 'Liste der Lernenden, wie die Primarschulgemeinde sie geliefert hat, damit sie ihre Lieferung vollständig prüfen kann (#1031, DB-Standard RS12); getrennte, verschlüsselte Kopie; AHV-Nummer, Herkunft, Sprache und besondere Angaben in eigener Spalte, nur mit zweitem Schalter und nur für freigegebene Konten (Auflagen 2723–2733); nie in Auswertung oder Übergabe',
                'legal_basis' => self::LEGAL_BASIS.' (Sammelliste ZU PRÜFEN, #22, #45, Auflage 2707)',
                'retention' => 'bis zum Abschluss der Lieferung, spätestens 30 Tage nach dem Liefertermin oder am Stichtag (registry:lieferungen-abschliessen, täglich); mit dem Kind, bei Wechsel der Gemeinde und beim Abschluss der Einschulung; bei «nicht eintretend» erst mit der Lieferung (Entscheid Projektverantwortliche:r 02.01.2027); spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich)); weitere Angaben bzw. Nachricht ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            // Freigabe geschützter Angaben im gelieferten Stand (#1031, RS12 d)
            'delivery_review_grants' => [
                'purpose' => 'Geschützte Angaben und Excel-Dateien der eigenen Lieferung nur für einzelne Konten der Primarschulgemeinde, je Gruppe beantragt und von einer zweiten Person der Sekundarschule bestätigt (#1031, DB-Standard RS12)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit)',
                'retention' => 'wirksam bis zum Ende der Lieferung oder des Zugangs, Antrag höchstens 7 Tage offen; Nachweis 1 Jahr nach dem Ende (registry:rollenantraege-aufraeumen, täglich), spätestens mit dem Konto oder der Einschulung; antragstellende bzw. bestätigende Person bei Löschung ihres Kontos leer',
                'proposal' => true,
            ],
            // Eingaben ohne Brief bis zur Bestätigung (#1046, RO21 c)
            'parent_pending_submissions' => [
                'purpose' => 'Gesuch, Rückzug, Rückmeldung, Verzicht, Bestätigung der Angaben, Ja zu Bildern oder Freigabe der Kontaktangaben einer Person, die sich ohne Brief anmeldet, bis die Schule sie bei der Person bestätigt hat (#1046); verschlüsselt, getrennt von den geltenden Angaben, nie in Listen, Export, Druck oder Übergabe',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang ZU PRÜFEN, Auflagen 732, 733)',
                'retention' => 'bis zum Bestätigen oder Verwerfen, höchstens 30 Tage (registry:elternmeldungen-aufraeumen, täglich); beim Umstellen auf Brief, mit Zugang und Kind (Einschulung), sofort bei «nicht eintretend» und beim Abschluss der Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Einladung einer zweiten erziehungsberechtigten Person (#846, U122, Auflagen 2217–2221)
            'parent_person_invitations' => [
                'purpose' => 'Eine erziehungsberechtigte Person lädt im Elternzugang eine zweite ein, damit diese ihre eigenen Angaben einträgt (#846). Vorname, Name und E-Mail-Adresse der eingeladenen Person sowie der Code stehen verschlüsselt und nur, solange die Einladung offen ist; vom Link nur ein Hash.',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang ZU PRÜFEN, Auflagen 732, 733, 2217)',
                'retention' => 'Angaben zur Person, Link und Code: geleert beim Absenden, Zurückziehen, nach 5 falschen Codes oder spätestens am Tag nach dem Ablauf (7 Tage). Stand und Zeitpunkte: mit dem Zugang, dem Kind, bei «nicht eintretend» (U31) und beim Abschluss der Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            // Meldungen der Eltern zu den Personalien (#225, Paket E2, Auflage 741)
            'parent_report_items' => [
                'purpose' => 'Korrekturen der Personalien und Angaben zu einer zweiten erziehungsberechtigten Person, gemeldet von den Eltern im Elternzugang, bis das Sekretariat sie übernimmt oder verwirft (#225); Wert verschlüsselt und beim Entscheid geleert',
                'legal_basis' => self::LEGAL_BASIS.' (Elternzugang ZU PRÜFEN, Auflagen 732, 733)',
                'retention' => '30 Tage nach dem Entscheid; mit dem Kind (Einschulung), sofort bei «nicht eintretend» (U31) und beim Abschluss der Einschulung; spätestens Stichtag + 3 Monate mit K2 (Löschjob registry:loeschfristen (#22, täglich))',
                'proposal' => true,
            ],
            'placement_wishes' => [
                'purpose' => 'Zuteilungswünsche der Eltern (Schulhaus, mit / nicht mit Kind, bei Lehrperson) als Hinweis für die Klasseneinteilung (#115, #204, #31), offene Schulhauswünsche auch als Anzahl in der Verteilungsprognose (#709), alle Arten im automatischen Vorschlag (#742), ein als «Berücksichtigt» vermerkter Schulhauswunsch vor der Schulhausregel (#861); erfasst durch die Verwaltung Sek, die Klassenlehrperson im Gespräch (U46) und die Eltern im Elternzugang, mit Grund aus fester Liste (#746, U102); von Gesuchen direkt an die Sekundarschule (Elternzugang, E-Mail) sieht die Klassenlehrperson nur, dass eines eingegangen ist, und das jüngste Datum, damit sie im Gespräch nicht doppelt fragt (Auflage 2032)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 260; «nicht mit Kind» Erforderlichkeit ZU PRÜFEN, Auflage 640)',
                'retention' => 'Stichtag + 30 Tage (nach der Klasseneinteilung), zurückgestellt bei Rekurs-Sperre des Kindes oder des genannten Kindes (Löschjob registry:loeschfristen (#22, täglich); Entscheid Projektverantwortliche:r 28.12.2026); mit dem Kind und mit dem genannten Kind; sofort bei «nicht eintretend» des Kindes oder des genannten Kindes (U31, Auflage 644); sofort, wenn die Eltern ihr Gesuch zurückziehen; nicht zugeordnete Namen spätestens 30 Tage nach der Frist «Einteilungsgesuche bis» (Auflage 1998)',
                'proposal' => true,
            ],
            // Klasseneinteilung (#31, F13, Auflage 536): Fristen mit den Übertrittsdaten bzw. mit der Person
            'secondary_school_houses' => [
                'purpose' => 'Schulhäuser der Sekundarschule für die Klasseneinteilung (#31), mit Farbe zur Kennzeichnung (#709), befristet bis connect sie liefert (KONZEPT-REGISTRY R6)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange das Schulhaus zur Schule gehört; nicht mehr genutzte archivieren; ablösen, sobald connect Schulhäuser liefert',
                'proposal' => true,
            ],
            'calendar_subscriptions' => [
                'purpose' => 'Kalenderabo des Terminplans (#667): persönliche Adresse eines Kontos der Verwaltung Sek, nur als Prüfwert, mit Datum und letztem Tag mit Anmeldung',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'bis die Person das Abo beendet oder eine neue Adresse erstellt, spätestens mit dem Konto',
                'proposal' => true,
            ],
            'teacher_calendar_subscriptions' => [
                'purpose' => 'Kalenderabo der Klassenlehrperson (#677): persönliche Adresse eines Zugangs zur Klasse, nur als Prüfwert, mit Datum',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'bis die Person das Abo beendet oder eine neue Adresse erstellt, sofort beim Widerruf des Zugangs; nach dessen Ablauf liefert die Adresse nichts mehr und wird mit dem Zugangslink gelöscht (Löschjob registry:loeschfristen, 30 Tage)',
                'proposal' => true,
            ],
            // Schulleitung je Schulhaus (#221, Auflagen 700–703)
            'secondary_school_house_heads' => [
                'purpose' => 'Zuständige Schulleitung je Schulhaus der Sekundarschule (Konto mit Rolle Schulleitung), für die Weiterleitung von Anfragen zu Zweitgesprächen an die zuständige Schulleitung (#221, #229) und dafür, welche Kinder eine Schulleitung sieht und welche Sek-Klassen sie pflegt (#439)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'solange die Zuständigkeit gilt; gelöscht mit dem Konto bzw. dem Schulhaus',
                'proposal' => true,
            ],
            // Regel Primarschulhaus → Sek-Schulhaus (#223, Auflagen 708–711): keine Personendaten
            'secondary_house_rules' => [
                'purpose' => 'Optionale Regel je Einschulung, welches Sek-Schulhaus für Kinder eines Primarschulhauses vorgeschlagen wird (nur Vorschlag beim Einteilen, #223; Grundlage der Verteilungsprognose, #709) und dafür, welche Schulleitung ein noch nicht eingeteiltes Kind sieht (#439)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Einschulung',
                'proposal' => true,
            ],
            'secondary_classes' => [
                'purpose' => 'Geplante 1.-Sek-Klassen einer Einschulung für die Klasseneinteilung (#31), befristet bis connect Klassen liefert; freiwillig die vorgesehene Klassenlehrperson, um den Wunsch «Bei Lehrperson» zu prüfen (#705), auch im automatischen Vorschlag (#742), und die Klassen zu planen; ihr Name im Brief «Klassenzuteilung» an die Eltern und, falls eingeschaltet, im Elternzugang (#739); Plätze je Klasse und Übersicht der Auslastung (#710)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'mit der Einschulung (Übertrittsdaten); die Klassenlehrperson Stichtag + 30 Tage (registry:loeschfristen), früher mit «Übertrittsdaten löschen» (Auflage 1923); die Schullaufbahn behält eine Abschrift des Klassennamens',
                'proposal' => true,
            ],
            'secondary_class_assignments' => [
                'purpose' => 'Einteilung der eintretenden Kinder in Sek-Schulhaus und Sek-Klasse (#31, Schritt 11) und Mitteilung an ihre Eltern im Brief «Klassenzuteilung» und, falls eingeschaltet, im Elternzugang (#739); bestimmt, welche Schulleitung das Kind sieht (#439)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 537)',
                'retention' => 'mit dem Kind bzw. den Übertrittsdaten der Einschulung (Stichtag + 3 Monate, Auflage 1628); sofort bei «nicht eintretend» (U31, Auflage 535)',
                'proposal' => true,
            ],
            'class_assignment_variants' => [
                'purpose' => 'Varianten der Klasseneinteilung (#757): Entwürfe zum Vergleichen, von Hand oder als automatischer Vorschlag (#742), ohne Wirkung bis zur Übernahme durch eine berechtigte Person; für die ganze Schule oder für ein Schulhaus (#801)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflagen 537, 2066)',
                'retention' => 'mit «Einteilung abschliessen», spätestens Stichtag + 30 Tage (registry:loeschfristen; Vorschlag, Auflage 2056); früher mit «Übertrittsdaten löschen»',
                'proposal' => true,
            ],
            'class_assignment_variant_places' => [
                'purpose' => 'Schulhaus oder Klasse je Kind in einer Variante der Klasseneinteilung (#757)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflagen 537, 2066)',
                'retention' => 'mit der Variante (registry:loeschfristen); mit dem Kind; sofort bei «nicht eintretend», bei Eintritt an eine andere Schule (Auflage 2054) und aus der Variante eines Schulhauses beim Wechsel in ein anderes (Auflage 2469)',
                'proposal' => true,
            ],
            // Dokumentcodes (#199, Z5 aus #189, Auflagen 614–618)
            'document_codes' => [
                'purpose' => 'Zuordnung von Hand unterschriebener Blätter (Formular, Beilage «Fördermassnahmen», ZE1, ZE2) zu Kind und Stand über einen zufälligen Code auf dem Blatt (Papier-Rückfall der Unterschrift), sowie Fassung des Formulars, der Rechtsgrundlagen (#832) und Zeitpunkt der letzten Unterschrift, damit das Dokument in der unterschriebenen Fassung bleibt (#933)',
                'legal_basis' => self::LEGAL_BASIS,
                'retention' => 'Beilage «Fördermassnahmen» am 31.10. des ersten Sek-Jahres (Löschjob registry:loeschfristen (#22, täglich)); übrige mit dem Kind (Einschulung); sofort bei «nicht eintretend» (U31); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            // Fassungen der Übertrittsformulare (#933)
            'form_templates' => [
                'purpose' => 'Eigene und von EduKSX übernommene Übertrittsformulare der Sekundarschule (leeres PDF und Stellen der Felder) zum Ausfüllen je Kind; keine Personendaten vorgesehen',
                'legal_basis' => 'keine Personendaten vorgesehen (Auflage 2331)',
                'retention' => 'die letzten 10 je Formular und jene, mit denen ein Blatt gedruckt ist; Inhalt jederzeit löschbar; ältere, sobald kein Blatt mehr darauf verweist; Entwürfe 90 Tage nach der letzten Änderung (Löschjob registry:loeschfristen); ihre Historie 30 Tage länger',
                'proposal' => true,
            ],
            // Rechtsgrundlagen (#832, U156)
            'legal_bases' => [
                'purpose' => 'Eigene Fassungen der Rechtsgrundlagen auf den Zuteilungsentscheiden (Gesetzestext und Prüfdatum); keine Personendaten vorgesehen, ausser wer die Fassung angelegt und zuletzt geändert hat (Nachvollziehbarkeit)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit, Nachvollziehbarkeit)',
                'retention' => 'bis die Schule die Fassung löscht, ihre Historie 30 Tage länger; die Kennung der Person wird mit ihrem Konto geleert',
                'proposal' => true,
            ],
            'round_legal_bases' => [
                'purpose' => 'Welcher Rechtsstand ab welchem Tag auf den Zuteilungsentscheiden einer Einschulung steht, mit Wortlaut, Prüfdatum und wer ihn freigegeben hat (fachliche Verantwortung)',
                'legal_basis' => '§ 7 IDG (Informationssicherheit, Nachvollziehbarkeit)',
                'retention' => 'Wortlaut, Gültigkeit und Zeitpunkt mit der Einschulung; wer freigegeben hat, wird 30 Tage nach dem Stichtag (Löschjob registry:loeschfristen), mit «Übertrittsdaten löschen» oder mit dem Konto entfernt; Historie zurückgenommener Freigaben 30 Tage',
                'proposal' => true,
            ],
            // Logos der Sekundarschule (#578, #812)
            'school_logos' => [
                'purpose' => 'Logos der Sekundarschule für Briefe, PDF und die Signatur der Mails; keine Personendaten',
                'legal_basis' => 'keine Personendaten',
                'retention' => 'bis zum Ersetzen oder Entfernen unter Administration › Einstellungen',
                'proposal' => true,
            ],
            // Eigene Titelbilder und Wahl je Seite (#932, Auflage 2340)
            'title_images' => [
                'purpose' => 'Eigene Bilder im Kopf der Seiten; auf Seiten der Klassenlehrpersonen und Eltern ohne Anmeldung abrufbar; keine erkennbaren Personen',
                'legal_basis' => 'keine Personendaten, sofern keine Personen erkennbar sind (Auflage 2340)',
                'retention' => 'bis zum Löschen unter Administration › Titelbilder',
                'proposal' => true,
            ],
            // Logos einer Primarschulgemeinde (#812)
            'sending_municipality_logos' => [
                'purpose' => 'Logos einer Primarschulgemeinde für Elternbriefe und die eigene Signatur der Mails; keine Personendaten',
                'legal_basis' => 'keine Personendaten',
                'retention' => 'bis zum Ersetzen oder Entfernen, spätestens mit der Schulgemeinde',
                'proposal' => true,
            ],
            // Bild einer Primarschulgemeinde (#621, Auflage 1660)
            'sending_municipality_images' => [
                'purpose' => 'Bild im Kopf der Seite einer Primarschulgemeinde, nur für Angemeldete mit organizations.write; keine erkennbaren Personen',
                'legal_basis' => 'keine Personendaten, sofern keine Personen erkennbar sind (Auflage 1660)',
                'retention' => 'bis zum Ersetzen oder Entfernen, spätestens mit der Schulgemeinde',
                'proposal' => true,
            ],
            // Bild eines Schulhauses der Sekundarschule (#720, Auflage 2160)
            'secondary_school_house_images' => [
                'purpose' => 'Bild eines Schulhauses in der Standortübersicht, nur für Angemeldete mit class_assignments.write; keine erkennbaren Personen',
                'legal_basis' => 'keine Personendaten, sofern keine Personen erkennbar sind (Auflage 2160)',
                'retention' => 'bis zum Ersetzen oder Entfernen, spätestens mit dem Schulhaus',
                'proposal' => true,
            ],
            // Bestätigungen der Schule und der Schulpflege (#780, Auflage 2179)
            'school_approvals' => [
                'purpose' => 'Nachweis, dass Schule oder Schulpflege eine Funktion oder den Wortlaut eines Briefs bestätigt haben: Funktion, Datum, Geschäftsnummer, dazu das Konto, das den Eintrag erfasst oder zurückgezogen hat; keine Angaben zu Kindern oder Eltern',
                'legal_basis' => 'Nachweis der Rechtmässigkeit der Bearbeitung (IDG)',
                'retention' => 'solange die Installation besteht, auch nach dem Zurückziehen; der Bezug zum Konto entfällt mit dem Konto',
                'proposal' => true,
            ],
            // Eigene Korrespondenzvorlagen (#640) und Fassungen (#642)
            'letter_templates' => [
                'purpose' => 'Eigene Vorlagen der Schule für Briefe einer Einschulung: Bezeichnung, Empfänger und Text mit Platzhaltern; keine Angaben zu Kindern oder Eltern, keine Namen von Personen vorgesehen',
                'legal_basis' => 'keine Personendaten vorgesehen (Auflage 1754)',
                'retention' => 'bis zum Löschen der Vorlage unter Administration › Mail - Kommunikation › Dokumente',
                'proposal' => true,
            ],
            'document_template_versions' => [
                'purpose' => 'Frühere Fassungen der Dokumentvorlagen zum Wiederherstellen: nur Text und Zeitpunkt, ohne Person',
                'legal_basis' => 'keine Personendaten vorgesehen (Auflage 1756)',
                'retention' => 'die letzten 10 je Vorlage, einzeln löschbar; mit der eigenen Vorlage',
                'proposal' => true,
            ],
            // Grundlage der Anpassungen (#960)
            'standard_bases' => [
                'purpose' => 'Standard von EduKSX, auf dem ein angepasster Wert beruht, für den Vergleich mit einem neuen Standard; nie der eigene Text der Schule; bei Übertrittsformularen die Prüfsumme der zuletzt entschiedenen Ausgabe',
                'legal_basis' => 'keine Personendaten (Auflage 2350)',
                'retention' => 'bis zum Zurückstellen auf den Standard; Schreiben nach Auflage 2354 und Übertrittsformulare dauernd',
                'proposal' => true,
            ],
            // Eildatei von EduKSX (#969)
            'standard_packages' => [
                'purpose' => 'Signierter neuer Standard von EduKSX zwischen zwei Updates: Verzeichnis, Fassung, Schlüssel und Signatur; nur die geltende Datei',
                'legal_basis' => 'keine Personendaten (Auflage 2363)',
                'retention' => 'bis zur nächsten Eildatei oder bis ein Update sie ablöst',
                'proposal' => true,
            ],
            'standard_package_items' => [
                'purpose' => 'Einträge der Eildatei: Texte, Werte und leere Formulare von EduKSX',
                'legal_basis' => 'keine Personendaten (Auflage 2363)',
                'retention' => 'mit der Eildatei',
                'proposal' => true,
            ],
            // Scans unterschriebener Blätter (#231, Paket P, Entscheid Markus 11.12.2026, Auflagen 770–779)
            'paper_scans' => [
                'purpose' => 'Scan des von Hand unterschriebenen Blatts (Formular, Beilage «Fördermassnahmen», ZE1, ZE2) als Beleg zu «Papier liegt vor», je Kind und Dokument der letzte Scan (verschlüsselt), und für die Ablage im Schülerdossier (#732; ohne Beilage «Fördermassnahmen»)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 779)',
                'retention' => '3 Monate nach Beginn des Sek-Schuljahrs, Rekurs-Sperre; Beilage «Fördermassnahmen» spätestens 31. Oktober des ersten Sek-Jahres (wie Auflage 154, Löschjob registry:scans-aufraeumen); beim Wiederöffnen Übernahme als ersetzte Fassung (signed_originals, #833), Beilage «Fördermassnahmen» und Scans von vor #833 sofort; sofort bei «nicht eintretend» (U31); Beilage «Fördermassnahmen» zusätzlich Löschjob registry:loeschfristen (#22, täglich); alte Formulare, auf denen die AHV-Nummer stehen kann, beim nächsten täglichen Lauf (#520); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            // Unterschrift vor Ort (#201, Z4 aus #189, Entscheid U44, Auflagen 606–613)
            'onsite_signatures' => [
                'purpose' => 'Einfache elektronische Unterschrift der Erziehungsberechtigten und der Klassenlehrperson im Gespräch, beim ZE2 auch der Schulleitung und der Lehrperson der Sekundarschule (#217) (Bild oder eingetippter Name), nur um sie in das PDF des Dokuments zu setzen, auch im Download je Klasse für das Schülerdossier (#732); Rechtswirkung ZU PRÜFEN (Auflage 610)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflagen 260, 610)',
                'retention' => 'Beilage «Fördermassnahmen» am 31.10. des ersten Sek-Jahres (Löschjob registry:loeschfristen (#22, täglich)); übrige mit dem Kind (Einschulung); sofort beim Wiederöffnen und bei «nicht eintretend» (U31); weitere Angaben ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse (#1081, UT13)',
                'proposal' => true,
            ],
            'career_class_assignments' => [
                'purpose' => 'Schulhaus und Klasse mit Zeitraum in der Schullaufbahn (#31, K8, R6), aus der Klasseneinteilung oder von Hand erfasst (#805); bestimmt, welche Schulleitung die Person sieht (#439)',
                'legal_basis' => self::LEGAL_BASIS.' (ZU PRÜFEN, Auflage 537)',
                'retention' => 'mit der lernenden Person (Löschvorschlag R9, #256; Lösch-Job registry:loeschfristen zählt nur); archiviert in der Schulverwaltungsanwendung, nicht in der Registry (Auflage 977)',
                'proposal' => true,
            ],
        ];
    }
}
