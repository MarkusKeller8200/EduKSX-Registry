<?php

namespace App\Approvals;

use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\OperatingContractDocument;
use App\Documents\PriorCheckDocument;
use App\Models\SchoolApproval;
use App\Signature\DigitalSignature;
use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bestätigungen der Schule und der Schulpflege (#780, U112). Die Registry hält fest, dass eine zuständige Stelle etwas bestätigt
 * hat, und knüpft daran die Wirkung:
 *
 * - digitale Unterschrift: Die Einstellung «ersetzt das Papier» lässt sich nur im bestätigten Umfang einschalten.
 * - DeepSign von Hand (#847, Auflage 2196): Platzhalter und Datei zum Hochladen gibt es nur mit Bestätigung und eingeschaltet.
 * - Briefe «Entscheid der Schulpflege» und «Klassenzuteilung»: Ohne Bestätigung ihres heutigen Wortlauts tragen sie «ENTWURF».
 *   Eine Änderung an der Vorlage verlangt eine neue Bestätigung.
 * - Betriebsvertrag, Ergebnis der Vorabkontrolle, Auflagen (#1070): Ohne sie sperrt `RealDataGate` Angaben zu Lernenden und Eltern.
 * - AHV-Nummer (#1081, AH10): Mit echten Daten führt die Registry das Feld erst danach (`SocialSecurityNumbers`).
 * - Information der Schulleitungen der Primarschulen: nur Nachweis.
 *
 * Festgehalten werden Funktion, Datum und Grundlage, nie der Name der bestätigenden Person.
 */
final class SchoolApprovals
{
    public const DIGITAL_SIGNATURE = 'digital_signature';

    public const SIGNATURE_UPLOAD = 'signature_upload';

    public const BOARD_LETTER = 'board_letter';

    public const CLASS_LETTER = 'class_letter';

    public const PRIMARY_HEADS = 'primary_heads';

    public const SCHOOL_HEAD = 'school_head';

    public const SCHOOL_BOARD = 'school_board';

    /** Vorgaben vor echten Daten (#1070): ohne sie sperrt `RealDataGate` */
    public const CONTRACT_SIGNED = 'contract_signed';

    public const PRIOR_CHECK = 'prior_check';

    public const CONDITIONS_MET = 'conditions_met';

    /** Pflichten der Schule vor dem Einschalten der AHV-Nummer (#1081, Auflage 2748) */
    public const SOCIAL_SECURITY_NUMBER = 'social_security_number';

    public const APPROVERS = [self::SCHOOL_HEAD => 'Schulleitung der Sekundarschule', self::SCHOOL_BOARD => 'Schulpflege'];

    public const MAX_REFERENCE = 120;

    /** so viele frühere Bestätigungen je Gegenstand zeigt die Seite */
    private const SHOWN_EARLIER = 5;

    public const TEXT_CHANGED = 'Die Vorlage hat sich geändert. Bitte die Seite neu laden und den Wortlaut nochmals prüfen.';

    public const OPEN_POINTS = 'Die Vorlage hat noch offene Punkte. Bitte zuerst dort ergänzen.';

    public const SCOPE_CHANGED = 'Die Vorabkontrolle hat sich geändert. Bitte die Seite neu laden und nochmals prüfen.';

    public const CONTRACT_INCOMPLETE = 'Im Betriebsvertrag fehlen noch Angaben. Bitte zuerst dort ergänzen.';

    public const CONTRACT_ENDED = 'Das erfasste Vertragsende ist vorbei. Bitte zuerst im Betriebsvertrag das neue Ende erfassen.';

    public const CONTRACT_CHANGED = 'Der Betriebsvertrag hat sich geändert. Bitte die Seite neu laden und nochmals prüfen.';

    public const PRIOR_CHECK_INCOMPLETE = 'In der Vorabkontrolle fehlen noch Angaben. Bitte zuerst dort ergänzen.';

    public const STATEMENT_CHANGED = 'Der Wortlaut hat sich geändert. Bitte die Seite neu laden und nochmals prüfen.';

    public const IN_USE = 'Die digitale Unterschrift ersetzt zurzeit das Papier. Bitte zuerst die Einstellung auf «Nein, es gilt immer das Papier» stellen.';

    public const NOT_COVERED = 'Dafür fehlt die Bestätigung der Schule. Bitte zuerst unter «Bestätigungen» festhalten, für welche Wege die digitale Unterschrift genügt.';

    public const UPLOAD_NOT_CONFIRMED = 'Dafür fehlt die Bestätigung. Bitte zuerst unter «Bestätigungen» festhalten, dass Vertrag, Ablage und Löschung bei DeepSign geklärt sind.';

    /** @var array<string, array{label: string, statement: string, effect: string, approvers: list<string>, template: string|null}> */
    private const SUBJECTS = [
        self::CONTRACT_SIGNED => [
            'label' => 'Betriebsvertrag unterschrieben',
            'statement' => 'Die Schule und die Firma, welche die Registry betreibt, haben den Vertrag über das Bearbeiten im Auftrag unterschrieben. Die Schulpflege hat ihn genehmigt. Er liegt bei der Schule.',
            'effect' => 'Ohne Bestätigung endet die Vorbereitung nach 14 Tagen. Angaben zu Lernenden und Eltern bleiben gesperrt. Ändern sich Parteien oder Unterauftragnehmer oder ist der Vertrag zu Ende, braucht es eine neue.',
            'approvers' => [self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::PRIOR_CHECK => [
            'label' => 'Ergebnis der Vorabkontrolle',
            'statement' => 'Das Ergebnis der Datenschutzbeauftragten liegt schriftlich vor. Was sie vor dem Start verlangt, ist umgesetzt.',
            'effect' => 'Ohne Bestätigung bleiben Angaben zu Lernenden und Eltern gesperrt. Ändert sich in der Vorabkontrolle eine genutzte Funktion oder eine erfasste Angabe, braucht es eine neue.',
            'approvers' => [self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::CONDITIONS_MET => [
            'label' => 'Auflagen zu den genutzten Funktionen erledigt',
            'statement' => 'Alle Auflagen, die vor echten Daten gelten, sind für die genutzten Funktionen erledigt und belegt, auch jene der Firma: Aufbewahrung der Protokolle und Sicherungen, geübte Wiederherstellung, Sperre für KI-Werkzeuge. Die Eltern sind informiert, die Vereinbarungen mit den Primarschulgemeinden unterschrieben.',
            'effect' => 'Ohne Bestätigung bleiben Angaben zu Lernenden und Eltern gesperrt. Ändert sich in der Vorabkontrolle eine genutzte Funktion oder eine erfasste Angabe, braucht es eine neue.',
            'approvers' => [self::SCHOOL_HEAD, self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::SOCIAL_SECURITY_NUMBER => [
            'label' => 'AHV-Nummer verwenden',
            'statement' => 'Die Schule hat der Zentralen Ausgleichsstelle gemeldet, dass sie die AHV-Nummer verwendet, oder eine Meldung des Kantons gilt für sie. Eine zuständige Person ist bezeichnet. Die Berechtigten sind geschult. Das Vorgehen bei missbräuchlichem Zugriff ist festgelegt. Es ist geregelt, wer die Nummern regelmässig prüfen lässt.',
            'effect' => 'Ohne Bestätigung bleibt das Feld AHV-Nummer überall ausgeschaltet: beim Import, im Formular, in Listen und Dateien. Erfasste Nummern bleiben gespeichert und verborgen. Ändert sich dieser Wortlaut, braucht es eine neue.',
            'approvers' => [self::SCHOOL_HEAD, self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::DIGITAL_SIGNATURE => [
            'label' => 'Digitale Unterschrift statt Papier',
            'statement' => 'Die digitale Unterschrift genügt nach rechtlicher Prüfung für das Übertrittsformular und die Zuteilungsentscheide 1 und 2. Für die Beilage «Fördermassnahmen» gilt immer das Papier.',
            'effect' => 'Danach lässt sich unter «Einstellungen» wählen, dass die digitale Unterschrift das Papier ersetzt.',
            'approvers' => [self::SCHOOL_HEAD, self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::SIGNATURE_UPLOAD => [
            'label' => 'Dokumente von Hand bei DeepSign hochladen',
            'statement' => 'Die Schule hat mit DeepCloud, dem Anbieter von DeepSign, einen Vertrag über das Bearbeiten im Auftrag nach § 25 IDV, der auch regelt, welche Bedingungen vorgehen. Die Schulpflege hat ihn genehmigt. Hochgeladen wird nur mit dem Konto der Schule. Der Speicher «DeepSign Storage» ist für die Organisation gesperrt, die Übersetzung mit DeepL nicht eingeschaltet. Wer hochlädt, speichert das unterschriebene Dokument in der Schule und löscht es danach bei DeepSign. Nicht unterschriebene Dokumente zieht sie oder er spätestens nach 14 Tagen zurück und löscht sie ebenfalls. Es ist geklärt, wie lange DeepCloud Nachweise und Sicherungen aufbewahrt. Die Datenschutz-Folgenabschätzung ist ergänzt, eine nötige Vorabkontrolle abgeschlossen, und die Eltern sind informiert.',
            'effect' => 'Ohne Bestätigung gibt es keine Platzhalter und keine Datei «Für DeepSign», auch wenn die Einstellung eingeschaltet ist.',
            'approvers' => [self::SCHOOL_BOARD],
            'template' => null,
        ],
        self::BOARD_LETTER => [
            'label' => 'Brief «Entscheid der Schulpflege»',
            'statement' => 'Die Schulpflege hat den ganzen Wortlaut gesehen, auch was er darüber sagt, was während eines Rekurses gilt. Wortlaut und Rechtsmittelbelehrung sind rechtlich geprüft.',
            'effect' => 'Ohne Bestätigung trägt der Brief «ENTWURF». Auch ein anderer Bezirksrat in den Einstellungen verlangt eine neue.',
            'approvers' => [self::SCHOOL_BOARD],
            'template' => DocumentTemplateCatalog::BOARD_DECISION,
        ],
        self::CLASS_LETTER => [
            'label' => 'Brief «Klassenzuteilung»',
            'statement' => 'Die Schule hat den Wortlaut des Briefs an die Eltern bestätigt.',
            'effect' => 'Ohne Bestätigung tragen die Briefe «ENTWURF».',
            'approvers' => [self::SCHOOL_HEAD, self::SCHOOL_BOARD],
            'template' => DocumentTemplateCatalog::CLASS_ASSIGNMENT,
        ],
        self::PRIMARY_HEADS => [
            'label' => 'Information der Schulleitungen der Primarschulen',
            'statement' => 'Alle Schulleitungen, deren Kontaktangaben schon vor dem Hinweis in der Vorinformation erfasst waren, sind nachträglich informiert. Eine eigene Fassung der Vorinformation enthält den Hinweis ebenfalls.',
            'effect' => 'Nur Nachweis, ohne Wirkung auf eine Funktion.',
            'approvers' => [self::SCHOOL_HEAD, self::SCHOOL_BOARD],
            'template' => null,
        ],
    ];

    /** Geltende Bestätigung; bei einem Brief nur, wenn sie den heutigen Wortlaut meint. */
    public static function valid(string $subject): ?SchoolApproval
    {
        $approval = self::current($subject);
        // mit dem Vertragsende endet auch die Wirkung der Bestätigung (#1070, 2676)
        if ($approval === null || ($subject === self::CONTRACT_SIGNED && OperatingContractDocument::ended())) {
            return null;
        }
        $hash = self::textHash($subject);

        return ($hash === null || hash_equals($hash, (string) $approval->text_hash)) ? $approval : null;
    }

    /** Darf der Brief aus dieser Vorlage ohne «ENTWURF» erscheinen? Vorlagen ohne Bestätigungspflicht: ja. */
    public static function templateApproved(string $template): bool
    {
        $subject = self::subjectOf($template);

        return $subject === null || self::valid($subject) !== null;
    }

    public static function needsApproval(string $template): bool
    {
        return self::subjectOf($template) !== null;
    }

    /** Deckt die Bestätigung diese Auswahl der Einstellung «ersetzt das Papier»? */
    public static function coversSignature(string $choice): bool
    {
        $scope = self::valid(self::DIGITAL_SIGNATURE)?->scope;

        return $choice === DigitalSignature::NONE || $scope === DigitalSignature::BOTH || ($scope !== null && $scope === $choice);
    }

    /**
     * @return list<array{subject: string, label: string, statement: string, effect: string, approvers: list<array{value: string, label: string}>, scopes: list<array{value: string, label: string}>, template: string|null, text_hash: string|null, open_points: int, incomplete: string|null, state: string, warning: string|null, earlier: list<array{id: string, approved_by: string, approved_on: string, reference: string, withdrawn_on: string|null}>, approval: array{scope: string|null, approved_by: string, approved_on: string, reference: string, recorded_on: string, recorded_by: string|null}|null}>
     */
    public static function overview(): array
    {
        $rows = [];
        foreach (self::SUBJECTS as $subject => $definition) {
            $approval = self::current($subject);
            $valid = $approval !== null && self::valid($subject) !== null;
            $earlier = SchoolApproval::query()->where('subject', $subject)->whereNotNull('withdrawn_at')->orderByDesc('withdrawn_at')->orderByDesc('id')->limit(self::SHOWN_EARLIER)->get();
            $rows[] = [
                'subject' => $subject,
                'label' => $definition['label'],
                'statement' => $definition['statement'],
                'effect' => $definition['effect'],
                'approvers' => array_map(fn (string $value): array => ['value' => $value, 'label' => self::APPROVERS[$value]], $definition['approvers']),
                'scopes' => $subject === self::DIGITAL_SIGNATURE ? self::scopes() : [],
                'template' => $definition['template'],
                'text_hash' => self::textHash($subject),
                'open_points' => $definition['template'] === null ? 0 : count(DocumentTemplates::openPoints(DocumentTemplates::text($definition['template']))),
                'incomplete' => $valid ? null : self::incomplete($subject),
                'state' => match (true) {
                    $valid => 'confirmed',
                    $approval !== null => 'outdated',
                    default => 'open',
                },
                // vor diesem Nachweis eingeschaltet: weiter gültig, aber nachzutragen
                'warning' => match (true) {
                    $subject === self::DIGITAL_SIGNATURE && ! self::coversSignature(RegistrySettings::digitalSignature()) => 'Die digitale Unterschrift ersetzt schon das Papier, ohne dass eine passende Bestätigung festgehalten ist.',
                    $subject === self::SIGNATURE_UPLOAD && ! $valid && RegistrySettings::signaturePlaceholdersChosen() => 'Die Platzhalter sind eingeschaltet, wirken aber erst mit dieser Bestätigung.',
                    default => null,
                },
                'earlier' => array_values($earlier->map(fn (SchoolApproval $a): array => [
                    'id' => $a->id,
                    'approved_by' => self::APPROVERS[$a->approved_by] ?? $a->approved_by,
                    'approved_on' => $a->approved_on->toDateString(),
                    'reference' => $a->reference,
                    'withdrawn_on' => $a->withdrawn_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                ])->all()),
                'approval' => $approval === null ? null : [
                    'scope' => $approval->scope === null ? null : (DigitalSignature::CHOICES[$approval->scope] ?? $approval->scope),
                    'approved_by' => self::APPROVERS[$approval->approved_by] ?? $approval->approved_by,
                    'approved_on' => $approval->approved_on->toDateString(),
                    'reference' => $approval->reference,
                    'recorded_on' => $approval->created_at->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    'recorded_by' => $approval->recordedBy?->name,
                ],
            ];
        }

        return $rows;
    }

    /** Dokument, das vor dieser Bestätigung vollständig sein muss; null = nichts fehlt */
    public static function incomplete(string $subject): ?string
    {
        $check = in_array($subject, [self::PRIOR_CHECK, self::CONDITIONS_MET], true);
        $undeclared = $check ? PriorCheckDocument::undeclared() : [];

        return match (true) {
            $undeclared !== [] => 'Eingeschaltet, aber in der Vorabkontrolle als «aus» angegeben: '.implode(', ', $undeclared).'. Bitte die Vorabkontrolle ergänzen oder die Funktion ausschalten.',
            $subject === self::CONTRACT_SIGNED && OperatingContractDocument::ended() => self::CONTRACT_ENDED,
            $subject === self::CONTRACT_SIGNED && OperatingContractDocument::problems() !== ['missing' => [], 'open' => []] => self::CONTRACT_INCOMPLETE,
            $check && ! PriorCheckDocument::complete() => self::PRIOR_CHECK_INCOMPLETE,
            default => null,
        };
    }

    /** @return list<string> */
    public static function subjects(): array
    {
        return array_keys(self::SUBJECTS);
    }

    /** @return list<string> */
    public static function approvers(string $subject): array
    {
        return self::SUBJECTS[$subject]['approvers'];
    }

    /**
     * Bestätigung festhalten; eine frühere zum selben Gegenstand gilt danach nicht mehr und bleibt als Nachweis.
     *
     * @param  string|null  $shown  Prüfwert des Wortlauts, den die Seite gezeigt hat
     *
     * @throws ValidationException
     */
    public static function record(string $subject, string $approvedBy, Carbon $approvedOn, string $reference, ?string $scope, ?string $shown, ?string $userId): SchoolApproval
    {
        $hash = self::textHash($subject);
        if ($hash !== null && ! hash_equals($hash, (string) $shown)) {
            throw ValidationException::withMessages(['text_hash' => match (true) {
                $subject === self::CONTRACT_SIGNED => self::CONTRACT_CHANGED,
                $subject === self::SOCIAL_SECURITY_NUMBER => self::STATEMENT_CHANGED,
                self::SUBJECTS[$subject]['template'] === null => self::SCOPE_CHANGED,
                default => self::TEXT_CHANGED,
            }]);
        }
        $problem = self::incomplete($subject);
        if ($problem !== null) {
            throw ValidationException::withMessages(['text_hash' => $problem]);
        }
        $template = self::SUBJECTS[$subject]['template'];
        if ($template !== null && DocumentTemplates::openPoints(DocumentTemplates::text($template)) !== []) {
            throw ValidationException::withMessages(['text_hash' => self::OPEN_POINTS]);
        }
        $setting = RegistrySettings::digitalSignature();
        if ($scope === DigitalSignature::DEEPSIGN && $setting === DigitalSignature::BOTH) {
            throw ValidationException::withMessages(['scope' => self::IN_USE]);
        }
        $approval = new SchoolApproval;
        try {
            DB::transaction(function () use ($approval, $subject, $approvedBy, $approvedOn, $reference, $scope, $hash, $userId): void {
                self::close($subject, $userId);
                $approval->forceFill([
                    'subject' => $subject,
                    'scope' => $scope,
                    'approved_by' => $approvedBy,
                    'approved_on' => $approvedOn,
                    'reference' => $reference,
                    'text_hash' => $hash,
                    'recorded_by_id' => $userId,
                ])->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['text_hash' => 'Eben hat jemand anders diese Bestätigung festgehalten. Bitte die Seite neu laden.']);
        }
        self::log('school_approval.recorded', $approval);

        return $approval;
    }

    /**
     * @return bool gab es eine geltende Bestätigung?
     *
     * @throws ValidationException
     */
    public static function withdraw(string $subject, ?string $userId): bool
    {
        if ($subject === self::DIGITAL_SIGNATURE && RegistrySettings::digitalSignature() !== DigitalSignature::NONE) {
            throw ValidationException::withMessages(['subject' => self::IN_USE]);
        }
        $approval = self::close($subject, $userId);
        if ($approval !== null) {
            self::log('school_approval.withdrawn', $approval);
        }

        return $approval !== null;
    }

    private static function close(string $subject, ?string $userId): ?SchoolApproval
    {
        $approval = self::current($subject);
        $approval?->forceFill(['withdrawn_at' => now(), 'withdrawn_by_id' => $userId])->save();

        return $approval;
    }

    private static function current(string $subject): ?SchoolApproval
    {
        /** @var SchoolApproval|null $approval */
        $approval = SchoolApproval::query()->with('recordedBy')->where('subject', $subject)->whereNull('withdrawn_at')->first();

        return $approval;
    }

    private static function subjectOf(string $template): ?string
    {
        return array_find_key(self::SUBJECTS, fn (array $definition): bool => $definition['template'] === $template);
    }

    /** Prüfwert des heutigen Wortlauts, beim Vertrag der Parteien, bei Ergebnis und Auflagen der genutzten Funktionen und Angaben; sonst null */
    private static function textHash(string $subject): ?string
    {
        $template = self::SUBJECTS[$subject]['template'];
        if ($subject === self::CONTRACT_SIGNED) {
            return OperatingContractDocument::partiesHash();
        }
        if (in_array($subject, [self::PRIOR_CHECK, self::CONDITIONS_MET], true)) {
            return PriorCheckDocument::scopeHash();
        }
        if ($subject === self::SOCIAL_SECURITY_NUMBER) {
            return hash('sha256', self::SUBJECTS[$subject]['statement']);
        }
        if ($template === null) {
            return null;
        }
        $text = trim(str_replace(["\r\n", "\r"], "\n", DocumentTemplates::text($template)));

        // der Bezirksrat steht in der Rechtsmittelbelehrung: Ändert er sich, braucht sie eine neue Bestätigung
        return hash('sha256', $subject === self::BOARD_LETTER ? $text."\0".RegistrySettings::districtCouncil() : $text);
    }

    /** @return list<array{value: string, label: string}> */
    private static function scopes(): array
    {
        return [
            ['value' => DigitalSignature::DEEPSIGN, 'label' => 'Nur mit Deepsign'],
            ['value' => DigitalSignature::BOTH, 'label' => 'Mit Deepsign und vor Ort'],
        ];
    }

    private static function log(string $event, SchoolApproval $approval): void
    {
        SecurityLog::record($event, Organization::id(), ['approval_id' => $approval->id, 'subject' => $approval->subject, 'scope' => $approval->scope]);
    }
}
