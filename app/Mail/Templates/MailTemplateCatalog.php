<?php

namespace App\Mail\Templates;

use App\Mail\MailGroup;
use App\Transition\Delivery\InvitationText;

/**
 * Katalog der Mail-Vorlagen (#315, Entscheid Markus 14.12.2026: eine Vorlage je Mail, auch Sicherheitsmails bearbeitbar).
 * Jede Mail von Registry hat hier Betreff und Text als Vorgabe; die Administration ändert sie unter
 * Administration › Mail - Kommunikation › Vorlagen (Einstellungen `mail.template.<vorlage>.<fassung>.subject|body`).
 *
 * Platzhalter in geschweiften Klammern ersetzt Registry beim Versand. Pflicht-Platzhalter (Links, Codes, Signatur)
 * setzt Registry immer ein; fehlen sie im Text, folgen sie am Schluss. Bedingte Teile früherer Texte (z. B. «Der Termin
 * hat sich geändert») sind Textbausteine wie {hinweis_aenderung}, die Registry füllt oder leer lässt.
 *
 * Signatur (Entscheid Markus 14.12.2026): `secondary` = Signatur der Schulverwaltung Sek, `municipality` = Signatur der
 * Schulverwaltung Primar der Schulgemeinde der Mail (leer bzw. ohne Gemeinde = Signatur der Sek).
 *
 * Vorgaben entsprechen den bisherigen Texten (resources/views/mail, bis #315), mit {signatur} statt Schulname am Schluss.
 */
final class MailTemplateCatalog
{
    public const STANDARD = 'standard';

    /** Elternzugang ohne Brief (#745): Betreff und Text nennen weder Kind noch Zweck */
    public const WITHOUT_LETTER = 'ohne_brief';

    /** Platzhalter, die jede Vorlage kennt. */
    public const COMMON = ['schule', 'kontakt', 'kontaktstelle', 'strasse', 'plz_ort', 'adresse', 'telefon', 'email_schule', 'signatur'];

    /**
     * Beschreibung und Beispielwert je Platzhalter (Beispiele erfunden, nie echte Personendaten).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PLACEHOLDERS = [
        'schule' => ['Name der Sekundarschule (Einstellungen)', 'Sekundarschule Musterhausen'],
        'kontakt' => ['Kontaktstelle der Sekundarschule (Einstellungen)', 'schulverwaltung@sek-musterhausen.example, 044 000 00 00'],
        'kontaktstelle' => ['Kontaktstelle der Sekundarschule (Einstellungen)', 'Schulverwaltung'],
        'strasse' => ['Strasse der Sekundarschule (Einstellungen)', 'Musterweg 1'],
        'plz_ort' => ['PLZ und Ort der Sekundarschule (Einstellungen)', '8888 Musterhausen'],
        'adresse' => ['Strasse, PLZ und Ort der Sekundarschule (Einstellungen)', 'Musterweg 1, 8888 Musterhausen'],
        'telefon' => ['Telefon der Sekundarschule (Einstellungen)', '044 000 00 00'],
        'email_schule' => ['E-Mail der Sekundarschule (Einstellungen)', 'schulverwaltung@sek-musterhausen.example'],
        'signatur' => ['Signatur (Sek bzw. Schulverwaltung Primar der Schulgemeinde)', "Schulverwaltung\nSekundarschule Musterhausen\nMusterweg 1, 8888 Musterhausen"],
        'name' => ['Name der Person', 'Petra Muster'],
        'gemeinde' => ['Primarschulgemeinde', 'Primarschule Musterdorf'],
        'einschulung' => ['Bezeichnung der Einschulung', 'Einschulung 2027/28'],
        'frist' => ['Frist', '31.03.2027'],
        'anzahl' => ['Anzahl offene Überprüfungen bzw. endende Zugänge', '4'],
        'neu_gesperrt' => ['Anzahl in den letzten 7 Tagen gesperrte Konten', '2'],
        'zu_pruefen' => ['Anzahl gesperrte Konten, deren Löschung zu prüfen ist', '3'],
        'ueberfaellig' => ['Anzahl Konten aus EduKSX-Ident, deren Prüffrist von 90 Tagen abgelaufen ist', '1'],
        'zugang' => ['Persönlicher Link mit Gültigkeit und Hinweis «nicht weiterleiten»', "https://registry.example/zugang/AbC123\n\nDer Link gilt bis 15.06.2027 und nur einmal. Bitte leiten Sie diese E-Mail nicht weiter."],
        'link' => ['Link zur Seite in Registry', 'https://registry.example/seite'],
        'gueltig_bis' => ['Link gültig bis', '15.06.2027, 18:00 Uhr'],
        'code' => ['Einmalcode', '482913'],
        'minuten' => ['Gültigkeit des Codes in Minuten', '10'],
        'stunden' => ['Gültigkeit in Stunden', '48'],
        'rolle' => ['Rolle', 'Schulleitung'],
        'nummer' => ['Nummer des Notfallkontos', '1'],
        'zeitpunkt' => ['Zeitpunkt des Ereignisses', '15.06.2027, 18:00 Uhr'],
        'instanz' => ['Name der Installation', 'registry.example'],
        'auftrag' => ['Auftragsnummer', 'A-2027-014'],
        'funktion' => ['Funktion im Rollenmodell', 'Fachbereich Lernende'],
        'wirkung' => ['Ab wann die Funktion gilt (nur bei einer Zuweisung)', 'Sie gilt ab sofort.'],
        'auftrag_hinweis' => ['Auftragsnummer in Klammern (leer, wenn keine)', ' (Auftrag A-2027-014)'],
        'tage' => ['Frist zum Bestätigen in Tagen', '7'],
        'geaendert_von' => ['Wer die Adresse geändert hat', 'Schulverwaltung'],
        'klassen_hinweis' => ['Klassen in Klammern (leer, wenn keine)', ' (Klasse 6a)'],
        'hinweis_neuer_link' => ['Satz «Ein neuer Link ging an die neue Adresse.» (leer, wenn keiner)', ' Ein neuer Link ging an die neue Adresse.'],
        'klasse' => ['Klasse', '6a'],
        'schulhaus' => ['Schulhaus der Primarschule', 'Schulhaus Lindenhof'],
        'eingeladen_am' => ['Datum der ersten Mail', '01.03.2027'],
        'papierhinweis' => ['Ob zusätzlich der Papierausdruck nötig ist (aus der Einstellung «Digitale Unterschrift»)', 'Lassen Sie bitte in jedem Fall zusätzlich den Papierausdruck unterschreiben.'],
        'fristen' => ['Nahe Fristen, je Zeile Datum und Bezeichnung', "- 27.01.2027: Datenlieferung der Primarschulen\n- 12.02.2027: Gespräch voraussichtliche Zuteilung"],
        'geliefert_am' => ['Lieferdatum', '12.02.2027'],
        'klassen' => ['Anzahl Klassen', '3'],
        'kinder' => ['Anzahl Kinder', '58'],
        'kind' => ['Kind als «Vorname N.»', 'Lea M.'],
        'termin' => ['Termin', 'Dienstag, 16.03.2027, 14:00 Uhr'],
        'datum' => ['Datum ohne Zeit', 'Dienstag, 16.03.2027'],
        'klassenlehrperson' => ['Klassenlehrperson der Primarschule', 'Petra Muster'],
        'ort' => ['Ort', 'Schulhaus Lindenhof, Zimmer 12'],
        'teilnehmende' => ['Teilnehmende der Schulen', 'Schulleitung, Lehrperson Sek'],
        'lehrperson_sek' => ['Lehrperson der Sekundarschule', 'Marc Muster'],
        'einleitung' => ['Einleitender Satz (Textbaustein)', 'Für das zweite Übertrittsgespräch ist folgender Termin geplant:'],
        'termin_zeilen' => ['Termin und Ort bzw. «wird festgelegt» (Textbaustein)', "Termin: Dienstag, 16.03.2027, 14:00 Uhr\nOrt: Schulhaus Lindenhof, Zimmer 12"],
        'kontakte_vorgespraech' => ['Kontakte für das Vorgespräch (Textbaustein, leer, wenn keine)', "Kontakt für das Vorgespräch:\n- Marc Muster, marc.muster@sek-musterhausen.example\n"],
        'naechster_schritt' => ['Nächster Schritt (Textbaustein)', 'Die Klassenlehrperson lädt die Eltern ein.'],
        'hinweis_aenderung' => ['Satz «Der Termin hat sich geändert.» (leer, wenn unverändert)', "Der Termin hat sich geändert.\n\n"],
        'einladungstext' => ['Einleitung der Klassenlehrperson oder Vorgabe', 'Wir laden Sie zum Gespräch über den Übertritt in die Sekundarstufe ein.'],
        'termin_hinweis' => ['Termin bzw. Hinweis zur Terminwahl (Textbaustein)', 'Termin: Dienstag, 16.03.2027, 14:00 Uhr'],
        'hinweis_provisorisch' => ['Hinweis auf die provisorische Zuteilung (leer ohne Freigabe)', "\n\nIm Elternzugang sehen Sie zudem die provisorische Zuteilung der Klassenlehrperson. Massgebend ist der Zuteilungsentscheid nach dem Gespräch."],
        'anrede' => ['Anrede «Guten Tag» mit Vorname (nie Nachname, nie das Kind)', 'Guten Tag Erika'],
        'aenderbar_stunden' => ['Bis wie viele Stunden vorher änderbar', '24'],
        'schutzhinweis' => ['Fester Hinweis zu Gültigkeit, Code und «nicht weiterleiten» (Registry setzt ihn immer ein)', 'Der Link gilt bis 15.06.2027, 18:00 Uhr. Er gilt nur für Sie. Bitte leiten Sie diese E-Mail nicht weiter.'],
        'kontakt_sek' => ['Kontakt der Sekundarschule (Textbaustein, leer, wenn keiner)', "\n\nKontakt der Sekundarschule: Schulverwaltung, 044 000 00 00"],
    ];

    /** Pflicht-Platzhalter: werden immer eingesetzt, fehlen sie, folgen sie am Schluss; nie im Betreff. */
    public const REQUIRED = ['zugang', 'link', 'code', 'schutzhinweis', 'signatur'];

    /**
     * Nie im Betreff (Auflagen 263, 638, 1200 «Betreff ohne Namen»): Pflichtteile und Platzhalter mit Namen von Personen
     * oder Angaben zum Kind. Geprüft beim Speichern, beim Versand geleert.
     */
    public const NOT_IN_SUBJECT = [
        'zugang', 'link', 'code', 'schutzhinweis', 'signatur',
        'kind', 'name', 'anrede', 'lehrperson_sek', 'klassenlehrperson', 'teilnehmende', 'kontakte_vorgespraech', 'kontakt_sek', 'einladungstext',
        'einleitung', 'termin_zeilen', 'naechster_schritt',
    ];

    /**
     * Vorlagen nach Mailart.
     *
     * @return array<string, array{group: MailGroup, label: string, recipients: string, trigger: string, signature: 'secondary'|'municipality', placeholders: list<string>, required: list<string>, variants: array<string, array{label: string, subject: string, body: string}>}>
     */
    public static function all(): array
    {
        static $all = null;

        return $all ??= self::build();
    }

    /** @return array{group: MailGroup, label: string, recipients: string, trigger: string, signature: 'secondary'|'municipality', placeholders: list<string>, required: list<string>, variants: array<string, array{label: string, subject: string, body: string}>}|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Alle Platzhalter einer Vorlage (eigene und allgemeine).
     *
     * @return list<string>
     */
    public static function placeholders(string $key): array
    {
        $template = self::get($key);

        if ($template === null) {
            return [];
        }

        return array_values(array_unique([...$template['placeholders'], ...self::COMMON]));
    }

    /** @return array<string, array{group: MailGroup, label: string, recipients: string, trigger: string, signature: 'secondary'|'municipality', placeholders: list<string>, required: list<string>, variants: array<string, array{label: string, subject: string, body: string}>}> */
    private static function build(): array
    {
        /** @return array<string, array{label: string, subject: string, body: string}> */
        $one = fn (string $subject, string $body): array => [self::STANDARD => ['label' => 'Standard', 'subject' => $subject, 'body' => $body]];
        $withoutLetter = fn (string $subject, string $body): array => [self::WITHOUT_LETTER => ['label' => 'Ohne Brief', 'subject' => $subject, 'body' => $body]];

        $accountClosing = "Haben Sie kein Konto erwartet? Dann ignorieren Sie diese E-Mail und melden Sie sich bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}";
        $noticeClosing = "War Ihnen diese Änderung nicht bekannt? Bitte melden Sie sich sofort bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}";
        $reviewClosing = "Freundliche Grüsse\n{signatur}";
        $deletionClosing = "War das nicht vorgesehen, klären Sie es bitte sofort mit der Administration.\n\nFreundliche Grüsse\n{signatur}";
        $roleClosing = "Diese Mitteilung geht an die Person und an die Schulleitung der Sekundarschule. War die Änderung nicht vereinbart, melden Sie sich bitte sofort bei der Schulleitung.\n\nFreundliche Grüsse\n{signatur}";
        $parentAsk = 'Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.';

        return [
            // Anmeldung und Konto
            'anmeldecode' => self::entry(MailGroup::Account, 'Anmeldecode', 'Klassenlehrperson', 'Wenn eine Klassenlehrperson beim Öffnen ihres Links einen Code anfordert.', 'municipality', ['code', 'minuten'], $one(
                'Ihr Anmeldecode für die Übertrittsformulare',
                "Ihr Code für die Übertrittsformulare lautet: {code}\n\nEr gilt {minuten} Minuten. Haben Sie keinen Code angefordert, können Sie diese E-Mail löschen.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'konto-einladung' => self::entry(MailGroup::Account, 'Einladung zum Konto', 'Person mit neuem Konto der Sekundarschule', 'Wenn die Administration ein Konto anlegt oder die Einladung erneut sendet.', 'secondary', ['name', 'zugang', 'gueltig_bis'], $one(
                'Ihr Konto für die Verwaltung Übertritt der Sekundarschule',
                "Guten Tag {name}\n\nFür Sie wurde ein Konto für die Verwaltung Übertritt der {schule} eingerichtet. Bitte setzen Sie über diesen Link Ihr Passwort:\n\n{zugang}\n\n".$accountClosing,
            )),
            'konto-bestaetigung' => self::entry(MailGroup::Account, 'E-Mail-Adresse bestätigen', 'Kontoinhaber:in', 'Wenn ein Konto direkt mit Startpasswort angelegt, die Adresse eines Kontos geändert oder die Bestätigung erneut gesendet wird.', 'secondary', ['name', 'zugang', 'gueltig_bis'], [
                ...$one(
                    'Bitte bestätigen Sie Ihre E-Mail-Adresse',
                    "Guten Tag {name}\n\nFür Sie wurde ein Konto für die Verwaltung Übertritt der {schule} angelegt. Es wird erst aktiv, wenn Sie Ihre E-Mail-Adresse bestätigen und ein eigenes Passwort setzen:\n\n{zugang}\n\n".$accountClosing,
                ),
                'changed' => ['label' => 'Adresse geändert', 'subject' => 'Bitte bestätigen Sie Ihre neue E-Mail-Adresse', 'body' => "Guten Tag {name}\n\nDie E-Mail-Adresse Ihres Kontos für die Verwaltung Übertritt der {schule} wurde auf diese Adresse geändert. Bitte bestätigen Sie sie und setzen Sie ein neues Passwort; bis dahin ist die Anmeldung nicht möglich:\n\n{zugang}\n\n".$noticeClosing],
            ]),
            'einladung-primar' => self::entry(MailGroup::Account, 'Einladung Schulverwaltung Primar', 'Schulverwaltung Primar', 'Vorschlag im Dialog «Einladen» (Liste der 6. Klassen); vor dem Versand änderbar.', 'secondary', ['name', 'gemeinde', 'einschulung', 'frist', 'zugang'], $one(InvitationText::DEFAULT_SUBJECT, InvitationText::DEFAULT_TEXT)),
            'konto-primar' => self::entry(MailGroup::Account, 'Konto Schulverwaltung Primar', 'Schulverwaltung Primar', 'Wenn eine Person der Schulverwaltung Primar ein Konto erhält, ohne Lieferauftrag (z. B. erfasst von der eigenen Schulgemeinde).', 'secondary', ['name', 'gemeinde', 'zugang', 'gueltig_bis'], $one(
                'Einladung: Liste der 6. Klassen für die Sekundarschule',
                "Guten Tag {name}\n\nFür Sie wurde ein persönliches Konto eingerichtet, mit dem Sie für die Primarschulgemeinde {gemeinde} die Listen der 6. Klassen an die {schule} liefern. Bitte setzen Sie über diesen Link Ihr Passwort:\n\n{zugang}\n\n".$accountClosing,
            )),
            'passwort-primar' => self::entry(MailGroup::Account, 'Passwort zurückgesetzt', 'Schulverwaltung Primar', 'Wenn die Schulverwaltung einer Schulgemeinde das Passwort einer Person zurücksetzt.', 'municipality', ['name', 'gemeinde', 'zugang', 'gueltig_bis'], $one(
                'Ihr Passwort wurde zurückgesetzt',
                "Guten Tag {name}\n\nIhr Passwort für die Lieferung der Listen der Primarschulgemeinde {gemeinde} wurde zurückgesetzt durch die Schulverwaltung Ihrer Schulgemeinde. Bitte setzen Sie über diesen Link ein neues Passwort:\n\n{zugang}\n\nHaben Sie das nicht erwartet? Bitte melden Sie sich bei der Schulverwaltung Ihrer Schulgemeinde oder bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'primar-wartet' => self::entry(MailGroup::Account, 'Neue Person wartet auf Bestätigung', 'Schulverwaltung Sek', 'Wenn die Schulverwaltung einer Schulgemeinde eine neue Person erfasst.', 'secondary', ['gemeinde', 'link'], $one(
                'Neue Person wartet auf Bestätigung ({gemeinde})',
                "Guten Tag\n\nDie Schulverwaltung der Primarschulgemeinde {gemeinde} hat eine neue Person erfasst. Das Konto bleibt gesperrt, bis Sie es bestätigen. Unbestätigte Konten werden nach 30 Tagen gelöscht.\n\nBitte prüfen und bestätigen oder ablehnen: {link}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'konto-mitteilung' => self::entry(MailGroup::Account, 'Änderung am Konto', 'Kontoinhaber:in', 'Wenn die Administration Adresse, Rolle oder Sperre eines Kontos ändert, bei einer Sperre aus EduKSX-Ident und wenn eine Verknüpfung mit EduKSX-Ident entsteht oder gelöst wird.', 'secondary', ['name', 'rolle', 'frist'], [
                'email_changed' => ['label' => 'Adresse geändert', 'subject' => 'Die E-Mail-Adresse Ihres Kontos wurde geändert', 'body' => "Guten Tag {name}\n\nDie E-Mail-Adresse Ihres Kontos für die Verwaltung Übertritt wurde durch die Administration geändert. Diese Mitteilung geht an Ihre bisherige Adresse. Alle Ihre Sitzungen wurden beendet.\n\n".$noticeClosing],
                'role_changed' => ['label' => 'Rolle geändert', 'subject' => 'Die Rolle Ihres Kontos wurde geändert', 'body' => "Guten Tag {name}\n\nDie Rolle Ihres Kontos wurde durch die Administration geändert. Neue Rolle: {rolle}.\n\n".$noticeClosing],
                'disabled' => ['label' => 'Gesperrt', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto wurde durch die Administration gesperrt. Alle Ihre Sitzungen wurden beendet.\n\n".$noticeClosing],
                'enabled' => ['label' => 'Entsperrt', 'subject' => 'Ihr Konto wurde entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto wurde durch die Administration entsperrt. Sie können sich wieder anmelden.\n\n".$noticeClosing],
                'ident_linked' => ['label' => 'Mit EduKSX-Ident verknüpft', 'subject' => 'Ihr Konto wurde mit EduKSX-Ident verknüpft', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde mit EduKSX-Ident verknüpft. Sie können sich ab jetzt auch dort anmelden; der Code aus der Authenticator-App bleibt nötig.\n\n".$noticeClosing],
                'ident_unlinked' => ['label' => 'Verknüpfung mit EduKSX-Ident gelöst', 'subject' => 'Die Verknüpfung mit EduKSX-Ident wurde gelöst', 'body' => "Guten Tag {name}\n\nDie Verknüpfung Ihres Kontos für die Verwaltung Übertritt mit EduKSX-Ident wurde gelöst. Sie melden sich mit E-Mail und Passwort an.\n\n".$noticeClosing],
                'ident_unlinked_by_admin' => ['label' => 'Verknüpfung mit EduKSX-Ident durch die Verwaltung gelöst', 'subject' => 'Die Verknüpfung mit EduKSX-Ident wurde gelöst', 'body' => "Guten Tag {name}\n\nDie Verknüpfung Ihres Kontos für die Verwaltung Übertritt mit EduKSX-Ident wurde durch die Administration oder wegen einer Änderung an Ihrem Konto gelöst. Sie melden sich mit E-Mail und Passwort an. Neu verknüpfen können Sie erst, wenn die Administration es freigibt.\n\n".$noticeClosing],
                'ident_released' => ['label' => 'Neue Verknüpfung mit EduKSX-Ident freigegeben', 'subject' => 'Sie können Ihr Konto neu mit EduKSX-Ident verknüpfen', 'body' => "Guten Tag {name}\n\nDie Administration hat für Ihr Konto für die Verwaltung Übertritt eine neue Verknüpfung mit EduKSX-Ident freigegeben. Die Freigabe gilt 7 Tage und für eine Verknüpfung. Wählen Sie auf der Anmeldeseite «Mit EduKSX-Ident anmelden» und bestätigen Sie Ihr Konto mit Passwort und Code.\n\n".$noticeClosing],
                'ident_new_account' => ['label' => 'Neues Konto freigegeben, das bisherige endet', 'subject' => 'Sie erhalten ein neues Konto', 'body' => "Guten Tag {name}\n\nDie Administration hat für Sie ein neues Konto für die Verwaltung Übertritt freigegeben. Melden Sie sich innert 7 Tagen mit EduKSX-Ident an; dann entsteht es. Ihr bisheriges Konto wird dabei gesperrt, und die Schule prüft, ob sie es löscht. Rechte gehen nicht über.\n\n".$noticeClosing],
                'ident_corrected' => ['label' => 'Falsche Verknüpfung berichtigt', 'subject' => 'Die Verknüpfung mit EduKSX-Ident wurde berichtigt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt war mit einer Anmeldung bei EduKSX-Ident verknüpft, die nicht dazugehört. Die Administration hat das berichtigt. Ihr Konto bleibt bestehen; Sie melden sich mit E-Mail und Passwort an. Mit Ihrer eigenen Anmeldung bei EduKSX-Ident verknüpfen können Sie es, sobald die Administration es freigibt.\n\n".$noticeClosing],
                'ident_target' => ['label' => 'Verknüpfung mit diesem Konto möglich', 'subject' => 'Sie können Ihr Konto mit EduKSX-Ident verknüpfen', 'body' => "Guten Tag {name}\n\nDie Administration hat Ihr Konto für die Verwaltung Übertritt für die Verknüpfung mit EduKSX-Ident freigegeben. Die Freigabe gilt höchstens 7 Tage. Wählen Sie auf der Anmeldeseite «Mit EduKSX-Ident anmelden» und bestätigen Sie dieses Konto mit Passwort und Code. Ohne Ihre Bestätigung wird nichts verknüpft.\n\n".$noticeClosing],
                'ident_disabled' => ['label' => 'Gesperrt durch EduKSX-Ident', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde gesperrt, weil Ihr Konto bei EduKSX-Ident gesperrt oder gelöscht wurde. Alle Ihre Sitzungen wurden beendet.\n\n".$noticeClosing],
                'unused_disabled' => ['label' => 'Gesperrt, weil ungenutzt', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde gesperrt, weil es seit mindestens 12 Monaten nicht benutzt wurde und hier keine wirksame Funktion hat. Nach frühestens 30 Tagen kann die Schule es löschen.\n\nBrauchen Sie das Konto noch? Bitte melden Sie sich bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_unused_disabled' => ['label' => 'Gesperrt, weil ungenutzt (Konto aus EduKSX-Ident)', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde gesperrt, weil Sie sich seit mindestens 12 Monaten nicht angemeldet haben. Haben Sie noch eine Funktion der Schulverwaltung in der Registry, melden Sie sich mit EduKSX-Ident an; das Konto öffnet sich dabei wieder. Brauchen Sie es nur für den Halt im Sicherheitsprotokoll, wenden Sie sich an die unten genannte Stelle. Sonst prüft die Schule innert 90 Tagen, ob sie es löscht.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_role_ended' => ['label' => 'Gesperrt, weil die Funktion in EduKSX-Ident wegfiel', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde gesperrt, weil Sie in EduKSX-Ident keine Funktion für die Registry mehr haben. Alle Ihre Sitzungen wurden beendet. Die Schule prüft innert 90 Tagen, ob sie das Konto löscht. Solange diese Prüfung offen ist, fragt die Registry regelmässig bei EduKSX-Ident nach, ob Sie wieder eine Funktion haben. Ist das so, öffnet sich das Konto wieder, spätestens mit Ihrer nächsten Anmeldung, und Sie erhalten eine Mitteilung.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_enabled' => ['label' => 'Entsperrt durch Anmeldung über EduKSX-Ident', 'subject' => 'Ihr Konto wurde entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt ist wieder offen, weil Sie sich mit EduKSX-Ident und einer gültigen Funktion angemeldet haben.\n\n".$noticeClosing],
                'ident_role_returned' => ['label' => 'Entsperrt, weil EduKSX-Ident die Funktion wieder nennt', 'subject' => 'Ihr Konto wurde entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt ist wieder offen, weil Sie in EduKSX-Ident wieder zur Registry zugelassen sind. Die Prüfung, ob die Schule es löscht, ist damit beendet. Melden Sie sich bis {frist} mit EduKSX-Ident an. Nur eine Anmeldung mit einer Funktion der Schulverwaltung in der Registry beendet diese Frist; sonst wird das Konto danach wieder gesperrt. Liegt Ihre letzte Anmeldung lange zurück, kann die Sperre früher kommen: Nach 12 Monaten ohne Anmeldung sperrt die Registry jedes Konto.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_not_returned' => ['label' => 'Gesperrt, weil die Anmeldung nach dem Öffnen ausblieb', 'subject' => 'Ihr Konto wurde gesperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde gesperrt, weil Sie sich nach dem Wiederöffnen nicht rechtzeitig mit EduKSX-Ident und einer Funktion der Schulverwaltung in der Registry angemeldet haben. Haben Sie eine solche Funktion, melden Sie sich mit EduKSX-Ident an; das Konto öffnet sich dabei wieder. Geht das nicht, weil es nicht mehr mit EduKSX-Ident verknüpft ist, wenden Sie sich an die Schule. Sonst prüft sie innert 90 Tagen ab dem Beginn der Sperre, ob sie das Konto löscht. Die fehlende Anmeldung allein ist kein Grund dafür.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_reopened' => ['label' => 'Entsperrt durch die Administration, Anmeldung mit EduKSX-Ident nötig', 'subject' => 'Ihr Konto wurde entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde durch die Administration entsperrt. Melden Sie sich bis {frist} mit EduKSX-Ident an. Nur eine Anmeldung mit einer Funktion der Schulverwaltung in der Registry beendet diese Frist; sonst wird das Konto danach wieder gesperrt. Liegt Ihre letzte Anmeldung lange zurück, kann die Sperre früher kommen: Nach 12 Monaten ohne Anmeldung sperrt die Registry jedes Konto.\n\n".$noticeClosing],
                'ident_reopened_last' => ['label' => 'Ein letztes Mal entsperrt nach langer Nichtbenutzung, Anmeldung mit EduKSX-Ident nötig', 'subject' => 'Ihr Konto wurde ein letztes Mal entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde durch die Administration entsperrt, obwohl Sie sich lange nicht angemeldet haben. Melden Sie sich bis {frist} mit EduKSX-Ident an. Nur eine Anmeldung mit einer Funktion der Schulverwaltung in der Registry beendet diese Frist. Sonst wird das Konto danach wieder gesperrt, und die Administration kann es nicht mehr öffnen, ausser einmal nach einer Prüfung durch zwei Personen, wenn Ihr Konto nicht mit EduKSX-Ident verknüpft war oder die Schule es danach gesperrt hatte. Die Schule prüft dann innert 90 Tagen, ob sie es löscht; die fehlende Anmeldung allein ist kein Grund dafür. Bis dahin öffnet es nur noch Ihre Anmeldung mit EduKSX-Ident und einer solchen Funktion.\n\nIst Ihr Konto nicht mehr mit EduKSX-Ident verknüpft, verknüpfen Sie es bitte vor dem {frist} neu. Danach geht das nur noch nach einer solchen Prüfung. Geht es nicht, melden Sie sich vor diesem Datum bei der unten genannten Stelle.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_reopened_reviewed' => ['label' => 'Nach Prüfung zu zweit entsperrt, Anmeldung mit EduKSX-Ident nötig', 'subject' => 'Ihr Konto wurde ein letztes Mal entsperrt', 'body' => "Guten Tag {name}\n\nIhr Konto für die Verwaltung Übertritt wurde nach einer Prüfung durch zwei Personen der Administration entsperrt, weil Sie sich nicht anmelden konnten. Melden Sie sich bis {frist} mit EduKSX-Ident an. Nur eine Anmeldung mit einer Funktion der Schulverwaltung in der Registry beendet diese Frist. Sonst wird das Konto danach wieder gesperrt, und die Administration kann es nicht mehr öffnen. Die Schule prüft dann innert 90 Tagen, ob sie es löscht; die fehlende Anmeldung allein ist kein Grund dafür.\n\nIst Ihr Konto nicht mit EduKSX-Ident verknüpft, verknüpfen Sie es bitte vor dem {frist}. Geht es nicht, melden Sie sich vor diesem Datum bei der unten genannten Stelle.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_login_extended' => ['label' => 'Frist zur Anmeldung verlängert nach einem Ausfall', 'subject' => 'Sie haben mehr Zeit für die Anmeldung', 'body' => "Guten Tag {name}\n\nDie Anmeldung mit EduKSX-Ident war vorübergehend nicht möglich. Die Frist für Ihre Anmeldung bei der Verwaltung Übertritt ist darum verlängert: Melden Sie sich bis {frist} mit EduKSX-Ident und einer Funktion der Schulverwaltung an. Sonst wird Ihr Konto danach wieder gesperrt. Nach 12 Monaten ohne Anmeldung kann das früher geschehen, ausser es war das letzte Öffnen von Hand.\n\nFragen, Auskunft, Berichtigung und Löschung: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'ident_created' => ['label' => 'Angelegt bei der ersten Anmeldung über EduKSX-Ident', 'subject' => 'Für Sie wurde ein Konto angelegt', 'body' => "Guten Tag {name}\n\nBei Ihrer Anmeldung über EduKSX-Ident wurde für Sie ein Konto für die Verwaltung Übertritt der {schule} angelegt. Gespeichert sind Ihr Name und diese E-Mail-Adresse. Sie melden sich immer über EduKSX-Ident an; ein eigenes Passwort gibt es nicht.\n\n".$noticeClosing],
                'primary_access_deletion' => ['label' => 'Persönliches Konto der Primarschule wird nach dem Übertritt gelöscht', 'subject' => 'Ihr Konto für den Übertritt wird am {frist} gelöscht', 'body' => "Guten Tag {name}\n\nDer Zugang zur Registry der {schule} gilt nur für einen Übertritt. Ihr persönliches Konto wird am {frist} gelöscht; bis dahin können Sie sich noch anmelden. Sie müssen nichts tun.\n\nFür den nächsten Übertritt lädt die Sekundarschule Ihre Schulgemeinde neu ein.\n\nFragen? Bitte melden Sie sich bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'primary_replaced' => ['label' => 'Konto der Primarschule durch einen Zugang über EduKSX-Ident ersetzt', 'subject' => 'Ihr Konto wurde durch ein neues ersetzt', 'body' => "Guten Tag {name}\n\nDie {schule} hat Ihren Zugang über EduKSX-Ident bestätigt und dabei dieses Konto als Ihr bisheriges genannt. Es ist darum gesperrt und wird am {frist} gelöscht. Melden Sie sich künftig mit EduKSX-Ident an.\n\nHaben Sie keinen neuen Zugang erhalten, stimmt etwas nicht. Bitte melden Sie sich in diesem Fall vor dem {frist} bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'primary_access_pause' => ['label' => 'Zugang der Schulgemeinde wird nach dem Übertritt ausgesetzt', 'subject' => 'Der Zugang Ihrer Schulgemeinde wird am {frist} ausgesetzt', 'body' => "Guten Tag\n\nDer Zugang zur Registry der {schule} gilt nur für einen Übertritt. Der Zugang Ihrer Schulgemeinde wird am {frist} ausgesetzt; bis dahin können Sie sich noch anmelden. Passwort, zweiter Faktor und die Angaben zur Person werden dann gelöscht. Sie müssen nichts tun.\n\nFür den nächsten Übertritt lädt die Sekundarschule Ihre Schulgemeinde neu ein; dabei entsteht ein neues Konto. Der bisherige Zugang wird dann gelöscht, ohne Einladung nach 12 Monaten.\n\nFragen? Bitte melden Sie sich bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
            ]),
            'rollenantrag' => self::entry(MailGroup::Account, 'Rollenantrag', 'Person und Schulleitung', 'Bei Anträgen auf eine Rolle oder Zusatzrolle, Bestätigung, Ablehnung und Entzug.', 'secondary', ['name', 'rolle', 'auftrag', 'auftrag_hinweis', 'tage'], [
                'requested' => ['label' => 'Rolle beantragt', 'subject' => 'Rolle beantragt: {rolle}', 'body' => "Guten Tag\n\nFür das Konto {name} wurde die Rolle «{rolle}» beantragt (Auftrag {auftrag}). Eine zweite berechtigte Person muss den Antrag innert {tage} Tagen bestätigen.\n\n".$roleClosing],
                'requested_additional' => ['label' => 'Zusatzrolle beantragt', 'subject' => 'Zusatzrolle beantragt: {rolle}', 'body' => "Guten Tag\n\nFür das Konto {name} wurde die Zusatzrolle «{rolle}» beantragt (Auftrag {auftrag}). Die Hauptrolle bleibt. Eine zweite berechtigte Person muss den Antrag innert {tage} Tagen bestätigen.\n\n".$roleClosing],
                'approved' => ['label' => 'Rolle bestätigt', 'subject' => 'Rolle bestätigt: {rolle}', 'body' => "Guten Tag\n\nFür das Konto {name} wurde die Rolle «{rolle}» bestätigt (Auftrag {auftrag}). Die Rolle gilt ab sofort.\n\n".$roleClosing],
                'granted' => ['label' => 'Zusatzrolle zugewiesen', 'subject' => 'Zusatzrolle zugewiesen: {rolle}', 'body' => "Guten Tag\n\nDem Konto {name} wurde die Zusatzrolle «{rolle}» zugewiesen (Auftrag {auftrag}). Sie gilt ab sofort.\n\n".$roleClosing],
                'rejected' => ['label' => 'Antrag abgelehnt', 'subject' => 'Antrag auf Rolle abgelehnt: {rolle}', 'body' => "Guten Tag\n\nDer Antrag auf die Rolle «{rolle}» für das Konto {name} wurde abgelehnt bzw. zurückgezogen (Auftrag {auftrag}).\n\n".$roleClosing],
                'rejected_additional' => ['label' => 'Antrag Zusatzrolle abgelehnt', 'subject' => 'Antrag auf Zusatzrolle abgelehnt: {rolle}', 'body' => "Guten Tag\n\nDer Antrag auf die Zusatzrolle «{rolle}» für das Konto {name} wurde abgelehnt bzw. zurückgezogen (Auftrag {auftrag}).\n\n".$roleClosing],
                'withdrawn' => ['label' => 'Zusatzrolle entzogen', 'subject' => 'Zusatzrolle entzogen: {rolle}', 'body' => "Guten Tag\n\nDem Konto {name} wurde die Zusatzrolle «{rolle}» entzogen{auftrag_hinweis}.\n\n".$roleClosing],
                'revoked' => ['label' => 'Rolle entzogen (an Schulleitung)', 'subject' => 'Rolle entzogen: {rolle}', 'body' => "Guten Tag\n\nDem Konto {name} wurde die Rolle «{rolle}» durch die Administration entzogen.\n\nDiese Mitteilung geht an die Schulleitung der Sekundarschule; die Person erhält eine eigene Mitteilung.\n\nFreundliche Grüsse\n{signatur}"],
            ]),
            // Funktion mit erweiterten Rechten im neuen Rollenmodell (#322 M19)
            'funktion-zuweisung' => self::entry(MailGroup::Account, 'Funktion zugewiesen oder entzogen', 'Person und Schulleitung', 'Wenn im neuen Rollenmodell eine Funktion mit erweiterten Rechten beantragt, zugewiesen, abgelehnt oder entzogen wird.', 'secondary', ['name', 'funktion', 'auftrag_hinweis', 'wirkung'], [
                'requested' => ['label' => 'Funktion beantragt', 'subject' => 'Funktion beantragt: {funktion}', 'body' => "Guten Tag\n\nFür das Konto {name} wurde die Funktion «{funktion}» beantragt{auftrag_hinweis}. Eine zweite berechtigte Person muss den Antrag genehmigen.\n\n".$roleClosing],
                'granted' => ['label' => 'Funktion zugewiesen', 'subject' => 'Funktion zugewiesen: {funktion}', 'body' => "Guten Tag\n\nDem Konto {name} wurde die Funktion «{funktion}» zugewiesen{auftrag_hinweis}. {wirkung}\n\n".$roleClosing],
                'rejected' => ['label' => 'Antrag abgelehnt', 'subject' => 'Antrag auf Funktion abgelehnt: {funktion}', 'body' => "Guten Tag\n\nDer Antrag auf die Funktion «{funktion}» für das Konto {name} wurde abgelehnt{auftrag_hinweis}.\n\n".$roleClosing],
                'revoked' => ['label' => 'Funktion entzogen', 'subject' => 'Funktion entzogen: {funktion}', 'body' => "Guten Tag\n\nDem Konto {name} wurde die Funktion «{funktion}» entzogen{auftrag_hinweis}.\n\n".$roleClosing],
            ]),
            // Löschung gesperrter Konten (#436): nur an die Schulleitung, die Person hat keinen Zugang mehr
            'konto-loeschung' => self::entry(MailGroup::Account, 'Löschung eines Kontos', 'Schulleitung', 'Wenn die Löschung eines gesperrten Kontos beantragt, ausgeführt oder abgelehnt wird oder der Antrag hinfällig ist.', 'secondary', ['name', 'rolle', 'auftrag', 'tage'], [
                'requested' => ['label' => 'Löschung beantragt', 'subject' => 'Löschung eines Kontos beantragt', 'body' => "Guten Tag\n\nFür das gesperrte Konto {name} (Rolle «{rolle}») wurde die Löschung beantragt (Geschäft {auftrag}). Eine zweite berechtigte Person muss sie innert {tage} Tagen unter Administration › Rollenanträge bestätigen.\n\n".$deletionClosing],
                'requested_learner' => ['label' => 'Löschung beantragt, Konto einer lernenden Person', 'subject' => 'Löschung eines Kontos beantragt', 'body' => "Guten Tag\n\nDas gesperrte Konto {name} (Rolle «{rolle}») gehört nach Angabe der Administration einer lernenden Person. Lernende erhalten kein Konto der Registry. Darum wurde die Löschung ohne Wartezeit beantragt (Geschäft {auftrag}). Eine zweite berechtigte Person muss sie innert {tage} Tagen unter Administration › Rollenanträge bestätigen.\n\nBitte prüfen Sie, weshalb die Person in EduKSX-Ident eine Funktion der Schulverwaltung hat.\n\n".$deletionClosing],
                'deleted_learner' => ['label' => 'Konto einer lernenden Person gelöscht', 'subject' => 'Ein Konto wurde gelöscht', 'body' => "Guten Tag\n\nDas gesperrte Konto {name} (Rolle «{rolle}») wurde ohne Wartezeit gelöscht, weil es nach Angabe der Administration einer lernenden Person gehörte (Geschäft {auftrag}). Besteht ihre Funktion in EduKSX-Ident weiter, kann bei der nächsten Anmeldung ein neues Konto entstehen.\n\n".$deletionClosing],
                'deleted' => ['label' => 'Konto gelöscht', 'subject' => 'Ein Konto wurde gelöscht', 'body' => "Guten Tag\n\nDas gesperrte Konto {name} (Rolle «{rolle}») wurde gelöscht (Geschäft {auftrag}).\n\n".$deletionClosing],
                'deleted_last_org_admin' => ['label' => 'Konto gelöscht, Zuweisungen ohne Verwaltung', 'subject' => 'Ein Konto wurde gelöscht', 'body' => "Guten Tag\n\nDas gesperrte Konto {name} (Rolle «{rolle}») wurde gelöscht (Geschäft {auftrag}). Es war das letzte mit der Verwaltung der Zuweisungen für das Sicherheitsprotokoll. Bitte bestimmen Sie dafür eine andere Person.\n\n".$deletionClosing],
                'rejected' => ['label' => 'Löschung abgelehnt', 'subject' => 'Löschung eines Kontos abgelehnt', 'body' => "Guten Tag\n\nDie Löschung des gesperrten Kontos {name} (Rolle «{rolle}») wurde abgelehnt bzw. zurückgezogen (Geschäft {auftrag}). Das Konto bleibt gesperrt.\n\n".$deletionClosing],
                'returned' => ['label' => 'Antrag hinfällig, Konto wieder offen', 'subject' => 'Löschung eines Kontos hinfällig', 'body' => "Guten Tag\n\nDas gesperrte Konto {name} (Rolle «{rolle}») ist wieder offen, weil sich die Person mit EduKSX-Ident und einer gültigen Funktion angemeldet hat. Der Antrag auf Löschung (Geschäft {auftrag}) ist damit hinfällig.\n\n".$deletionClosing],
            ]),
            'konten-faellig' => self::entry(MailGroup::Account, 'Gesperrte Konten prüfen', 'Schulleitung', 'Wöchentlich, wenn in den letzten 7 Tagen Konten gesperrt wurden oder die Löschung gesperrter Konten zu prüfen ist. Ohne Namen.', 'secondary', ['neu_gesperrt', 'zu_pruefen', 'ueberfaellig'], $one(
                'Registry: gesperrte Konten prüfen',
                "Guten Tag\n\nStand der gesperrten Konten der Schulverwaltung in der Registry:\n\nIn den letzten 7 Tagen gesperrt: {neu_gesperrt}\nFrist abgelaufen, Löschung zu prüfen: {zu_pruefen}\nKonten aus EduKSX-Ident, Prüfung überfällig (90 Tage nach der Sperre, 12 Monate nach «Behalten»): {ueberfaellig}\n\nBitte lassen Sie die Administration unter «Benutzer» prüfen, ob diese Konten gelöscht oder entsperrt werden. Konten, deren Funktion in EduKSX-Ident weggefallen ist, öffnen sich nur mit einer neuen Anmeldung dort.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'mailversand-geaendert' => self::entry(MailGroup::Account, 'E-Mail-Versand geändert', 'Schulleitung', 'Wenn die Technik etwas am E-Mail-Versand ändert (nur im neuen Rollenmodell). Der Text ist fest.', 'secondary', [], $one(
                'E-Mail-Versand der Registry geändert',
                "Guten Tag\n\nDie Einstellungen für den E-Mail-Versand der Registry wurden geändert (Verbindung, Absender, Versandweg, Vorlage, Signatur, erlaubte Domains oder Adresse der Schulleitung). Wer und wann, steht im Sicherheitsprotokoll.\n\nWar das nicht vorgesehen, klären Sie es bitte sofort mit der Technik.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'rollenmodell' => self::entry(MailGroup::Account, 'Neues Rollenmodell', 'Schulleitung', 'Wenn der Betrieb auf das neue Rollenmodell umschaltet oder zurückstellt. Der Text ist fest.', 'secondary', ['auftrag'], [
                'switched' => ['label' => 'Umgeschaltet', 'subject' => 'Registry: Neue Funktionen gelten', 'body' => "Guten Tag\n\nDie Registry ist auf die neuen Funktionen umgestellt (Geschäft {auftrag}). Ab jetzt gelten die Zuweisungen statt der bisherigen Rollen. Wer keine Funktion hat, hat keine Rechte mehr.\n\nFunktionen vergibt der Organisations-Admin unter «Sicherheitsprotokoll» › «Zuweisungen».\n\nBitte informieren Sie die Mitarbeitenden. War die Umstellung nicht vorgesehen, klären Sie es bitte sofort mit dem Betrieb.\n\nFreundliche Grüsse\n{signatur}"],
                'returned' => ['label' => 'Zurückgestellt', 'subject' => 'Registry: Bisherige Rollen gelten wieder', 'body' => "Guten Tag\n\nDie Registry ist auf die bisherigen Rollen zurückgestellt (Geschäft {auftrag}). Eine Rolle gilt nur, wenn die Funktionen dazu bestätigt sind. Die übrigen ruhen, bis die Administration sie neu vergibt.\n\nBitte informieren Sie die Mitarbeitenden. War das nicht vorgesehen, klären Sie es bitte sofort mit dem Betrieb.\n\nFreundliche Grüsse\n{signatur}"],
                'unfinished' => ['label' => 'Zurückgestellt ohne Abschluss', 'subject' => 'Registry: Umstellung zurückgenommen, noch nicht abgeschlossen', 'body' => "Guten Tag\n\nIn der Registry gelten nicht mehr die neuen Funktionen, sondern wieder die bisherigen Rollen. Der Betrieb hat den Schalter zurückgestellt, den Schritt aber nicht abgeschlossen. Bis dahin lassen sich keine Funktionen vergeben.\n\nBitte klären Sie mit dem Betrieb, ob das vorgesehen war und unter welcher Geschäftsnummer.\n\nFreundliche Grüsse\n{signatur}"],
            ]),
            'ident-zuordnung' => self::entry(MailGroup::Account, 'Zuordnung zu EduKSX-Ident', 'Schulleitung', 'Wenn der Betrieb die Schule EduKSX-Ident zuordnet oder die Zuordnung aufhebt. Der Text ist fest.', 'secondary', ['auftrag'], [
                'led' => ['label' => 'Zugeordnet', 'subject' => 'Registry: EduKSX-Ident führt die Funktionen', 'body' => "Guten Tag\n\nDie Schule ist in der Registry EduKSX-Ident zugeordnet (Geschäft {auftrag}). Ab jetzt vergibt die Schule alle Funktionen in EduKSX-Ident. Alle Mitarbeitenden melden sich neu an, mit EduKSX-Ident. Wer nicht verknüpft ist, verliert die Rechte sofort oder innert 30 Tagen.\n\nBitte informieren Sie die Mitarbeitenden. War die Umstellung nicht vorgesehen, klären Sie es bitte sofort mit dem Betrieb.\n\nFreundliche Grüsse\n{signatur}"],
                'released' => ['label' => 'Aufgehoben', 'subject' => 'Registry: Zuordnung zu EduKSX-Ident aufgehoben', 'body' => "Guten Tag\n\nDie Zuordnung der Schule zu EduKSX-Ident ist in der Registry aufgehoben (Geschäft {auftrag}). Alle melden sich neu an. Funktionen vergibt die Schule wieder in der Registry; wer schon mit EduKSX-Ident verknüpft war, braucht neue.\n\nBitte informieren Sie die Mitarbeitenden. War das nicht vorgesehen, klären Sie es bitte sofort mit dem Betrieb.\n\nFreundliche Grüsse\n{signatur}"],
            ]),
            // Fällige Überprüfungen (#425): ohne Kennung, Namen und Geschäftsnummer, höchstens eine je Woche und Anlass
            'zuweisungen-ueberpruefung' => self::entry(MailGroup::Account, 'Überprüfung von Zuweisungen und Halten', 'Zuständige für Zuweisungen bzw. Schulpräsidium, Informationssicherheit und Datenschutz', 'Wenn eine Überprüfung fällig oder überfällig ist oder die Verwaltung der Zuweisungen ausfällt.', 'secondary', ['anzahl', 'frist'], [
                'reviews_due' => ['label' => 'Jährliche Überprüfung offen', 'subject' => 'Zuweisungen überprüfen bis {frist}', 'body' => "Guten Tag\n\nZum Schuljahreswechsel ist jede Zuweisung ohne Enddatum zu bestätigen. Offen sind noch: {anzahl}.\n\nBitte bestätigen oder entziehen Sie sie bis {frist} in der Registry unter «Sicherheitsprotokoll» › «Überprüfung». Nicht bestätigte Zuweisungen werden danach gesperrt; die betroffenen Personen verlieren ihre Rechte.\n\n".$reviewClosing],
                'review_overdue' => ['label' => 'Zuweisung mit Verantwortung nicht bestätigt', 'subject' => 'Zuweisung nicht überprüft', 'body' => "Guten Tag\n\nEine Zuweisung, ohne die niemand mehr Rechte vergeben oder genehmigen könnte, wurde zum Schuljahreswechsel nicht bestätigt. Sie bleibt vorerst wirksam.\n\nBitte sorgen Sie dafür, dass eine berechtigte Person sie in der Registry unter «Sicherheitsprotokoll» › «Überprüfung» prüft.\n\n".$reviewClosing],
                'review_escalated' => ['label' => 'Zuweisung seit 30 Tagen überfällig', 'subject' => 'Zuweisung seit 30 Tagen nicht überprüft', 'body' => "Guten Tag\n\nEine Zuweisung, ohne die niemand mehr Rechte vergeben oder genehmigen könnte, ist seit weiteren 30 Tagen nicht bestätigt. Jetzt entscheidet das Schulpräsidium.\n\nDie Zuweisung steht in der Registry unter «Sicherheitsprotokoll» › «Überprüfung».\n\n".$reviewClosing],
                'last_admin_suspended' => ['label' => 'Niemand verwaltet die Zuweisungen', 'subject' => 'Niemand kann mehr Rechte vergeben', 'body' => "Guten Tag\n\nDie letzte wirksame Zuweisung für die Verwaltung der Rechte wurde gesperrt. Bis sie entsperrt ist oder eine andere Person sie erhält, kann niemand Rechte vergeben oder entziehen.\n\nBitte klären Sie das umgehend, in der Registry unter «Sicherheitsprotokoll» › «Zuweisungen».\n\n".$reviewClosing],
                'hold_overdue' => ['label' => 'Überprüfung eines Halts überfällig', 'subject' => 'Überprüfung eines Halts überfällig', 'body' => "Guten Tag\n\nIm Sicherheitsprotokoll ist die Überprüfung eines Halts überfällig. Der Halt wirkt weiter, die betroffenen Einträge werden nicht gelöscht.\n\nBitte prüfen Sie in der Registry unter «Sicherheitsprotokoll» › «Halt», ob er noch nötig ist.\n\n".$reviewClosing],
            ]),
            'klp-adresse' => self::entry(MailGroup::Account, 'Adresse der Klassenlehrperson geändert', 'Klassenlehrperson bzw. Schulverwaltung Sek', 'Wenn die Verwaltung die E-Mail-Adresse einer Klassenlehrperson ändert.', 'municipality', ['name', 'klassen_hinweis', 'geaendert_von', 'hinweis_neuer_link'], [
                'teacher' => ['label' => 'An die Klassenlehrperson (bisherige Adresse)', 'subject' => 'Übertritt in die Sekundarstufe: Ihre E-Mail-Adresse wurde geändert', 'body' => "Guten Tag {name}\n\nDie E-Mail-Adresse, unter der Sie die Übertrittsformulare{klassen_hinweis} bearbeiten, wurde durch die Schulverwaltung geändert. Diese Mitteilung geht an Ihre bisherige Adresse. Links an diese Adresse gelten nicht mehr.\n\nWar Ihnen diese Änderung nicht bekannt? Bitte melden Sie sich sofort bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}"],
                'office' => ['label' => 'An die Schulverwaltung Sek', 'subject' => 'Übertritt: Adresse einer Klassenlehrperson geändert', 'body' => "Guten Tag\n\nDie E-Mail-Adresse der Klassenlehrperson {name}{klassen_hinweis} wurde durch {geaendert_von} geändert. Frühere Links gelten nicht mehr.{hinweis_neuer_link}\n\nDiese Mitteilung enthält keinen Link. War die Änderung nicht vorgesehen, prüfen Sie sie bitte in der Verwaltung Übertritt.\n\nFreundliche Grüsse\n{signatur}"],
            ]),

            // Einladungen
            'zugang-klp' => self::entry(MailGroup::Invitations, 'Zugang Klassenlehrperson', 'Klassenlehrperson', 'Wenn die Verwaltung die Zugänge einer Einschulung an die Klassenlehrpersonen verschickt.', 'municipality', ['name', 'klasse', 'schulhaus', 'frist', 'zugang', 'gueltig_bis'], $one(
                'Übertritt in die Sekundarstufe: Ihre Klasse {klasse}, {schulhaus}',
                "Guten Tag {name}\n\nDie {schule} bittet Sie, für Ihre Klasse {klasse} ({schulhaus}) die Übertrittsformulare online auszufüllen. Bitte erfassen Sie die Angaben bis am {frist}.\n\nIhr persönlicher Link:\n{zugang}\n\nFragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'zugang-klp-ident' => self::entry(MailGroup::Invitations, 'Zugang Klassenlehrperson über EduKSX-Ident', 'Klassenlehrperson', 'Wenn die Schulverwaltung einen Vorschlag der Primarschulgemeinde für einen Zugang über EduKSX-Ident weiterverfolgt oder einen neuen Code sendet.', 'secondary', ['name', 'klasse', 'schulhaus', 'gemeinde', 'zugang', 'gueltig_bis'], $one(
                'Übertritt in die Sekundarstufe: Zugang mit Ihrem Konto, Klasse {klasse}',
                "Guten Tag {name}\n\nDie Übertrittsformulare Ihrer Klasse {klasse} ({schulhaus}) können Sie mit Ihrem eigenen Konto bei EduKSX-Ident bearbeiten.\n\nSo lösen Sie den Zugang ein:\n{zugang}\n\nDanach bestätigt die {schule} den Zugang. Erst dann sehen Sie Ihre Klasse.\n\nMöchten Sie das nicht, müssen Sie nichts tun: Der Vorschlag wird am {gueltig_bis} gelöscht. Auf Wunsch erhalten Sie stattdessen einen persönlichen Link.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'zugang-leitung-ident' => self::entry(MailGroup::Invitations, 'Zugang Leitung einer Primarschulgemeinde über EduKSX-Ident', 'Schulverwaltung Primar', 'Wenn die Schulverwaltung die Leitung der Schulverwaltung einer Primarschulgemeinde für einen Zugang über EduKSX-Ident einlädt oder einen neuen Code sendet.', 'secondary', ['gemeinde', 'einschulung', 'zugang', 'gueltig_bis'], $one(
                'Übertritt in die Sekundarstufe: Zugang für die Schulverwaltung {gemeinde}',
                "Guten Tag\n\nDie {schule} lädt Sie als Leitung der Schulverwaltung von {gemeinde} ein, «{einschulung}» mit Ihrem eigenen Konto bei EduKSX-Ident zu bearbeiten. Sie erfassen damit die Liste Ihrer Gemeinde und können Zugänge für Ihre Klassenlehrpersonen vorschlagen.\n\nSo lösen Sie den Zugang ein:\n{zugang}\n\nDanach bestätigt die {schule} den Zugang. Erst dann sehen Sie die Angaben Ihrer Gemeinde.\n\nSind Sie nicht zuständig oder möchten Sie das nicht, müssen Sie nichts tun: Die Einladung wird am {gueltig_bis} gelöscht.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'liste-einladung' => self::entry(MailGroup::Invitations, 'Einladung Liste der 6. Klassen (bestehendes Konto)', 'Schulverwaltung Primar', 'Einladung zur Liste, wenn die Person schon ein Konto hat und ohne eigenen Text eingeladen wird.', 'secondary', ['name', 'gemeinde', 'einschulung', 'frist', 'link'], $one(
                'Liste der 6. Klassen bis {frist} ({gemeinde})',
                "Guten Tag {name}\n\nDie Schulverwaltung der {schule} bittet Sie, für «{einschulung}» die Liste der 6. Klassen der Primarschulgemeinde {gemeinde} bis {frist} hochzuladen (Schülerinnen und Schüler, Erziehungsberechtigte, Klassenlehrpersonen mit E-Mail-Adresse und Klassenbezeichnung).\n\nZur Übersicht Ihrer Aufträge (Anmeldung mit Ihrem Konto): {link}\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),

            // Erinnerungen
            'erinnerung-klp' => self::entry(MailGroup::Reminders, 'Erinnerung Klassenlehrperson', 'Klassenlehrperson', 'Vor Ablauf der Frist, wenn noch nicht alle Formulare einer Klasse abgeschlossen sind.', 'municipality', ['name', 'klasse', 'schulhaus', 'frist', 'eingeladen_am'], $one(
                'Erinnerung: Übertritt in die Sekundarstufe, Klasse {klasse}, {schulhaus}',
                "Guten Tag {name}\n\nDie Frist für die Übertrittsformulare Ihrer Klasse {klasse} ({schulhaus}) läuft am {frist} ab. Für Ihre Klasse sind noch nicht alle Formulare abgeschlossen.\n\nBitte öffnen Sie den persönlichen Link aus unserer E-Mail vom {eingeladen_am} und fordern Sie einen Code an. Nach Ablauf der Frist sind die Angaben nur noch lesbar.\n\nFalls Sie den Link nicht mehr finden oder alles erledigt ist, melden Sie sich bitte bei: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // Termine vor den Formularen (Schlusstest): nur Datum, Aufgabe und Anzahl
            'erinnerung-klp-termine' => self::entry(MailGroup::Reminders, 'Erinnerung Termine der Klassenlehrperson', 'Klassenlehrperson', 'So viele Tage vor «Gespräch voraussichtliche Zuteilung» und «Gesamtbeurteilung und Empfehlung» wie bei der Einschulung eingestellt, wenn in der Klasse noch Kinder offen sind.', 'municipality', ['name', 'klasse', 'schulhaus', 'fristen', 'eingeladen_am'], $one(
                'Erinnerung: Nahe Termine zum Übertritt, Klasse {klasse}, {schulhaus}',
                "Guten Tag {name}\n\nFür Ihre Klasse {klasse} ({schulhaus}) sind bald Termine zum Übertritt fällig:\n\n{fristen}\n\nWelche Kinder noch offen sind, sehen Sie in der Übersicht Ihrer Klasse: Bitte öffnen Sie den persönlichen Link aus unserer E-Mail vom {eingeladen_am} und fordern Sie einen Code an.\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // fehlende Unterschriften der Eltern (#326, U69, Auflage 1239): nur Anzahl, keine Namen
            'erinnerung-unterschriften' => self::entry(MailGroup::Reminders, 'Erinnerung fehlende Unterschriften', 'Klassenlehrperson', 'Vor der Frist «Unterschriften der Eltern», wenn in einer Klasse noch Unterschriften fehlen.', 'municipality', ['name', 'klasse', 'schulhaus', 'frist', 'kinder', 'eingeladen_am', 'papierhinweis'], $one(
                'Erinnerung: Unterschriften der Eltern bis {frist}, Klasse {klasse}',
                "Guten Tag {name}\n\nBis am {frist} sollen die Unterschriften der Eltern zum Übertritt vorliegen. In Ihrer Klasse {klasse} ({schulhaus}) fehlen noch Unterschriften (Anzahl Kinder: {kinder}).\n\nWelche Kinder es sind, sehen Sie in der Checkliste Ihrer Klasse: Bitte öffnen Sie den persönlichen Link aus unserer E-Mail vom {eingeladen_am} und fordern Sie einen Code an. Die Eltern können digital, vor Ort oder auf Papier unterschreiben. {papierhinweis}\n\nSind die Eltern mit dem Zuteilungsentscheid nicht mehr einverstanden, gilt das Verfahren bei Uneinigkeit (Zweitgespräch, Zuteilungsentscheid 2).\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // Verwaltung Sek (#668, Auflage 1809): nur Bezeichnung und Datum
            'zugaenge-enden' => self::entry(MailGroup::Reminders, 'Zugänge im Übertritt enden bald', 'Schulverwaltung Sek', '14 Tage vor dem Ende von Zugängen über EduKSX-Ident, die ohne Organisation der Schulgemeinde nur 90 Tage gelten; einmal je Zugang. Ohne Namen.', 'secondary', ['anzahl', 'link'], $one(
                'Übertritt: Zugänge enden bald',
                "Guten Tag\n\nZugänge von Lehrpersonen oder Leitungen abgebender Schulgemeinden, die in den nächsten 14 Tagen enden: {anzahl}\n\nSie gelten höchstens 90 Tage, weil für die Schulgemeinde keine Organisation aus EduKSX-Ident gewählt ist. Ohne Erneuerung enden sie am genannten Datum; danach braucht es einen neuen Vorschlag oder eine neue Einladung.\n\nDie Übersicht mit dem Enddatum und dem Weg zum Erneuern in EduKSX-Ident (mit der Rechteverwaltung): {link}\n\nFragen Sie vor dem Erneuern bei der Schulgemeinde nach, ob die Lehrpersonen ihrer Liste noch dort arbeiten. Nennen Sie dabei nicht, wer einen Zugang hat. Bei einer Leitung prüfen Sie es selbst über eine bekannte Nummer.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'erinnerung-fristen' => self::entry(MailGroup::Reminders, 'Erinnerung Fristen des Terminplans', 'Verantwortliche Person Administration', 'So viele Tage vor einer Frist wie bei der Einschulung eingestellt, wenn der Schritt im Ablauf noch offen ist; einmal je Frist.', 'secondary', ['name', 'einschulung', 'fristen', 'link'], $one(
                'Erinnerung: Nahe Fristen im Terminplan',
                "Guten Tag {name}\n\nFür «{einschulung}» laufen bald Fristen ab, deren Schritt im Ablauf noch offen ist:\n\n{fristen}\n\nZum Terminplan (Anmeldung mit Ihrem Konto): {link}\n\nSie erhalten diese E-Mail, weil Sie bei dieser Einschulung als verantwortliche Person Administration eingetragen sind.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'erinnerung-liste' => self::entry(MailGroup::Reminders, 'Erinnerung Liste der 6. Klassen', 'Schulverwaltung Primar', 'So viele Tage vor der Frist wie bei der Einschulung eingestellt, wenn die Liste noch fehlt, oder wenn die Verwaltung von Hand erinnert.', 'secondary', ['name', 'gemeinde', 'einschulung', 'frist', 'link'], $one(
                'Erinnerung: Liste der 6. Klassen bis {frist} ({gemeinde})',
                "Guten Tag {name}\n\nDie Liste der 6. Klassen der Primarschulgemeinde {gemeinde} für «{einschulung}» fehlt noch. Bitte laden Sie sie bis {frist} hoch.\n\nZur Übersicht Ihrer Aufträge (Anmeldung mit Ihrem Konto): {link}\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),

            // Mitteilungen
            'liste-geliefert' => self::entry(MailGroup::Notices, 'Liste geliefert', 'Schulverwaltung Sek', 'Wenn eine Primarschulgemeinde ihre Liste hochgeladen hat.', 'secondary', ['gemeinde', 'einschulung', 'geliefert_am', 'klassen', 'kinder', 'link'], $one(
                'Liste geliefert: {gemeinde}',
                "Guten Tag\n\nDie Primarschulgemeinde {gemeinde} hat für «{einschulung}» am {geliefert_am} eine Liste geliefert (Klassen: {klassen}, Kinder: {kinder}).\n\nBitte prüfen Sie Klassen und Klassenlehrpersonen: {link}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // Vereinbarung als PDF im Anhang (#585)
            // Auflage 240: ohne Kind, Klasse und Grund
            'rueckfrage-klp' => self::entry(MailGroup::Notices, 'Rückfrage der Verwaltung', 'Klassenlehrperson', 'Am Morgen nach einer Rückfrage zu einem Formular, solange sie offen ist; mehrere Rückfragen in einer E-Mail. Ohne Kind, Klasse und Grund.', 'secondary', ['name', 'eingeladen_am'], $one(
                'Rückfrage zu Ihren Übertrittsformularen',
                "Guten Tag {name}\n\nZu Ihren Übertrittsformularen gibt es eine Rückfrage der Sekundarschule. Das Formular ist wieder geöffnet.\n\nWorum es geht, sehen Sie in der Übersicht Ihrer Klasse: Bitte öffnen Sie den persönlichen Link aus unserer E-Mail vom {eingeladen_am} und fordern Sie einen Code an. Schliessen Sie das Formular danach erneut ab.\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // Auflage 2152: ohne Kind, Person, Klasse und Adresse
            'elternadresse-klp' => self::entry(MailGroup::Notices, 'Neue E-Mail-Adresse von Eltern', 'Klassenlehrperson', 'Am Morgen, nachdem die Schulverwaltung eine gemeldete E-Mail-Adresse von Eltern übernommen hat, solange sie nicht bestätigt ist; mehrere Adressen in einer E-Mail. Ohne Kind, Person und Adresse.', 'secondary', ['name', 'eingeladen_am'], $one(
                'Neue E-Mail-Adresse von Eltern bestätigen lassen',
                "Guten Tag {name}\n\nDie Schulverwaltung hat eine neue E-Mail-Adresse von Eltern Ihrer Klasse übernommen. Die Eltern müssen sie bestätigen, bevor sie wieder E-Mails erhalten.\n\nBitte fordern Sie die Bestätigung an: Öffnen Sie den persönlichen Link aus unserer E-Mail vom {eingeladen_am}, fordern Sie einen Code an und wählen Sie «Elterninfo».\n\nBei Fragen: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'vereinbarung-primar' => self::entry(MailGroup::Notices, 'Vereinbarung mit der Primarschulgemeinde', 'Funktions-E-Mail der Primarschulgemeinde', 'Wenn die Schulverwaltung Sek die Vereinbarung als PDF sendet (Übertritt › Schulgemeinde).', 'secondary', ['gemeinde'], $one(
                'Vereinbarung zum Übertritt in die Sekundarstufe ({gemeinde})',
                "Guten Tag\n\nIm Anhang finden Sie die Vereinbarung über die Zusammenarbeit und den Datenaustausch beim Übertritt zwischen der Primarschulgemeinde {gemeinde} und der {schule}.\n\nBitte prüfen Sie das Dokument, lassen Sie es von den zuständigen Personen unterschreiben und senden Sie es an uns zurück: {adresse}. Sie erhalten danach ein beidseitig unterschriebenes Exemplar.\n\nBei Fragen erreichen Sie uns hier: {kontakt}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'zweites-gespraech' => self::entry(MailGroup::Notices, 'Zweites Übertrittsgespräch', 'Klassenlehrperson Primar, Lehrperson Sek und Schulleitung Primar', 'Wenn die Verwaltung die Planung eines zweiten Gesprächs mitteilt; Lehrperson Sek und Schulleitung Primar auch, wenn die Klassenlehrperson den Termin einträgt.', 'municipality', ['einleitung', 'kind', 'klasse', 'schulhaus', 'termin_zeilen', 'lehrperson_sek', 'kontakte_vorgespraech', 'naechster_schritt'], [
                'class_teacher' => ['label' => 'An die Klassenlehrperson Primar', 'subject' => 'Zweites Übertrittsgespräch – Klasse {klasse}, {schulhaus}', 'body' => "Guten Tag\n\n{einleitung}\n\nKind: {kind}\nKlasse: {klasse}, {schulhaus}\n{termin_zeilen}\nLehrperson Sekundarschule: {lehrperson_sek}\n\n{kontakte_vorgespraech}{naechster_schritt}\nBei Fragen wenden Sie sich bitte an: {kontakt}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}"],
                'secondary' => ['label' => 'An die Lehrperson Sek', 'subject' => 'Zweites Übertrittsgespräch – Klasse {klasse}, {schulhaus}', 'body' => "Guten Tag\n\n{einleitung}\n\nKind: {kind}\nKlasse: {klasse}, {schulhaus}\n{termin_zeilen}\nLehrperson Sekundarschule: {lehrperson_sek}\n\n{kontakte_vorgespraech}{naechster_schritt}\nBei Fragen wenden Sie sich bitte an: {kontakt}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}"],
                'primary_head' => ['label' => 'An die Schulleitung Primar', 'subject' => 'Zweites Übertrittsgespräch – Klasse {klasse}, {schulhaus}', 'body' => "Guten Tag\n\n{einleitung}\n\nKind: {kind}\nKlasse: {klasse}, {schulhaus}\n{termin_zeilen}\nLehrperson Sekundarschule: {lehrperson_sek}\n\n{naechster_schritt}\nBei Fragen wenden Sie sich bitte an: {kontakt}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}"],
            ]),
            'standortgespraech' => self::entry(MailGroup::Notices, 'Datum des Standortgesprächs', 'Dafür freigegebene Lehrperson Sek', 'Wenn die Klassenlehrperson das geplante Datum einer Lehrperson der Sekundarschule mitteilt (Schalter in den Einstellungen).', 'municipality', ['datum', 'schulhaus', 'klassenlehrperson'], $one(
                'Gesprächstermin',
                "Guten Tag\n\nFür ein Gespräch mit Eltern, an dem Sie als Lehrperson der Sekundarschule teilnehmen, ist dieses Datum vorgesehen:\n{datum}\n\nSchulhaus: {schulhaus}\nKlassenlehrperson: {klassenlehrperson}\n\nZeit, Ort und alles Weitere besprechen Sie bitte direkt mit der Klassenlehrperson. Sie teilt Ihnen auch mit, wenn sich das Datum ändert.\n\nDiese Mitteilung enthält keine Angaben zum Kind.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'anfrage-zweitgespraech' => self::entry(MailGroup::Notices, 'Anfrage Zweitgespräch', 'Zuständige der Sekundarschule', 'Wenn eine Klassenlehrperson im ZE1 «nicht einverstanden» speichert (nach 10 Minuten) oder ein Zweitgespräch von Hand anfragt.', 'secondary', ['link'], $one(
                'Neue Anfrage für ein Zweitgespräch',
                "Guten Tag\n\nFür ein Kind einer Primarschule ist ein Zweitgespräch zum Übertritt nötig. Sie sind dafür zuständig.\n\nDie Anfrage finden Sie nach der Anmeldung unter «Zuteilung › Zweitgespräche & ZE2», Register «Anfragen»:\n{link}\n\nDiese Mitteilung enthält keine Angaben zum Kind.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'gespraechstermin' => self::entry(MailGroup::Notices, 'Gesprächstermin Übertritt', 'Schulleitung und Lehrperson Sek', 'Wenn ein Gespräch mit den Eltern und der Sekundarschule geplant oder geändert wird.', 'secondary', ['einleitung', 'kind', 'klasse', 'schulhaus', 'termin', 'ort', 'teilnehmende'], $one(
                'Gesprächstermin Übertritt',
                "Guten Tag\n\n{einleitung}\n\nKind: {kind}\nKlasse: {klasse}, {schulhaus}\nTermin: {termin}\nOrt: {ort}\nTeilnehmende: {teilnehmende}\n\nBei Fragen wenden Sie sich bitte an: {kontakt}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}",
            )),

            // Dokumente an Eltern
            'entscheid-pdf' => self::entry(MailGroup::Parents, 'Dokument als PDF', 'Erziehungsberechtigte', 'Auf Wunsch der Eltern: Zuteilungsentscheid als PDF mit Passwort.', 'municipality', [], $one(
                'Dokument zum Übertritt in die Sekundarschule',
                "Guten Tag\n\nWie im Gespräch mit der Klassenlehrperson vereinbart, erhalten Sie das besprochene Dokument zum Übertritt als PDF im Anhang.\n\nDas PDF ist mit einem Passwort geschützt. Das Passwort hat Ihnen die Klassenlehrperson im Gespräch gegeben. Wir senden das Passwort nie per E-Mail.\n\n{$parentAsk}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'zweitgespraech-eltern' => self::entry(MailGroup::Parents, 'Einladung zum zweiten Gespräch', 'Erziehungsberechtigte', 'Wenn der Termin des zweiten Gesprächs feststeht.', 'municipality', ['termin', 'ort', 'kontakt_sek'], $one(
                'Einladung zum Gespräch zum Übertritt',
                "Guten Tag\n\nWir laden Sie zum zweiten Gespräch zum Übertritt Ihres Kindes in die Sekundarschule ein.\n\nTermin: {termin}\nOrt: {ort}\n\nAm Gespräch nehmen die Klassenlehrperson und eine Lehrperson der Sekundarschule teil. Ist der Termin nicht möglich, melden Sie sich bitte bei der Klassenlehrperson.{kontakt_sek}\n\nDiese Mitteilung enthält keinen Link.\n\nFreundliche Grüsse\n{signatur}",
            )),

            // Elternzugang
            'eltern-bestaetigen' => self::entry(MailGroup::ParentAccess, 'Adresse bestätigen', 'Erziehungsberechtigte', 'Wenn Eltern eine E-Mail-Adresse angeben.', 'municipality', ['anrede', 'link', 'schutzhinweis', 'stunden'], $one(
                'Bitte bestätigen Sie Ihre E-Mail-Adresse',
                "{anrede}\n\n{schule} möchte Ihnen Informationen zum Übertritt in die Sekundarstufe per E-Mail senden. Die Adresse haben wir von der Klassenlehrperson oder der Schulverwaltung der Primarschule erhalten. Bitte bestätigen Sie, dass diese E-Mail-Adresse Ihnen gehört.\n\nÖffnen Sie dazu diesen Link und wählen Sie «Adresse bestätigen»:\n{link}\n\n{schutzhinweis}\n\nHaben Sie diese E-Mail nicht erwartet? Dann müssen Sie nichts tun. Ohne Bestätigung erhalten Sie keine weiteren E-Mails dieser Art.\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-zugang' => self::entry(MailGroup::ParentAccess, 'Zugangslink', 'Erziehungsberechtigte', 'Wenn Eltern ihren Zugangslink anfordern.', 'municipality', ['anrede', 'link', 'schutzhinweis', 'gueltig_bis'], $one(
                'Ihr Zugang zum Übertritt',
                "{anrede}\n\nMit diesem persönlichen Link können Sie Angaben zum Übertritt in die Sekundarstufe ansehen:\n{link}\n\n{schutzhinweis}\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}",
            ) + $withoutLetter(
                'Ihr persönlicher Zugang',
                "{anrede}\n\nDies ist Ihr persönlicher Link:\n{link}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            )),
            // Zweite Person einladen (#846, Auflage 2218): ohne Namen, Kind und Übertritt; die Adresse kann einen Tippfehler haben
            'eltern-person-einladung' => self::entry(MailGroup::ParentAccess, 'Einladung einer zweiten Person', 'Eingeladene Person', 'Wenn eine erziehungsberechtigte Person im Elternzugang eine zweite einlädt.', 'municipality', ['link', 'schutzhinweis', 'gueltig_bis'], $one(
                'Bitte ergänzen Sie Ihre Angaben',
                "Guten Tag\n\nEine Person hat Ihre E-Mail-Adresse angegeben, damit Sie der Schule Ihre eigenen Angaben mitteilen können. Öffnen Sie dazu diesen Link:\n{link}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-person-code' => self::entry(MailGroup::ParentAccess, 'Code für die Einladung einer zweiten Person', 'Erziehungsberechtigte', 'Wenn die einladende Person sich den Code per E-Mail schicken lässt.', 'municipality', ['anrede', 'code', 'schutzhinweis', 'gueltig_bis'], $one(
                'Ihr Code zum Weitergeben',
                "{anrede}\n\nSie haben eine zweite Person eingeladen. Sie braucht diesen Code:\n\n{code}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-klasse' => self::entry(MailGroup::ParentAccess, 'Neue Angaben im Elternzugang', 'Erziehungsberechtigte', 'Wenn die Verwaltung die Eltern nach der Klasseneinteilung benachrichtigt.', 'secondary', ['anrede', 'link', 'schutzhinweis', 'gueltig_bis'], $one(
                'Neue Angaben für Sie',
                "{anrede}\n\nWir haben neue Angaben zum Übertritt in die Sekundarstufe für Sie. Mit diesem persönlichen Link können Sie sie ansehen:\n{link}\n\n{schutzhinweis}\n\nBei Fragen wenden Sie sich bitte an die Sekundarschule.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-einmalcode' => self::entry(MailGroup::ParentAccess, 'Code zur Anmeldung', 'Erziehungsberechtigte', 'Bei jeder Anmeldung der Eltern: nach dem Code vom Brief, ohne Brief auf Anforderung.', 'municipality', ['anrede', 'code', 'minuten', 'schutzhinweis'], $one(
                'Ihre Anmeldung zum Übertritt',
                "{anrede}\n\nMit diesem Code schliessen Sie die Anmeldung zum Übertritt ab:\n\n{code}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            ) + $withoutLetter(
                'Ihr Code zur Anmeldung',
                "{anrede}\n\nMit diesem Code melden Sie sich an:\n\n{code}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-einladung' => self::entry(MailGroup::ParentAccess, 'Einladung Elterninfo', 'Erziehungsberechtigte', 'Wenn die Klassenlehrperson die Eltern zum Gespräch einlädt. Betreff und Einleitung kann sie je Klasse ändern; diese Vorlage ist die Vorgabe.', 'municipality', ['anrede', 'hinweis_aenderung', 'einladungstext', 'termin_hinweis', 'link', 'hinweis_provisorisch', 'schutzhinweis', 'gueltig_bis'], $one(
                'Einladung zum Gespräch Übertritt',
                "{anrede}\n\n{hinweis_aenderung}{einladungstext}\n\n{termin_hinweis}\n\nIm Elternzugang sehen Sie den Ort, können Angaben prüfen und vor dem Gespräch eine Rückmeldung geben:\n{link}{hinweis_provisorisch}\n\n{schutzhinweis}\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}",
            ) + $withoutLetter(
                'Einladung zum Gespräch',
                "{anrede}\n\n{hinweis_aenderung}{einladungstext}\n\n{termin_hinweis}\n\nDen Ort sehen Sie über Ihren persönlichen Link:\n{link}\n\n{schutzhinweis}\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-termin' => self::entry(MailGroup::ParentAccess, 'Termin bestätigt', 'Erziehungsberechtigte', 'Wenn die Klassenlehrperson einen Termin festlegt (mit Kalenderdatei).', 'municipality', ['anrede', 'termin'], $one(
                'Bestätigung Gesprächstermin Übertritt',
                "{anrede}\n\nWir bestätigen Ihnen den Termin für das Gespräch über den Übertritt in die Sekundarstufe:\n{termin}\n\nIm Anhang finden Sie den Termin als Kalenderdatei. Öffnen Sie die Datei, um den Termin in Ihren Kalender zu übernehmen.\n\nBei Fragen oder wenn Sie den Termin nicht wahrnehmen können, wenden Sie sich bitte an die Klassenlehrperson.\n\nFreundliche Grüsse\n{signatur}",
            ) + $withoutLetter(
                'Bestätigung Gesprächstermin',
                "{anrede}\n\nWir bestätigen Ihnen den Gesprächstermin:\n{termin}\n\nIm Anhang finden Sie den Termin als Kalenderdatei. Öffnen Sie die Datei, um den Termin in Ihren Kalender zu übernehmen.\n\nBei Fragen oder wenn Sie den Termin nicht wahrnehmen können, wenden Sie sich bitte an die Klassenlehrperson.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-standortgespraech' => self::entry(MailGroup::ParentAccess, 'Datum des Standortgesprächs', 'Erziehungsberechtigte', 'Wenn die Klassenlehrperson auf der Seite des Kindes das geplante Datum per E-Mail mitteilt (Schalter in den Einstellungen).', 'municipality', ['anrede', 'datum'], $one(
                'Gesprächstermin',
                "{anrede}\n\nFür das nächste Gespräch mit Ihnen ist dieses Datum vorgesehen:\n{datum}\n\nZeit und Ort teilt Ihnen die Klassenlehrperson mit. Bitte wenden Sie sich an sie, wenn Ihnen das Datum nicht passt oder Sie Fragen haben.\n\nHaben Sie schon eine Mail mit einem anderen Datum erhalten, gilt das neue.\n\nFreundliche Grüsse\n{signatur}",
            )),
            'eltern-buchung' => self::entry(MailGroup::ParentAccess, 'Termin gebucht oder abgesagt', 'Erziehungsberechtigte', 'Wenn Eltern online einen Termin buchen oder er abgesagt wird.', 'municipality', ['anrede', 'termin', 'aenderbar_stunden'], [
                'booked' => ['label' => 'Gebucht', 'subject' => 'Gesprächstermin Übertritt', 'body' => "{anrede}\n\nIhr Gesprächstermin zum Übertritt in die Sekundarstufe ist gebucht:\n{termin}\n\nDen Ort sehen Sie im Elternzugang. Bis {aenderbar_stunden} Stunden vor dem Termin können Sie ihn dort ändern oder absagen. Für Ihren Kalender liegt eine Datei bei.\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}"],
                'cancelled' => ['label' => 'Abgesagt', 'subject' => 'Gesprächstermin Übertritt', 'body' => "{anrede}\n\nDer online gebuchte Gesprächstermin zum Übertritt in die Sekundarstufe ist abgesagt. Haben Sie ihn in Ihrem Kalender eingetragen, löschen Sie ihn dort bitte.\n\nBitte wählen Sie im Elternzugang einen neuen Termin oder wenden Sie sich an die Klassenlehrperson.\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}"],
                'booked_'.self::WITHOUT_LETTER => ['label' => 'Gebucht, ohne Brief', 'subject' => 'Gesprächstermin', 'body' => "{anrede}\n\nIhr Gesprächstermin ist gebucht:\n{termin}\n\nDen Ort sehen Sie, wenn Sie sich anmelden. Bis {aenderbar_stunden} Stunden vor dem Termin können Sie ihn dort ändern oder absagen. Für Ihren Kalender liegt eine Datei bei.\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}"],
                'cancelled_'.self::WITHOUT_LETTER => ['label' => 'Abgesagt, ohne Brief', 'subject' => 'Gesprächstermin', 'body' => "{anrede}\n\nDer online gebuchte Gesprächstermin ist abgesagt. Haben Sie ihn in Ihrem Kalender eingetragen, löschen Sie ihn dort bitte.\n\nBitte melden Sie sich an und wählen Sie einen neuen Termin oder wenden Sie sich an die Klassenlehrperson.\n\n{$parentAsk}\n\nFreundliche Grüsse\n{signatur}"],
            ]),
        ];
    }

    /**
     * @param  'secondary'|'municipality'  $signature
     * @param  list<string>  $placeholders
     * @param  array<string, array{label: string, subject: string, body: string}>  $variants
     * @return array{group: MailGroup, label: string, recipients: string, trigger: string, signature: 'secondary'|'municipality', placeholders: list<string>, required: list<string>, variants: array<string, array{label: string, subject: string, body: string}>}
     */
    private static function entry(MailGroup $group, string $label, string $recipients, string $trigger, string $signature, array $placeholders, array $variants): array
    {
        return [
            'group' => $group, 'label' => $label, 'recipients' => $recipients, 'trigger' => $trigger,
            'signature' => $signature, 'placeholders' => $placeholders,
            'required' => array_values(array_intersect(self::REQUIRED, [...$placeholders, 'signatur'])),
            'variants' => $variants,
        ];
    }
}
