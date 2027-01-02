<?php

namespace App\Transition\SubjectAccess;

use App\Career\TransitionTakeover;
use App\Retention\RestrictionHold;
use App\Retention\RetentionDates;
use App\Transition\Parents\Pending\PendingSubmissions;
use Carbon\CarbonImmutable;

/**
 * Zweck, Rechtsgrundlage und Löschfrist je Kategorie der Auskunft, verständlich für die gesuchstellende Person (#497).
 *
 * Getrennt vom internen Verzeichnis App\Data\Purposes (je Tabelle, mit Auflagen und offenen Punkten), das die Grundlage
 * bleibt: Ändert dort eine Frist, ist der Text hier nachzuführen. Keine Nummern von Issues, Auflagen und Entscheiden, keine
 * Befehle und keine internen Kürzel; SubjectAccessTest prüft das. Dauern kommen aus derselben Konfiguration wie der
 * Lösch-Job. Noch nicht bestätigte Angaben tragen «(vorläufig)»; die Texte sind vor dem Echtbetrieb zu bestätigen (#45).
 */
final class SubjectAccessTexts
{
    /** Kennzeichen für Angaben, die fachlich oder rechtlich noch nicht bestätigt sind */
    public const PROVISIONAL = ' (vorläufig)';

    public const PROVISIONAL_NOTICE = 'Mit «vorläufig» bezeichnete Zwecke, Rechtsgrundlagen und Löschfristen sind noch nicht abschliessend bestätigt.';

    private const TRANSITION_LAW = 'Volksschulgesetz (§ 32 VSG) und Volksschulverordnung (§ 39 VSV) des Kantons Zürich';

    private const SPECIAL_NEEDS_LAW = 'Volksschulgesetz (§§ 33 ff. VSG) und Verordnung über die sonderpädagogischen Massnahmen (VSM) des Kantons Zürich';

    /** Die Schule kann die Übertrittsdaten einer Einschulung als Ganzes löschen (TransitionTakeover, RoundDataDeletion). */
    public static function earlierNotice(): string
    {
        return 'Die Fristen gelten, solange die Schule die Übertrittsdaten nicht früher löscht. Das kann sie frühestens '.TransitionTakeover::DELETE_AFTER_DAYS.' Tage nach Beginn der Sekundarschule.';
    }

    /**
     * @return array{purpose: string, legal_basis: string, retention: string}
     */
    public static function for(string $key): array
    {
        [$purpose, $law, $lawConfirmed, $retention, $retentionConfirmed] = self::all()[$key];

        return [
            'purpose' => $purpose,
            'legal_basis' => $law.($lawConfirmed ? '' : self::PROVISIONAL),
            'retention' => $retention.($retentionConfirmed ? '' : self::PROVISIONAL),
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * Kategorie → Zweck, Rechtsgrundlage, bestätigt, Löschfrist, bestätigt.
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: bool}>
     */
    private static function all(): array
    {
        $months = RetentionDates::int('personal_months_after_cutoff', 3);
        $days = RetentionDates::int('round_days_after_cutoff', 30);
        $requestDays = RetentionDates::int('second_talk_request_days_after_done', 30);
        $signedDays = (int) config('registry.signature.retention.days_after_transfer', 30);
        $signedMonths = (int) config('registry.signature.retention.months_after_round', 3);
        $scanMonths = (int) config('registry.scans.retention.months_after_round', 3);
        $careerDays = RetentionDates::int('career_days_after_school_year', 30);

        $transferDays = max(1, (int) config('registry.escola.transfer_retention_days', 365));

        $start = 'nach Beginn der Sekundarschule';
        $hold = ' Läuft dann noch ein Verfahren oder eine Rekursfrist, erst danach.';
        $notEntering = ' Tritt das Kind nicht in die Sekundarschule ein, sofort.';
        $withMaster = 'Zusammen mit den Stammdaten des Kindes.'.$notEntering;
        $personal = "{$months} Monate {$start}.{$hold}{$notEntering}";
        $work = "{$days} Tage {$start}.{$hold}{$notEntering}";
        $back = 'Angaben zur Beilage «Fördermassnahmen» spätestens am '.self::specialNeedsDay().' nach Beginn der Sekundarschule';
        $closing = "spätestens {$months} Monate {$start}.{$hold}{$notEntering}";
        $decision = "Zusammen mit den Stammdaten, spätestens {$months} Monate {$start}.{$hold} Die Schule bewahrt den Entscheid danach im Schülerdossier auf.";
        $law = self::TRANSITION_LAW;

        // weitere Angaben, die die neue Schule nur mit dem Ja der Eltern erhält (#1081)
        $consent = ' Ohne Ja der Eltern früher: bei einem Nein sofort, sonst am Tag nach dem Abschluss der Klasse; während eines Rekurses gesperrt und danach gelöscht.';

        return [
            'master' => ['Übertritt von der Primar- in die Sekundarschule durchführen und die Klassen einteilen', $law, true,
                "Wenn die Schule die Übertrittsdaten löscht, frühestens {$days} Tage {$start}. Spätestens {$months} Monate {$start}.{$hold}", false],
            'personal' => ['Adresse und Kontakt für den Übertritt und die Aufnahme in die Sekundarschule', $law, true, $personal, false],
            'languages' => ['Verständigung mit dem Kind und den Eltern', $law, false, $personal, false],
            'origins' => ['Aufnahme in die Schulverwaltung der Sekundarschule und Bildungsstatistik', $law, false, $personal, false],
            'details' => ['Aufnahme in die Schulverwaltung der Sekundarschule und Bildungsstatistik; das Geschlecht auch, um im automatischen Vorschlag gemischte Klassen zu bilden', $law, false, $personal, false],
            'ahv' => ['Aufnahme in die Schulverwaltung der Sekundarschule und Bildungsstatistik'.self::PROVISIONAL, 'In Klärung', false, $personal, false],
            'special_details' => ['Besondere Angaben der Schulgemeinde für die Aufnahme in die Sekundarschule, zum Beispiel zu Gesundheit, Ernährung, Konfession und Sonderschulung; Weitergabe an die Schulverwaltung der Schule', $law, false, $personal.$consent, false],
            'guardians' => ['Kontakt mit den Erziehungsberechtigten im Übertrittsverfahren; ihre Antworten zu Foto-, Film- und Tonaufnahmen', $law, true, $personal, false],
            'guardian' => ['Kontakt mit den Erziehungsberechtigten im Übertrittsverfahren; ihre Antworten zu Foto-, Film- und Tonaufnahmen', $law, true, $personal, false],
            'form' => ['Übertrittsformular: gewünschter Schulweg und Bemerkungen zum Übertritt', $law, false,
                "Zusammen mit den Stammdaten des Kindes; der Vermerk «geprüft» {$days} Tage {$start}, der Grund für ein erneutes Öffnen spätestens am ".self::specialNeedsDay()." {$start}. "
                .'Tritt das Kind nicht in die Sekundarschule ein, werden Anmeldungen an andere Schulen, Bemerkungen, Grund, Vermerk und Angaben zum Gespräch sofort gelöscht.'.$consent, false],
            'special_needs' => ['Bisherige sonderpädagogische Massnahmen der Primarschule für die Planung in der Sekundarschule', self::SPECIAL_NEEDS_LAW, false,
                'Spätestens am '.self::specialNeedsDay().' nach Beginn der Sekundarschule.'.$notEntering.$consent, true],
            'placement' => ['Entscheid über die Zuteilung in die Sekundarschule und seine Vorbereitung', $law, false,
                $decision.' Tritt das Kind nicht in die Sekundarschule ein, werden Bemerkungen zum Gespräch, die Art des Gesprächs, die Anwesenheit und der Wunsch der Eltern sofort gelöscht. Bemerkungen und Aktennotiz:'.$consent, false],
            'attendance' => ['Bestimmen, wer den Zuteilungsentscheid unterschreibt', $law, false,
                $decision.' Sofort, wenn das Kind nicht in die Sekundarschule eintritt oder eine erfasste Person wechselt.', false],
            'board' => ['Entscheid der Schulpflege und Rekurs, wenn die Eltern mit der Zuteilung nicht einverstanden sind', $law, false,
                $decision, false],
            'hearing' => ['Termin der Anhörung der Eltern vor der Schulpflege', $law, false, "Sobald der Entscheid der Schulpflege erfasst ist, spätestens mit den Stammdaten des Kindes.{$notEntering}", false],
            'appointment' => ['Planung des Zuteilungsgesprächs mit Eltern und Kind und wer den Termin gebucht oder vereinbart hat', $law, false, $work, false],
            'second_talk' => ['Planung des zweiten Übertrittsgesprächs', $law, false, $work, false],
            'second_talk_request' => ['Anfrage für ein zweites Übertrittsgespräch, wenn die Eltern mit dem Zuteilungsentscheid nicht einverstanden sind', $law, false,
                "{$requestDays} Tage nach der Erledigung, spätestens {$days} Tage {$start}.{$hold}{$notEntering} Die Nachricht der Klassenlehrperson mit der Erledigung.{$consent}", false],
            'parent_mail' => ['Zustellung des Zuteilungsentscheids per E-Mail, wenn die Eltern das wünschen', $law, false, $withMaster, false],
            'signatures' => ['Dokumente digital unterschreiben lassen und die Unterschrift nachweisen', $law, true,
                "{$back}; liegt das Dokument dann noch beim Signaturdienst, erst danach. Übrige Angaben {$months} Monate {$start}.{$hold} Tritt das Kind nicht in die Sekundarschule ein, werden die unterschriebenen Dokumente sofort gelöscht; der Nachweis der Unterschrift bleibt bis zu diesen Fristen.", false],
            'onsite_signatures' => ['Unterschrift im Gespräch auf das Dokument setzen', $law, false, "{$back}; übrige Angaben zusammen mit den Stammdaten des Kindes. Wird das Dokument wieder geöffnet, sofort; das unterschriebene Blatt bleibt als ersetzte Fassung, ausser bei der Beilage «Fördermassnahmen».{$notEntering}", false],
            'signed_documents' => ['Unterschriebene Dokumente aufbewahren, bis sie im Dossier der Schule abgelegt sind; nach einer Korrektur auch die ersetzte Fassung, um den Ablauf nachzuweisen', $law, true,
                "{$signedDays} Tage nach der Ablage im Dossier der Schule, spätestens {$signedMonths} Monate {$start}.{$hold} {$back}, nach einer Korrektur sofort. Ersetzte Fassungen bleiben bis zur gleichen Frist.{$notEntering}", false],
            'scans' => ['Beleg, dass das Dokument auf Papier unterschrieben ist', $law, false, "{$scanMonths} Monate {$start}.{$hold} {$back}, nach einer Korrektur sofort. Andere Scans bleiben nach einer Korrektur bis zur gleichen Frist als ersetzte Fassung.{$notEntering}", false],
            'escola' => ['Nachweis, dass ein Dokument im Dossier der Schule abgelegt oder wieder entfernt wurde', $law, true, "{$transferDays} Tage nach der Übertragung, spätestens mit den Stammdaten des Kindes.", false],
            'wishes' => ['Wünsche der Eltern als Hinweis für die Einteilung der Klassen', $law, false, "{$work} Betrifft der Wunsch ein anderes Kind, gilt das auch für dieses. Konnte die Schule einen Namen aus dem Elternzugang keinem Kind zuordnen, spätestens 30 Tage nach der Frist für Einteilungsgesuche.", false],
            'class_assignment' => ['Einteilung in Schulhaus und Klasse der Sekundarschule, auch Entwürfe vor dem Entscheid, und Mitteilung an die Erziehungsberechtigten', $law, false, $withMaster, false],
            'parent_access' => ['Zugang der Erziehungsberechtigten zu den Angaben des Kindes', $law, false, "Beim Abschluss des Übertritts, {$closing}", false],
            'parent_reports' => ['Korrekturen, die Eltern zu den Personalien melden, bis das Sekretariat sie geprüft hat', $law, false,
                "30 Tage nach dem Entscheid oder beim Abschluss des Übertritts, {$closing}", false],
            'delivered' => ['Nur wenn die Schule diese Liste einsetzt: Die Schulverwaltung der Primarschule prüft damit ihre Lieferung, bis diese abgeschlossen ist. Die Liste enthält die gelieferten Angaben zum Kind, zu den Eltern und zu Notfallkontakten. AHV-Nummer, Herkunft, Sprache und besondere Angaben sehen nur einzelne Personen dieser Schulverwaltung, wenn zwei Personen der Sekundarschule es freigegeben haben. Mit dieser Freigabe können sie die Liste auch als Datei speichern; die Datei löschen sie nach Gebrauch selbst', $law, false,
                'Beim Abschluss der Lieferung, spätestens 30 Tage nach dem Liefertermin.', false],
            'parent_pending' => ['Eingaben einer Person, die sich ohne Brief anmeldet, bis die Schule sie mit ihr bestätigt hat; sie gelten noch nicht', $law, false,
                PendingSubmissions::KEEP_DAYS." Tage nach dem Eingang, früher beim Bestätigen oder Verwerfen, spätestens beim Abschluss des Übertritts, {$closing}", false],
            'preliminary' => ['Vorbereitung der Klassenlehrperson auf das Zuteilungsgespräch; ohne rechtliche Wirkung', $law, false,
                "Sobald der Zuteilungsentscheid mit der Erklärung der Eltern erfasst ist, oder beim Abschluss des Übertritts, {$closing}", false],
            'provisional' => ['Vorschlag der Klassenlehrperson zur Vorbereitung des Zuteilungsgesprächs; ohne rechtliche Wirkung', $law, false,
                "Sobald der Zuteilungsentscheid erfasst ist, oder beim Abschluss des Übertritts, {$closing}", false],
            'waiver' => ['Mitteilung der Eltern, dass sie auf einen Gesprächstermin verzichten, und von wem sie stammt', $law, false, "Beim Abschluss des Übertritts, {$closing}", false],
            'restriction' => ['Daten nicht löschen, solange ihre Bearbeitung eingeschränkt ist, und nach dem Ende die Nachfrist einhalten', $law, false,
                'Im Übertritt mit den Angaben zum Kind, in der Schullaufbahn '.RestrictionHold::GRACE_DAYS.' Tage nach dem Ende der Einschränkung', false],
            'person' => ['Die lernende Person in der Schullaufbahn erkennen', $law, false, self::career($careerDays), false],
            'career' => ['Schullaufbahn führen: Eintritt, Übertritt, Wechsel, Wiederholung und Austritt', $law, false, self::career($careerDays), false],
            'career_measures' => ['Sonderpädagogische Massnahmen während der Schulzeit planen und nachweisen', self::SPECIAL_NEEDS_LAW, false, self::career($careerDays), false],
        ];
    }

    private static function career(int $days): string
    {
        return "Nach dem Austritt: Sobald das folgende Schuljahr seit {$days} Tagen läuft und kein Verfahren hängig ist, schlägt die Registry die Löschung vor. Gelöscht wird erst, wenn die Schule sie auslöst.";
    }

    /** Tag der Rückseite als «31. Oktober», aus derselben Einstellung wie der Lösch-Job */
    private static function specialNeedsDay(): string
    {
        return CarbonImmutable::parse(sprintf('2001-%02d-%02d', ...RetentionDates::specialNeedsDay()))->settings(['locale' => 'de'])->isoFormat('D. MMMM');
    }
}
