<?php

namespace App\Transition\SubjectAccess;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Career\CareerReadLog;
use App\Career\MeasureReadLog;
use App\Career\SchoolLevel;
use App\Models\BoardHearing;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\ConversationAppointment;
use App\Models\ConversationWaiver;
use App\Models\DeliveredStudent;
use App\Models\EscolaTransfer;
use App\Models\Learner;
use App\Models\OnsiteSignature;
use App\Models\OutboxEvent;
use App\Models\PaperScan;
use App\Models\ParentAccess;
use App\Models\ParentMailRequest;
use App\Models\ParentPendingSubmission;
use App\Models\ParentPersonInvitation;
use App\Models\ParentPreliminaryResponse;
use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\ProvisionalPlacement;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SignatureRequest;
use App\Models\SignatureSignee;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCatalog;
use App\Retention\RetentionDates;
use App\Signature\Attendance;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Delivery\DeliveredState;
use App\Transition\ExitOutcome;
use App\Transition\Form\DocumentCodes;
use App\Transition\Import\ImportFields;
use App\Transition\MeasureType;
use App\Transition\NameKey;
use App\Transition\ParentConsent;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Pending\PendingInbox;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\Process\AppealOutcome;
use App\Transition\Process\ConversationMode;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\HearingAbsence;
use App\Transition\Process\ReferralResponsible;
use App\Transition\Process\StudentStage;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishReason;
use App\Transition\ReadLog;
use App\Transition\Recommendation;
use App\Transition\RecordsAccessStatus;
use App\Transition\RelationshipType;
use App\Transition\ReopenReason;
use App\Transition\Scan\PaperScans;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Auskunft nach § 20 IDG über ein Kind bzw. eine erziehungsberechtigte Person (#23, Entscheide U60–U63, Auflagen
 * 930–955). Baut eine feste Struktur (Schema `registry.subject_access.v1`) aus einer festen Feldliste je Kategorie –
 * nie `toArray()` –, ohne Hashes, Tokens, Codes, interne Kennungen (Deepsign, Escola, connect), Bild oder Name der
 * Unterschrift vor Ort und ohne Inhalt signierter Dokumente und Scans (Auflage 932).
 *
 * - Jede Kategorie nennt Zweck, Rechtsgrundlage und Löschfrist aus SubjectAccessTexts («vorläufig», wo nicht bestätigt, #497).
 * - Inhalt nur nach den Leserechten der erstellenden Person (Auflagen 931, 952): fehlt ein Recht, steht die Kategorie
 *   mit «nicht enthalten – separat durch eine berechtigte Person» in der Datei.
 * - Gesuchstellende Person (Kind, Erziehungsberechtigte 1 oder 2, Auflage 950): Angaben der anderen
 *   erziehungsberechtigten Person nur «erfasst ja/nein»; stellt das Kind das Gesuch, von beiden Personen Beziehung und
 *   Name, Kontaktangaben nur «erfasst ja/nein» (Vorschlag); Elternzugang, Vorinformation und Meldungen zu einem
 *   Elternteil ebenfalls nur «erfasst», Meldungen zum Kind mit Wert (Auflage 956).
 * - Freitexte nur «Freitext vorhanden – vor Übergabe prüfen», im Klartext nur mit eigener Bestätigung (Auflage 951).
 * - Andere Kinder in Wünschen «ein anderes Kind», Nennungen in Wünschen anderer Eltern nur als Anzahl (Auflage 938).
 * - «Gelöscht am» (Auflage 955, #260): Kinder «nicht eintretend» mit dem Datum aus not_entering_at; sonst, wenn die
 *   Löschfrist der Kategorie (RetentionDates, #22) für die Einschulung abgelaufen, die Kategorie im Lösch-Job aktiv,
 *   keine Sperre (Rekurs) mehr wirksam ist, der Lösch-Job seit der Fälligkeit gelaufen ist (retention.run) und die
 *   Quelltabelle keine Zeilen mehr hat (nicht nur die nach Rechten gefilterten Einträge), mit dem Fälligkeitsdatum:
 *   «Keine Angaben. Allfällige Angaben wurden am … nach Ablauf der Löschfrist gelöscht.» Was trotz abgelaufener
 *   Frist noch gespeichert ist, steht mit den Angaben in der Datei. JSON zusätzlich `deleted_on` (JJJJ-MM-TT) und
 *   `deleted_reason` (not_entering bzw. retention), nur bei Stand «deleted» (abwärtskompatibel im Schema v1).
 * - Hinweis zur Löschfrist (#272), zusätzlich zum Stand: Ist die Frist abgelaufen und sind noch Angaben da, nennt er den Grund
 *   (`deferred_since`, `deferred_reason`: appeal, signature_service, pending; ohne Recht auf die Zuteilung immer pending). Löscht der Job nur den Anteil der Rückseite,
 *   steht das Datum dabei (`partially_deleted_on`). Text in `retention_note`, Felder optional im Schema v1.
 *
 * Die Leseprotokolle schreibt `logReads()` (Zusammenhang subject_access, nur IDs, Auflage 934).
 *
 * Personen nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019): `forLearner()` mit Angaben zur Person,
 * Schullaufbahn und Massnahmen; Hinweis «Teil der Auskunft der Schule», verknüpfte Übertrittsdaten nur als Hinweis.
 */
final class SubjectAccessReport
{
    public const SCHEMA = 'registry.subject_access.v1';

    public const REQUESTER_STUDENT = 'student';

    /** @var array<string, string> gesuchstellende Person */
    public const REQUESTERS = [
        'student' => 'Das Kind selbst',
        'guardian_1' => 'Erziehungsberechtigte Person 1',
        'guardian_2' => 'Erziehungsberechtigte Person 2',
        'learner' => 'Die lernende Person selbst',
        'representative' => 'Gesetzliche Vertretung (in der Registry nicht erfasst)',
    ];

    /** @var list<string> gesuchstellende Person bei der Auskunft aus der Schullaufbahn (#267, U64, Auflage 1013) */
    public const LEARNER_REQUESTERS = ['learner', 'representative'];

    /** Teil der Auskunft der Schule (#267, U64, Auflage 1014); zuständig: Schulverwaltung der Sekundarschule (Auflage 940, Entscheid Markus 14.12.2026) */
    public const LEARNER_PART_NOTICE = 'Teil der Auskunft der Schule: Diese Datei enthält nur die Angaben, die die Registry zur Schullaufbahn führt. Zuständig für die Auskunft ist die Schulverwaltung der Sekundarschule; sie gibt Stammdaten und weitere Daten (z. B. aus connect und der Schulverwaltungsanwendung) separat bekannt.';

    /** Verknüpfte Übertrittsdaten: nur Hinweis, keine Daten (#267, Auflage 1018); Titel und Text auch für die Seite */
    public const LEARNER_TRANSITION_TITLE = 'Übertrittsdaten vorhanden – separate Auskunft';

    public const LEARNER_TRANSITION_TEXT = 'Zu dieser Person sind auch Daten aus dem Übertrittsverfahren gespeichert. Diese stehen nicht in dieser Datei, sondern in einer separaten Auskunft über das Kind.';

    public const LEARNER_TRANSITION_NOTICE = self::LEARNER_TRANSITION_TITLE.': '.self::LEARNER_TRANSITION_TEXT;

    /** @var list<string> Nie in der Auskunft aus der Schullaufbahn (#267, Auflagen 941, 1015) */
    public const LEARNER_NOT_INCLUDED = [
        'Lese- und Sicherheitsprotokolle (wer wann gelesen hat): nur auf besonderes Gesuch.',
        'Historie der Änderungen (nur interne Angaben, ohne Werte).',
        'Interne Kennungen und Verweise (Referenz auf connect, IDs, erfassende Person).',
        'Inhalt der Meldungen an connect: nur Kennungen ohne Namen (siehe Empfänger).',
        'Stammdaten und weitere Daten der Schule (connect, Schulverwaltungsanwendung): bei der Schulverwaltung der Sekundarschule.',
    ];

    public const FREE_TEXT_HIDDEN = 'Freitext vorhanden – vor Übergabe prüfen (nicht ausgegeben)';

    public const RECORDED = 'erfasst';

    public const NOT_RECORDED = 'nicht erfasst';

    public const OMITTED_NOTE = 'Nicht enthalten: Diese Angaben stellt separat eine Person mit dem Recht dafür zusammen.';

    /** Hinweis zum Umgang mit der Datei (Auflage 936) */
    public const HANDLING = 'Diese Datei enthält besonders schützenswerte Personendaten. Nur der gesuchstellenden Person übergeben (persönlich oder eingeschrieben), nicht per E-Mail senden und nach der Übergabe löschen.';

    /** @var list<string> Nie in der Auskunft (Auflagen 941, 942, 944, 947) */
    public const NOT_INCLUDED = [
        'Lese- und Sicherheitsprotokolle (wer wann gelesen hat): nur auf besonderes Gesuch.',
        'Versandprotokoll der E-Mails: nur gekürzte Adressen ohne Bezug zu einer Person, nicht zuordenbar.',
        'Historie der Änderungen (nur interne Angaben, ohne Werte).',
        'Notiz der Klassenlehrperson Primar: betrifft die Lehrperson.',
        'Interne Kennungen, Prüfsummen, Codes und Links (Deepsign, Escola, connect, Elternzugang).',
        self::COPIES_NOT_INCLUDED,
        'Hinweise der Klassenlehrperson, dass ein Verzicht auf einen Termin zu klären ist.',
        'Bild bzw. eingetippter Name der Unterschrift vor Ort: nur ob und wann unterschrieben wurde.',
    ];

    /** Ohne Option «Kopien beilegen» (Auflagen 942, 1005) */
    public const COPIES_NOT_INCLUDED = 'Inhalt der signierten Dokumente und Scans: nur als Liste mit Datum; Kopien nur mit der Option «Kopien beilegen».';

    /** Vermerk statt der Kopie eines alten Formulars ohne das Recht auf die AHV-Nummer (#446, Auflage 1350) */
    public const COPY_SOCIAL_SECURITY_NUMBER = 'nicht beigelegt: Auf diesem älteren Blatt kann die AHV-Nummer stehen. Einsicht oder Kopie ab dem Original auf Papier auf Anfrage bei der Schulverwaltung.';

    /** Hinweis am Anfang der Auskunft dazu (Auflage 1529) */
    public const COPIES_OLD_FORM_OMITTED = 'Der Scan des Übertrittsformulars ist nicht beigelegt, weil auf diesem älteren Blatt die AHV-Nummer stehen kann. Einsicht oder Kopie ab dem Original auf Papier gibt die Schulverwaltung auf Anfrage.';

    /** Ordner der Kopien im ZIP (#259) */
    public const COPIES_FOLDER = 'Kopien';

    /** Ohne Recht K4: keine Kopie der Rückseite, ohne Angabe, ob es eine gibt (Auflage 1006, wie U61) */
    public const COPIES_SPECIAL_OMITTED = 'Kopien der Beilage «Fördermassnahmen»: nicht enthalten – separat durch eine berechtigte Person.';

    /** Das Formular zeigt Nationalität und Erstsprache (#322, Auflage 1357) */
    public const COPIES_FORM_OMITTED = 'Kopien des Formulars: nicht enthalten, weil es Nationalität und Erstsprache zeigt – separat durch eine berechtigte Person.';

    /** Kopien sind die Originale ohne Schwärzung (Auflage 1007) */
    public const COPIES_NOTICE = 'Die Kopien im Ordner «Kopien» sind die gespeicherten Originale ohne Schwärzung. Sie können Angaben Dritter enthalten (z. B. die andere erziehungsberechtigte Person, Freitexte, Unterschriften); signierte PDF können zudem ein Signaturprotokoll mit E-Mail- und IP-Adressen anderer Personen enthalten (weitere Unterzeichnende). Vor der Übergabe prüfen und nötigenfalls schwärzen.';

    /** @var array<string, string> Dateiname der signierten Dokumente je Art (ohne Namen, Auflage 1010) */
    private const KIND_FILES = [
        SignatureRequest::KIND_FORM => 'formular',
        SignatureRequest::KIND_SECOND_DECISION => 'zuteilungsentscheid-2',
        SignatureRequest::KIND_SPECIAL_NEEDS => 'rueckseite',
    ];

    /** @var list<string> Angaben der Gemeindeliste zur Verständigung (RS7) */
    public const LANGUAGE_DETAILS = ['first_language_text', 'colloquial_language'];

    /** @var list<string> Angaben der Gemeindeliste zur Herkunft */
    public const ORIGIN_DETAILS = ['nationality_text', 'place_of_origin', 'origin_country'];

    /** Aufenthaltsbewilligung: nicht mehr erfasst und gelöscht (#322); ein Rest, etwa aus einer Sicherung, erscheint nirgends (1431) */
    private const REMOVED_DETAIL = 'residence_permit';

    /** @var list<string> Rechte mit erhöhtem Schutz: Das Protokoll nennt das Kind */
    private const ELEVATED = ['student_languages.read_protected', 'student_origins.read_protected', 'transition_students.read_protected'];

    /** @var list<string> Kategorien, die bei «nicht eintretend» sofort gelöscht werden (U31) */
    private const DELETED_ON_NOT_ENTERING = ['personal', 'languages', 'origins', 'details', 'ahv', 'special_details', 'guardians', 'special_needs',
        'appointment', 'second_talk', 'second_talk_request', 'hearing', 'parent_mail', 'signatures', 'onsite_signatures',
        'signed_documents', 'scans', 'wishes', 'class_assignment', 'parent_access', 'parent_reports', 'parent_pending', 'preliminary', 'provisional', 'waiver',
        'attendance'];

    /**
     * Kategorie der Auskunft → Kategorie des Lösch-Jobs (RetentionCatalog), mit Rekurs-Sperre ja/nein (wie die
     * Kategorie im Job). Nur Kategorien, die der Job einzeln ganz entfernt;
     * Formular, Zuteilung, Stufe 3, Anhörung, Unterschriften vor Ort, Scans, signierte Dokumente, Escola und
     * Klasseneinteilung gehen mit dem Kind und bleiben bis dahin ohne «gelöscht am». «child» entfernt das Kind ganz.
     *
     * @var array<string, array{0: string, 1: bool}>
     */
    private const RETENTION_OF = [
        'personal' => ['personal', true],
        'languages' => ['personal', true],
        'origins' => ['personal', true],
        'details' => ['personal', true],
        'ahv' => ['personal', true],
        'special_details' => ['personal', true],
        'guardians' => ['personal', true],
        'parent_access' => ['personal', true],
        'parent_reports' => ['personal', true],
        'preliminary' => ['personal', true],
        'parent_pending' => ['personal', true],
        'provisional' => ['personal', true],
        'waiver' => ['personal', true],
        // K4: kein Rekurs-Halt (U14, Auflage 902); ein beim Signaturdienst zurückgestellter Auftrag erscheint unter «signatures»
        'special_needs' => ['special_needs', false],
        'appointment' => ['round_work', true],
        'second_talk' => ['round_work', true],
        'wishes' => ['wishes', true],
        // Der Job löscht erledigte Anfragen schon 30 Tage nach «erledigt»; done_at ist danach nicht mehr gespeichert,
        // das Datum bleibt deshalb die späteste Frist (Stichtag + 30 Tage)
        'second_talk_request' => ['second_talk_requests', true],
        // Aufträge beim Signaturdienst bleiben gespeichert und erscheinen deshalb mit Angaben (Auflage 903)
        'signatures' => ['signature_proof', true],
    ];

    /**
     * Nur für den Hinweis bei noch gespeicherten Angaben (#272): nie «gelöscht am», weil das Kind bzw. die Person selbst
     * gespeichert ist.
     *
     * @var array<string, array{0: string, 1: bool}>
     */
    private const DEFERRED_ONLY = ['master' => ['child', true], 'guardian' => ['personal', true]];

    /** @var list<string> Kategorien, aus denen der Lösch-Job mit der Rückseite (K4) nur deren Anteil entfernt */
    private const SPECIAL_NEEDS_SHARE = ['signatures', 'onsite_signatures', 'signed_documents', 'scans'];

    /** @var list<string> In der Auskunft über eine erziehungsberechtigte Person: die Person ist noch gespeichert, K2 also nicht gelöscht. */
    private const RETENTION_FOR_GUARDIAN = ['signatures'];

    public const RETENTION_NOTICE = 'Das Löschdatum nach Ablauf der Löschfrist ist der Tag, ab dem die Registry die Angaben automatisch entfernt (jede Nacht); bestand an diesem Tag eine Sperre (z. B. Rekurs), wurden sie erst nach deren Ende entfernt.';

    private const SIGNEE_ROLES = [
        'teacher' => 'Klassenlehrperson',
        'guardian' => 'Erziehungsberechtigte Person',
        'secondary_teacher' => 'Lehrperson der Sekundarschule',
        'school_head' => 'Schulleitung',
    ];

    private const KIND_LABELS = [
        SignatureRequest::KIND_FORM => 'Übertrittsformular',
        SignatureRequest::KIND_SECOND_DECISION => 'Zuteilungsentscheid 2',
        SignatureRequest::KIND_SPECIAL_NEEDS => 'Beilage «Fördermassnahmen»',
    ];

    /** @var list<string> Übersicht vor dem Download (#1022): Schon das Vorhandensein ist heikel, die Anzahl steht erst in der Vorschau mit Protokoll */
    private const COUNT_WITHHELD = [...self::ELEVATED, 'transition_students.read_ahv_sensitive', 'transition_students.read_special_needs',
        'transition_students.read_special_details', 'career_measures.read'];

    /** @var list<string> ebenso, aber nach Kategorie: Verfahren vor der Schulpflege und Einschränkung (Auflagen 2148, 2590) */
    private const COUNT_WITHHELD_KEYS = ['board', 'hearing', 'restriction'];

    /** @var array<string, true> Leseprotokolle nach dem Erstellen */
    private array $reads = [];

    /** nur zählen (Übersicht, #1022): keine Werte, geschützte Kategorien nicht gelesen, kein Protokoll */
    private bool $counting = false;

    /** Kopie eines alten Formulars wegen der AHV-Nummer nicht beigelegt (Auflage 1529) */
    private bool $oldFormOmitted = false;

    /** @var list<array{type: 'scan'|'signed'|'original', id: string, path: string}> beigelegte Kopien (nur IDs und Pfad, ohne Inhalt) */
    private array $copyList = [];

    /** @var array<string, true> vergebene Dateinamen der Kopien */
    private array $copyNames = [];

    private ?string $learnerId = null;

    private ?Learner $learner = null;

    private int $measureCount = 0;

    private bool $guardianSubject = false;

    private ?string $guardianId = null;

    private bool $retentionDeleted = false;

    /** @var array<string, CarbonImmutable|null> Fälligkeit je Kategorie des Lösch-Jobs (null: nicht abgelaufen bzw. nicht aktiv) */
    private array $dueCache = [];

    private ?bool $appealHeld = null;

    /** @var array<string, bool> Lauf des Lösch-Jobs seit der Fälligkeit (UTC) */
    private array $runCache = [];

    /** @var array<string, bool> Antworten des Gates in dieser Auskunft */
    private array $granted = [];

    /**
     * @param  string  $requester  student, guardian_1 oder guardian_2
     */
    private function __construct(
        private readonly User $user,
        private readonly ?TransitionStudent $student,
        private readonly string $requester,
        private readonly bool $freeText,
        private readonly bool $copies = false,
    ) {}

    /**
     * Auskunft über das Kind. Mit $copies stehen in `_copies` die beizulegenden Kopien (Scans, signierte PDF) nach den
     * Leserechten – Rückseite nur mit K4 (#259, Auflagen 1005, 1006); der Aufrufer entfernt `_copies` vor der Ausgabe.
     *
     * @return array<string, mixed>
     */
    public static function forStudent(User $user, TransitionStudent $student, string $requester, string $reference, bool $freeText, bool $copies = false): array
    {
        $report = new self($user, $student, $requester, $freeText, $copies);

        return $report->wrap(['type' => 'student'], $reference, $report->studentCategories());
    }

    /**
     * Auskunft über eine erziehungsberechtigte Person (U63): nur ihre eigenen Angaben, ohne Daten des Kindes (nur
     * Beziehung und Schuljahr) und ohne die zweite Person (Auflage 738).
     *
     * @return array<string, mixed>
     */
    public static function forGuardian(User $user, TransitionStudent $student, TransitionGuardian $guardian, string $reference): array
    {
        $report = new self($user, $student, 'guardian_'.$guardian->position, false);
        $report->guardianSubject = true;
        $report->guardianId = $guardian->id;

        return $report->wrap(['type' => 'guardian', 'guardian_position' => $guardian->position], $reference, $report->guardianCategories($guardian));
    }

    /**
     * Auskunft über eine Person nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019): Angaben zur
     * Person (Name, Vorname, Geburtsdatum – nie platform_id, IDs oder erfassende Person), Schullaufbahn und
     * sonderpädagogische Massnahmen nach den Leserechten. Die Datei ist ein Teil der Auskunft der Schule (Auflage 1014);
     * verknüpfte Übertrittsdaten erscheinen nur als Hinweis (Auflage 1018). Ohne Kopien.
     *
     * @param  string  $requester  learner oder representative
     * @return array<string, mixed>
     */
    public static function forLearner(User $user, Learner $learner, string $requester, string $reference, bool $freeText): array
    {
        $report = new self($user, null, $requester, $freeText);

        return $report->wrap(['type' => 'learner'], $reference, $report->learnerCategories($learner));
    }

    /**
     * Übersicht der Kategorien mit Anzahl Einträge (#1022), ohne Werte und ohne Protokoll. Geschützte Kategorien
     * (`COUNT_WITHHELD`, `COUNT_WITHHELD_KEYS`) werden nicht gelesen und stehen ohne Anzahl.
     *
     * @return list<array{key: string, title: string, status: string, count: int|null}>
     */
    public static function overview(User $user, TransitionStudent $student, ?TransitionGuardian $guardian = null): array
    {
        $report = new self($user, $student, $guardian === null ? self::REQUESTER_STUDENT : 'guardian_'.$guardian->position, false);
        $report->counting = true;
        $report->guardianSubject = $guardian !== null;
        $report->guardianId = $guardian?->id;

        return self::counts($guardian === null ? $report->studentCategories() : $report->guardianCategories($guardian));
    }

    /**
     * Übersicht für die Auskunft aus der Schullaufbahn (#1022).
     *
     * @return list<array{key: string, title: string, status: string, count: int|null}>
     */
    public static function overviewForLearner(User $user, Learner $learner): array
    {
        $report = new self($user, null, self::LEARNER_REQUESTERS[0], false);
        $report->counting = true;

        return self::counts($report->learnerCategories($learner));
    }

    /**
     * @param  list<array<string, mixed>>  $categories
     * @return list<array{key: string, title: string, status: string, count: int|null}>
     */
    private static function counts(array $categories): array
    {
        return array_map(fn (array $c): array => [
            'key' => (string) $c['key'],
            'title' => (string) $c['title'],
            'status' => (string) $c['status'],
            'count' => in_array($c['status'], ['omitted', 'protected'], true) ? null : count((array) $c['entries']),
        ], $categories);
    }

    /**
     * Kategorien, die für diese Person fehlen würden (Vorschau auf der Seite, ohne Daten und ohne Protokoll).
     *
     * @return list<string> Titel
     */
    public static function omittedFor(User $user, TransitionStudent $student): array
    {
        $titles = [];
        $learner = $student->learner_id !== null ? Learner::query()->find($student->learner_id) : null;
        foreach (self::RIGHTS as $title => $ability) {
            // wie has() beim Erstellen der Datei
            $has = $learner !== null && str_starts_with($ability, 'career_') ? HouseScope::hasLearner($user, $learner, $ability) : HouseScope::has($user, $student, $ability);
            if (! $has) {
                $titles[] = $title;
            }
        }

        return $titles;
    }

    /**
     * Vorschau für die Auskunft aus der Schullaufbahn (#267): Kategorien ohne eigenes Leserecht.
     *
     * @return list<string> Titel
     */
    public static function omittedForLearner(User $user, Learner $learner): array
    {
        return array_keys(array_filter(self::LEARNER_RIGHTS, fn (string $ability): bool => ! HouseScope::hasLearner($user, $learner, $ability)));
    }

    /** @var array<string, string> Recht je Kategorie der Auskunft aus der Schullaufbahn (Vorschau, #267) */
    private const LEARNER_RIGHTS = [
        'Angaben zur Person und Schullaufbahn' => 'career_events.read',
        'Abteilung, Anforderungsstufen und Bemerkungen der Schullaufbahn' => 'career_events.read_sensitive',
        'Sonderpädagogische Massnahmen der Schullaufbahn' => 'career_measures.read',
    ];

    /** @var array<string, string> Recht je Gruppe von Kategorien (Vorschau) */
    private const RIGHTS = [
        'Erweiterte Personalien, Erziehungsberechtigte und Elternzugang' => 'transition_students.read_personal',
        'Sprache' => 'student_languages.read_protected',
        'Herkunft' => 'student_origins.read_protected',
        'Kopien des Übertrittsformulars' => 'transition_students.read_protected',
        'AHV-Nummer' => 'transition_students.read_ahv_sensitive',
        'Beilage «Fördermassnahmen»' => 'transition_students.read_special_needs',
        'Besondere Angaben der Gemeindeliste' => 'transition_students.read_special_details',
        'Formular, Zuteilung, Stufe 3, Gespräche, Wünsche und Klasseneinteilung' => 'placement_decisions.read_sensitive',
        'Schullaufbahn' => 'career_events.read',
        'Abteilung und Bemerkungen der Schullaufbahn' => 'career_events.read_sensitive',
        'Sonderpädagogische Massnahmen der Schullaufbahn' => 'career_measures.read',
    ];

    /**
     * Leseprotokolle schreiben (Zusammenhang subject_access, nur IDs; Auflage 934).
     *
     * @param  array<string, mixed>  $report
     */
    public static function logReads(array $report, ?TransitionStudent $student): void
    {
        $reads = $report['_reads'] ?? [];
        $round = $student?->transition_round_id;
        foreach (is_array($reads) ? $reads : [] as $read) {
            // Auskunft aus der Schullaufbahn (#267): ohne Kind nur die Protokolle der Schullaufbahn
            if ($student !== null) {
                match ($read) {
                    'placement' => ReadLog::placementDecisions('subject_access', [$student->id], $round),
                    'ahv' => ReadLog::socialSecurityNumbers('subject_access', [$student->id], $round),
                    'special_needs' => ReadLog::specialNeeds('subject_access', [$student->id], $round),
                    'special_details' => ReadLog::specialDetails('subject_access', [$student->id], $round),
                    'class_assignment' => ReadLog::classAssignments('subject_access', [$student->id], $round),
                    default => null,
                };
            }
            if (is_string($read) && str_starts_with($read, 'career:')) {
                CareerReadLog::sensitive('subject_access', [substr($read, 7)]);
            }
            if (is_string($read) && str_starts_with($read, 'measures:')) {
                [, $learner, $count] = explode(':', $read);
                MeasureReadLog::read($learner, (int) $count, 'subject_access');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $subject
     * @param  list<array<string, mixed>>  $categories
     * @return array<string, mixed>
     */
    private function wrap(array $subject, string $reference, array $categories): array
    {
        $reads = array_keys($this->reads);
        if ($this->learnerId !== null && isset($this->reads['career_sensitive'])) {
            $reads[] = 'career:'.$this->learnerId;
        }
        if ($this->learnerId !== null && isset($this->reads['career_measures'])) {
            $reads[] = 'measures:'.$this->learnerId.':'.$this->measureCount;
        }

        return [
            'schema' => self::SCHEMA,
            'created_at' => now()->setTimezone('Europe/Zurich')->format('d.m.Y H:i'),
            'reference' => $reference,
            'subject' => $subject,
            'requester' => ['key' => $this->requester, 'label' => self::REQUESTERS[$this->requester] ?? $this->requester],
            'free_text' => $this->freeText,
            'school_year' => $this->student !== null ? self::schoolYear($this->student) : null,
            'notices' => array_values(array_filter([
                self::HANDLING,
                $this->freeText ? 'Freitexte sind im Klartext enthalten (bestätigt: geprüft, keine Angaben Dritter).' : 'Freitexte sind nicht im Klartext enthalten. Vor einer Übergabe im Klartext auf Angaben Dritter prüfen.',
                $this->retentionDeleted ? self::RETENTION_NOTICE : null,
                $this->copies ? 'Kopien beigelegt: '.count($this->copyList).' Datei'.(count($this->copyList) === 1 ? '' : 'en').' im Ordner «'.self::COPIES_FOLDER.'» (Verweis «Kopie» bei den Scans und signierten Dokumenten).' : null,
                $this->copies ? self::COPIES_NOTICE : null,
                $this->copies && ! $this->has('transition_students.read_protected') ? self::COPIES_FORM_OMITTED : null,
                $this->oldFormOmitted ? self::COPIES_OLD_FORM_OMITTED : null,
                $this->copies && ! $this->can('transition_students.read_special_needs') ? self::COPIES_SPECIAL_OMITTED : null,
                $subject['type'] === 'learner' ? self::LEARNER_PART_NOTICE : null,
                $subject['type'] === 'learner' && $this->linkedStudent() ? self::LEARNER_TRANSITION_NOTICE : null,
                $subject['type'] === 'guardian' ? 'Die Auskunft betrifft nur das Übertrittsverfahren dieses Kindes. Für weitere Kinder gibt es je eine eigene Auskunft. Daten des Kindes sind ein eigenes Gesuch.' : null,
                SubjectAccessTexts::PROVISIONAL_NOTICE,
                $subject['type'] !== 'learner' ? SubjectAccessTexts::earlierNotice() : null,
            ])),
            'categories' => $categories,
            'recipients' => match ($subject['type']) {
                'student' => $this->recipients(),
                'learner' => $this->learnerRecipients(),
                default => [],
            },
            'not_included' => $subject['type'] === 'learner' ? self::LEARNER_NOT_INCLUDED : ($this->copies ? array_values(array_diff(self::NOT_INCLUDED, [self::COPIES_NOT_INCLUDED])) : self::NOT_INCLUDED),
            '_reads' => $reads,
            '_copies' => $this->copyList,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function learnerCategories(Learner $learner): array
    {
        $this->learnerId = $learner->id;
        $this->learner = $learner;
        $categories = [];
        $categories[] = $this->category('person', 'Angaben zur Person', 'career_events.read', fn (): array => [
            $this->fields([
                'Name' => $learner->family_name,
                'Vorname' => $learner->given_name,
                'Geburtsdatum' => self::date($learner->born_on),
            ]),
        ]);
        $categories[] = $this->careerCategory($learner);
        $categories[] = $this->careerMeasuresCategory($learner);
        $categories[] = $this->restrictionCategory(RestrictionHold::LEARNERS, $learner->id);

        return $categories;
    }

    /** @return list<array<string, mixed>> */
    private function studentCategories(): array
    {
        $s = $this->student();
        $s->loadMissing(['round', 'transitionClass.school', 'municipality', 'form', 'details', 'guardians', 'measures', 'placementDecisions']);
        $sensitive = $this->can('placement_decisions.read_sensitive');
        $personal = $this->can('transition_students.read_personal');
        $k4 = $this->can('transition_students.read_special_needs');
        // Resultat nach dem Abschluss auch ohne Zuteilungsentscheid im Leseprotokoll (Auflage 1245)
        if ($sensitive && $s->exit_outcome !== null) {
            $this->reads['placement'] = true;
        }

        $categories = [];
        $categories[] = $this->category('master', 'Stammdaten', null, fn (): array => [[
            ...$this->fields([
                'Name' => $s->family_name,
                'Vorname' => $s->given_name,
                'Geburtsdatum' => self::date($s->born_on),
                'Einschulung' => $s->round->name,
                'Klasse (6. Klasse)' => $s->transitionClass?->name,
                'Schule' => $s->transitionClass?->school?->name,
                'Schulgemeinde' => $s->municipality->name,
                'Stand' => str_replace(['ZE1', 'ZE2'], ['Zuteilungsentscheid 1', 'Zuteilungsentscheid 2'], StudentStage::of($s, $sensitive)->label()),
                'Personalien geprüft am' => self::date($s->personal_data_reviewed_at),
                'Personaldaten auf Papier unterschrieben (bestätigt am)' => self::date($s->personal_data_confirmed_at),
                'Schule und Unterricht geprüft am' => self::date($s->schooling_reviewed_at),
                'Nicht eintretend seit' => self::date($s->not_entering_at),
                // Resultat nach dem Abschluss (#324, Auflage 1233): Wert nur mit read_sensitive
                'Resultat nach dem Abschluss' => $sensitive ? $s->exitOutcome()?->label() : (($s->exitOutcome()?->leaves() ?? false) ? ExitOutcome::NOT_PLACED_LABEL : null),
                'Resultat erfasst am' => $sensitive ? self::date($s->exit_outcome_at) : null,
                'In die Schullaufbahn übernommen am' => self::date($s->career_transferred_at),
            ]),
        ]]);

        $categories[] = $this->category('personal', 'Erweiterte Personalien', 'transition_students.read_personal', fn (): array => $this->nonEmpty([
            $this->fields([
                'Strasse' => $s->street_address,
                'PLZ' => $s->postal_code,
                'Ort' => $s->locality,
                'Telefon' => $s->phone,
                'Geschlecht' => match ($s->details?->gender) {
                    'female' => 'weiblich', 'male' => 'männlich', 'diverse' => 'divers', null => null, default => $s->details->gender,
                },
                'Bildverwendung nach den Antworten im Elternzugang' => $this->requester === self::REQUESTER_STUDENT ? ImageConsent::text($s) : null,
            ]),
        ]));

        // erst in den Kategorien gelesen: Die Übersicht entschlüsselt so nichts für zurückgehaltene Kategorien
        $listed = fn (): array => $s->details->personal ?? [];
        $categories[] = $this->category('languages', 'Sprache', 'student_languages.read_protected', fn (): array => $this->nonEmpty([
            [...$this->fields(['Erstsprache' => $s->first_language_code]), ...$this->detailFields(array_intersect_key($listed(), array_flip(self::LANGUAGE_DETAILS)))],
            ...$this->deliveredSecret($s, 'languages'),
        ]));
        $categories[] = $this->category('origins', 'Herkunft', 'student_origins.read_protected', fn (): array => $this->nonEmpty([
            [...$this->fields(['Nationalität' => $s->nationality_code]), ...$this->detailFields(array_intersect_key($listed(), array_flip(self::ORIGIN_DETAILS)))],
            ...$this->deliveredSecret($s, 'origins'),
        ]));

        $categories[] = $this->category('details', 'Weitere Angaben der Gemeindeliste', 'transition_students.read_personal', fn (): array => $this->nonEmpty([
            $this->detailFields(array_merge(array_diff_key($listed(), array_flip([...self::LANGUAGE_DETAILS, ...self::ORIGIN_DETAILS, self::REMOVED_DETAIL])), $s->details->schooling ?? [])),
        ]));

        $categories[] = $this->category('ahv', 'AHV-Nummer', 'transition_students.read_ahv_sensitive', function () use ($s): array {
            $delivered = $this->deliveredSecret($s, 'ahv');
            if ($s->social_security_number === null && $s->social_security_number_noted_at === null && $delivered === []) {
                return [];
            }
            $this->reads['ahv'] = true;

            return [$this->fields([
                'AHV-Nummer' => $s->social_security_number,
                'Nachtrag oder Abweichung' => match ($s->social_security_number_note) {
                    SocialSecurityNumberNotes::SUPPLEMENT => 'nachgetragen',
                    SocialSecurityNumberNotes::SUPPLEMENT_IGNORED, SocialSecurityNumberNotes::DELIVERY_IGNORED => 'Nachtrag eingegangen, nicht gespeichert',
                    SocialSecurityNumberNotes::MISMATCH => 'als falsch gemeldet',
                    default => null,
                },
                'Nachtrag oder Abweichung gemeldet am' => $s->social_security_number_noted_at?->timezone('Europe/Zurich')->format('d.m.Y H:i'),
            ]), ...$delivered];
        });

        $categories[] = $this->category('special_details', 'Besondere Angaben der Gemeindeliste', 'transition_students.read_special_details', function () use ($s): array {
            $special = $s->details->special ?? [];
            $isr = $s->details?->isr;
            $delivered = $this->deliveredSecret($s, 'special');
            if ($special === [] && $isr === null && $delivered === []) {
                return [];
            }
            $this->reads['special_details'] = true;

            return [[...$this->fields(['Integrierte Sonderschulung (ISR)' => match ($isr) {
                'yes' => 'ja', 'no' => 'nein', default => $isr,
            }]), ...$this->detailFields($special, true)], ...$delivered];
        });

        $categories[] = $this->category('guardians', 'Erziehungsberechtigte', 'transition_students.read_personal', fn (): array => $s->guardians->sortBy('position')
            ->map(fn (TransitionGuardian $g): array => $this->guardianEntry($g))->values()->all());

        $categories[] = $this->category('delivered', 'Gelieferter Stand der Primarschule', 'transition_students.read_personal', fn (): array => DeliveredStudent::query()
            ->where('transition_student_id', $s->id)->get()->map(fn (DeliveredStudent $d): array => $this->deliveredEntry($d, $s))->values()->all());

        $categories[] = $this->category('form', 'Übertrittsformular (ohne Beilage «Fördermassnahmen»)', 'placement_decisions.read_sensitive', function () use ($s): array {
            $f = $s->form;
            if ($f === null) {
                return [];
            }

            // Altdaten auch ohne Formular der Sekundarschule (Auflage 330): ausgeben, was gespeichert ist
            return $this->nonEmpty([$this->fields([
                'Angemeldet für das Gymnasium' => $f->is_registered_gymnasium ? 'ja' : null,
                'Angemeldet für eine Privatschule' => $f->is_registered_private_school ? 'ja' : null,
                'Angemeldet für eine Sportschule' => $f->is_registered_sport_school ? 'ja' : null,
                'Weitere Beilagen vorhanden' => $f->has_attachments ? 'ja' : null,
                'Bemerkungen' => $this->free($f->remarks),
                'Bemerkungen unterschrieben in' => $f->remarks_signed_place,
                'Bemerkungen unterschrieben am' => self::date($f->remarks_signed_on),
                'Gespräch voraussichtliche Zuteilung' => self::date($f->preliminary_talk_on),
                'Standortgespräch geplant am' => self::date($f->preliminary_talk_planned_on),
                'Standortgespräch vereinbart mit' => $this->personOf($f->talkGuardian),
                'Datum für die Eltern freigegeben am' => self::date($f->preliminary_talk_shared_at),
                'Datum der Sekundarschule per E-Mail mitgeteilt am' => self::date($f->talk_notice_at),
                'Mitgeteiltes Datum an die Sekundarschule' => self::date($f->talk_notice_for),
                'Mit den Eltern geprüft am' => self::date($f->data_checked_at),
                'Abgeschlossen am' => self::date($f->submitted_at),
                'Wieder geöffnet am' => self::date($f->reopened_at),
                'Grund des Wiederöffnens' => $f->reopen_reason_category !== null ? ReopenReason::tryFrom($f->reopen_reason_category)?->label() : null,
                'Begründung des Wiederöffnens' => $this->free($f->reopen_reason),
                'Geprüft durch die Verwaltung am' => self::date($f->reviewed_at),
                'Anlass der erneuten Prüfung' => $f->review_cause?->label(),
                'Formular auf Papier unterschrieben (bestätigt am)' => self::date($f->form_paper_confirmed_at),
            ])]);
        });

        $categories[] = $this->category('special_needs', 'Beilage «Fördermassnahmen»', 'transition_students.read_special_needs', function () use ($s): array {
            $f = $s->form;
            if ($f === null || ! ($f->special_needs_required || $f->special_needs_completed_at !== null || $s->measures->isNotEmpty() || $f->disadvantage_compensation !== null)) {
                return [];
            }
            $this->reads['special_needs'] = true;
            $entries = [$this->fields([
                'Beilage «Fördermassnahmen» erforderlich' => $f->special_needs_required ? 'ja' : 'nein',
                'Abgeschlossen am' => self::date($f->special_needs_completed_at),
                'Unterschrift Lehrperson am' => self::date($f->special_needs_teacher_signed_on),
                'Nachteilsausgleich' => $f->disadvantage_compensation === null ? null : ($f->disadvantage_compensation ? 'ja' : 'nein'),
                'Nachteilsausgleich, Bemerkung' => $this->free($f->disadvantage_compensation_note),
                'Besondere Aufmerksamkeit' => $f->special_attention === null ? null : ($f->special_attention ? 'ja' : 'nein'),
                'Besondere Aufmerksamkeit, Bemerkung' => $this->free($f->special_attention_note),
                'Akteneinsicht' => $f->records_access_status !== null ? RecordsAccessStatus::tryFrom($f->records_access_status)?->label() : null,
                'Akteneinsicht zur Kenntnis genommen am' => $f->records_access_acknowledged_on,
                'Eltern bestätigen Vollständigkeit am' => self::date($f->parents_confirmed_completeness_on),
                'Unterschrift der Eltern auf Papier (bestätigt am)' => self::date($f->paper_signature_confirmed_at),
            ])];
            foreach ($s->measures as $m) {
                /** @var TransitionMeasure $m */
                $entries[] = $this->fields([
                    'Massnahme' => MeasureType::tryFrom($m->measure_type)?->label() ?? $m->measure_type,
                    'Beschreibung' => $this->free($m->detail),
                    'Seit' => $m->started_in,
                    'Durchgeführt von' => $m->provider_name,
                    'Empfehlung' => $m->recommendation !== null ? Recommendation::tryFrom($m->recommendation)?->label() : null,
                ]);
            }
            // Herkunft je Fassung (#1044, Auflage 2713); Angaben von vor der Umstellung haben keine bekannte
            foreach (SpecialNeedsVersions::of($s) as $version) {
                $entries[] = $this->fields([
                    'Fassung erfasst von' => SpecialNeedsVersions::author($version),
                    'Erstmals erfasst am' => self::date($version->created_at),
                    'Angaben dieser Fassung' => $this->free(implode('; ', array_map(fn (array $line): string => $line['label'].': '.$line['text'], SpecialNeedsVersions::lines($version))) ?: 'keine'),
                ]);
            }
            if (($conflicts = SpecialNeedsVersions::conflicts($s)) !== []) {
                $entries[] = $this->fields(['Widersprüche zwischen den Fassungen' => implode('; ', $conflicts)]);
            }

            return $entries;
        });

        $categories[] = $this->category('placement', 'Zuteilungsentscheide 1 und 2', 'placement_decisions.read_sensitive', function () use ($s): array {
            $entries = [];
            foreach ($s->placementDecisions->whereIn('stage', [1, 2])->sortBy('stage') as $d) {
                /** @var PlacementDecision $d */
                $entries[] = $this->fields([
                    'Stufe' => 'Zuteilungsentscheid '.$d->stage,
                    'Abteilung' => $d->division,
                    'Anforderungsstufen' => SchoolModel::describe($d->levels),
                    'Abteilungswunsch der Eltern' => $d->parent_division,
                    'Gespräch am' => self::date($d->conversation_held_on),
                    'Gespräch in' => $d->conversation_place,
                    'Art des Gesprächs' => $d->conversation_mode !== null ? ConversationMode::tryFrom($d->conversation_mode)?->label() : null,
                    ...$this->attendance($d),
                    'Bemerkung zum Gespräch' => $this->free($d->conversation_remark),
                    // Aktennotiz zum Zweitgespräch (#325, Auflage 1234): nur als «Freitext vorhanden» (Auflage 951)
                    'Aktennotiz zum Zweitgespräch' => $this->free($d->file_note),
                    'Erklärung der Eltern' => match ($d->parent_consent) {
                        ParentConsent::Agreed->value => 'einverstanden', ParentConsent::Disagreed->value => 'nicht einverstanden', default => null,
                    },
                    'Erklärung der Eltern am' => self::date($d->parents_declared_on),
                    'Erklärung der Eltern in' => $d->parents_declared_place,
                    'Entscheid am' => self::date($d->decided_on),
                    'Entscheid in' => $d->decided_place,
                    'Schulleitung' => $d->school_head_name,
                    'Lehrperson der Sekundarschule' => $d->secondary_teacher_name,
                    'Erfasst am' => self::date($d->submitted_at),
                    'Unterschriebenes Blatt erhalten am' => self::date($d->signed_form_received_on),
                ]);
            }
            $effective = EffectivePlacement::of($s);
            if ($effective !== null) {
                $entries[] = $this->fields(['Massgebende Zuteilung' => $effective->label()]);
            }
            if ($entries !== []) {
                $this->reads['placement'] = true;
            }

            return $entries;
        });

        $categories[] = $this->category('board', 'Stufe 3 (Schulpflege) und Rekurs', 'placement_decisions.read_sensitive', function () use ($s): array {
            $d = $s->placementDecisions->firstWhere('stage', 3);
            if (! $d instanceof PlacementDecision) {
                return [];
            }
            $this->reads['placement'] = true;

            return [$this->fields([
                'Überwiesen an die Schulpflege am' => self::date($d->referred_on),
                'Überwiesen durch' => $d->referral_responsible !== null ? ReferralResponsible::tryFrom($d->referral_responsible)?->label() : null,
                'Überweisung erfasst am' => self::date($d->referral_recorded_at),
                'Anhörung durchgeführt am' => self::date($d->hearing_held_on),
                'Keine Anhörung, Grund' => $d->hearing_absence !== null ? HearingAbsence::tryFrom($d->hearing_absence)?->label() : null,
                'Entscheid der Schulpflege am' => self::date($d->decided_on),
                'Abteilung' => $d->division,
                'Anforderungsstufen' => SchoolModel::describe($d->levels),
                'Eröffnet am' => self::date($d->notified_on),
                'Geschäftsnummer des Entscheids' => $d->decision_reference,
                'Rekurs eingereicht am' => self::date($d->appeal_filed_on),
                'Rekurs entschieden am' => self::date($d->appeal_decided_on),
                'Ergebnis des Rekurses' => $d->appeal_outcome !== null ? AppealOutcome::tryFrom($d->appeal_outcome)?->label() : null,
                'Abteilung nach Rekurs' => $d->appeal_division,
                'Anforderungsstufen nach Rekurs' => SchoolModel::describe($d->appeal_levels),
                'Geschäftsnummer des Rekurses' => $d->appeal_reference,
            ])];
        });

        $categories[] = $this->category('hearing', 'Anhörung vor der Schulpflege', 'placement_decisions.read_sensitive', function () use ($s): array {
            $h = BoardHearing::query()->where('transition_student_id', $s->id)->first();

            return $h === null ? [] : [$this->fields([
                'Termin' => self::dateTime($h->scheduled_at),
                'Ort' => $h->place,
                'Schulleitung' => $h->school_head_name,
                'Lehrperson der Sekundarschule' => $h->secondary_teacher_name,
                'Einladung versendet am' => self::date($h->notified_at),
            ])];
        });

        $categories[] = $this->category('appointment', 'Zuteilungsgespräch (Termin)', 'placement_decisions.read_sensitive', function () use ($s): array {
            $a = ConversationAppointment::query()->with(['booking.slot', 'bookedBy', 'agreedWith'])->where('transition_student_id', $s->id)->first();

            return $a === null ? [] : [$this->fields([
                'Termin' => self::dateTime($a->scheduled_at),
                'Dauer' => $a->minutes().' Minuten'.($a->duration_minutes === null && $a->booking === null ? ' (Vorgabe)' : ''),
                'Ort' => $a->place,
                'Terminfenster' => match ($a->booking?->by_teacher) {
                    null => null,
                    true => 'von der Klassenlehrperson belegt',
                    false => 'von den Eltern online gebucht',
                },
                'Gebucht durch' => $this->personOf($a->bookedBy),
                'Vereinbart mit' => $this->personOf($a->agreedWith),
                'Früherer Verzicht durch die Buchung aufgehoben' => $a->waiver_lifted ? 'ja' : null,
            ])];
        });

        $categories[] = $this->category('second_talk', 'Zweites Übertrittsgespräch', 'placement_decisions.read_sensitive', function () use ($s): array {
            $p = SecondTalkPlan::query()->where('transition_student_id', $s->id)->first();

            return $p === null ? [] : [$this->fields([
                'Lehrperson der Sekundarschule' => $p->secondary_teacher_name,
                'Termin' => self::dateTime($p->scheduled_at),
                'Ort' => $p->place,
                'Termin eingetragen durch die Klassenlehrperson' => $p->scheduled_by_teacher ? 'ja' : null,
                'Lehrperson benachrichtigt am' => self::date($p->notified_at),
            ])];
        });

        $categories[] = $this->category('second_talk_request', 'Anfrage für ein Zweitgespräch', 'placement_decisions.read_sensitive', function () use ($s): array {
            $r = SecondTalkRequest::query()->where('transition_student_id', $s->id)->first();

            return $r === null ? [] : [$this->fields([
                'Angefragt am' => self::date($r->requested_at),
                'Nachricht' => $this->free($r->message),
                'Weitergeleitet am' => self::date($r->notified_at),
                'Erledigt am' => self::date($r->done_at),
            ])];
        });

        $categories[] = $this->category('parent_mail', 'Vermerk «Eltern wünschen Mail»', 'placement_decisions.read_sensitive', fn (): array => $this->parentMail());

        $categories[] = $this->category('signatures', 'Digitale Unterschrift (Stand)', 'placement_decisions.read_sensitive', function () use ($s, $k4): array {
            $entries = [];
            $requests = SignatureRequest::query()->with('signees')->where('transition_student_id', $s->id)->orderBy('created_at')->get();
            foreach ($requests as $r) {
                if ($r->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS && ! $k4) {
                    continue;
                }
                $fields = $this->fields([
                    'Dokument' => self::KIND_LABELS[$r->document_kind] ?? $r->document_kind,
                    'Stand' => SignatureWorkflow::STATUS_LABELS[$r->status] ?? $r->status,
                    'Versendet am' => self::date($r->sent_at),
                    'Unterschrieben am' => self::date($r->completed_at),
                    'Zurückgezogen am' => self::date($r->withdrawn_at),
                ]);
                foreach ($r->signees->sortBy('signing_order') as $signee) {
                    if (! $this->hidesSigner($signee->role === 'guardian' ? 'guardian_'.$signee->guardian?->position : $signee->role)) {
                        $fields = [...$fields, ...$this->signeeFields($signee)];
                    }
                }
                if ($this->neutralSignatures()) {
                    $fields = [...$fields, ...$this->fields([self::GUARDIAN_SIGNATURES => self::RECORDED])];
                }
                $entries[] = $fields;
            }

            return $entries;
        }, fn (): bool => SignatureRequest::query()->where('transition_student_id', $s->id)->exists());

        $categories[] = $this->category('onsite_signatures', 'Unterschrift vor Ort', 'placement_decisions.read_sensitive', function () use ($s, $k4): array {
            $entries = [];
            $rows = OnsiteSignature::query()->where('transition_student_id', $s->id)->select(['id', 'document', 'signer_role', 'signed_at'])->orderBy('document')->get();
            $documents = [];
            foreach ($rows as $o) {
                if ($o->document === OnsiteSignature::SPECIAL_NEEDS_DOCUMENT && ! $k4) {
                    continue;
                }
                $documents[$o->document] = DocumentCodes::LABELS[$o->document] ?? $o->document;
                if ($this->hidesSigner($o->signer_role)) {
                    continue;
                }
                $other = $this->isOtherGuardianRole($o->signer_role);
                $entries[] = $this->fields([
                    'Dokument' => DocumentCodes::LABELS[$o->document] ?? $o->document,
                    'Person' => $this->signerLabel($o->signer_role),
                    'Unterschrieben am' => $other ? self::RECORDED : self::dateTime($o->signed_at),
                ]);
            }
            foreach ($this->neutralSignatures() ? $documents : [] as $label) {
                $entries[] = $this->fields(['Dokument' => $label, self::GUARDIAN_SIGNATURES => self::RECORDED]);
            }

            return $entries;
        }, fn (): bool => OnsiteSignature::query()->where('transition_student_id', $s->id)->exists());

        $categories[] = $this->category('signed_documents', 'Signierte Dokumente (Liste)', 'placement_decisions.read_sensitive', function () use ($s, $k4): array {
            $entries = [];
            $docs = SignedDocument::query()->whereIn('signature_request_id', SignatureRequest::query()->where('transition_student_id', $s->id)
                ->when(! $k4, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))->select('id'))
                ->with('request:id,document_kind')->select(['id', 'signature_request_id', 'signed_at', 'delete_after', 'transferred_at'])->get();
            foreach ($docs as $d) {
                $kind = $d->request->document_kind;
                $entries[] = $this->fields([
                    'Dokument' => self::KIND_LABELS[$kind] ?? $kind,
                    'Unterschrieben am' => self::date($d->signed_at),
                    'Ins Escola-Dossier übertragen am' => self::date($d->transferred_at),
                    'Wird gelöscht am' => self::date($d->delete_after),
                    'Kopie' => $this->addCopy('signed', $d->id, 'signiert-'.(self::KIND_FILES[$kind] ?? 'dokument'), $d->signed_at, $kind === SignatureRequest::KIND_SPECIAL_NEEDS),
                ]);
            }
            // unterschriebene Blätter im Original, auch ersetzte (#833, Auflage 2442)
            $originals = SignedOriginal::query()->withoutContent()->where('transition_student_id', $s->id)
                ->when(! $k4, fn ($q) => $q->where('document', '!=', DocumentCodes::SPECIAL_NEEDS))->orderBy('document')->orderBy('version')->get();
            foreach ($originals as $o) {
                $entries[] = $this->fields([
                    'Dokument' => DocumentCodes::LABELS[$o->document] ?? $o->document,
                    'Fassung' => (string) $o->version,
                    'Art' => SignedOriginals::SOURCES[$o->source],
                    'Stand' => $o->superseded_at === null ? 'Gilt' : 'Ersetzt am '.self::date($o->superseded_at),
                    $o->source === SignedOriginals::SCAN ? 'Abgelegt am' : 'Unterschrieben am' => self::date($o->signed_at),
                    'Wird gelöscht am' => self::date($o->delete_after),
                    'Kopie' => $this->addCopy('original', $o->id, ($o->superseded_at === null ? 'unterschrieben' : 'ersetzt').'-fassung-'.$o->version.'-'.$o->document, $o->signed_at, $o->document === DocumentCodes::SPECIAL_NEEDS),
                ]);
            }

            return $entries;
        }, fn (): bool => SignedDocument::query()->whereIn('signature_request_id', SignatureRequest::query()->where('transition_student_id', $s->id)->select('id'))->exists()
            || SignedOriginal::query()->where('transition_student_id', $s->id)->exists());

        $categories[] = $this->category('scans', 'Scans unterschriebener Blätter (Liste)', 'placement_decisions.read_sensitive', function () use ($s, $k4): array {
            return PaperScan::query()->where('transition_student_id', $s->id)
                ->when(! $k4, fn ($q) => $q->where('document', '!=', DocumentCodes::SPECIAL_NEEDS))
                ->select(['id', 'document', 'pages', 'document_code_id', 'may_show_social_security_number', 'created_at', 'delete_after'])->orderBy('document')->get()
                ->map(fn (PaperScan $p): array => $this->fields([
                    'Dokument' => DocumentCodes::LABELS[$p->document] ?? $p->document,
                    'Seiten' => (string) $p->pages,
                    'Abgelegt am' => self::date($p->created_at),
                    'Wird gelöscht am' => self::date($p->delete_after),
                    'Kopie' => $this->addCopy('scan', $p->id, 'scan-'.$p->document, $p->created_at, $p->document === DocumentCodes::SPECIAL_NEEDS, $p->mayShowSocialSecurityNumber()),
                ]))->values()->all();
        }, fn (): bool => PaperScan::query()->where('transition_student_id', $s->id)->exists());

        $categories[] = $this->category('escola', 'Übertragungen ins Escola-Dossier', 'placement_decisions.read_sensitive', fn (): array => EscolaTransfer::query()
            ->where('transition_student_id', $s->id)->where('dry_run', false)
            ->when(! $k4, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))
            ->orderBy('performed_at')->get(['id', 'document_kind', 'status', 'performed_at', 'undone_at'])
            ->map(fn (EscolaTransfer $t): array => $this->fields([
                'Dokument' => self::KIND_LABELS[$t->document_kind] ?? $t->document_kind,
                'Stand' => EscolaTransfer::STATUS_LABELS[$t->status] ?? $t->status,
                'Übertragen am' => self::date($t->performed_at),
                'Rückgängig gemacht am' => self::date($t->undone_at),
            ]))->values()->all());

        $categories[] = $this->category('wishes', 'Zuteilungswünsche der Eltern', 'placement_decisions.read_sensitive', fn (): array => $this->wishes());

        $categories[] = $this->category('class_assignment', 'Klasseneinteilung Sek', 'placement_decisions.read_sensitive', function () use ($s): array {
            $a = SecondaryClassAssignment::query()->with(['house', 'secondaryClass'])->where('transition_student_id', $s->id)->first();
            // Entwürfe ohne Wirkung, solange es sie gibt (#757, Auflage 2061)
            $drafts = ClassAssignmentVariantPlace::query()->with(['house', 'secondaryClass.house', 'variant'])->where('transition_student_id', $s->id)->get()
                ->map(fn (ClassAssignmentVariantPlace $p): array => $this->fields([
                    'Stand' => 'Entwurf, nicht gültig',
                    'Sek-Schulhaus' => $p->secondaryClass->house->name ?? $p->house?->name,
                    'Sek-Klasse' => $p->secondaryClass?->name,
                    'Entstanden aus' => match ($p->variant->origin) {
                        ClassAssignmentVariant::FROM_SUGGESTION => 'automatischem Vorschlag, von der Schule bearbeitbar',
                        ClassAssignmentVariant::FROM_CURRENT => 'Kopie der Einteilung',
                        default => 'Eingabe der Schule',
                    },
                    'Erstellt am' => self::date($p->variant->created_at),
                    'Löschung' => 'Mit dem Abschluss der Einteilung, spätestens '.RetentionDates::int('round_days_after_cutoff', 30).' Tage nach Beginn der Sekundarschule',
                ]))->values()->all();
            if ($a === null && $drafts === []) {
                return [];
            }
            $this->reads['class_assignment'] = true;
            if ($a === null) {
                return $drafts;
            }

            return [$this->fields([
                'Sek-Schulhaus' => $a->house->name,
                'Sek-Klasse' => $a->secondaryClass?->name,
                'Abteilung beim Einteilen' => $a->division_at_assignment,
                'Eingeteilt am' => self::date($a->assigned_at),
                'Nach dem Abschluss geändert am' => self::date($a->changed_after_completion_at),
            ]), ...$drafts];
        });

        $categories[] = $this->category('parent_access', 'Elternzugang', 'transition_students.read_personal', function () use ($s): array {
            $entries = [];
            foreach (ParentAccess::query()->with('guardian:id,position')->where('transition_student_id', $s->id)->get() as $access) {
                $position = $access->guardian->position;
                // Gesuch des Kindes (Auflage 956): Elternzugang der Eltern nur «erfasst», auch kein Vermerk oder Stand
                $entries[] = $this->isOtherGuardian($position) || $this->isStudentRequest()
                    ? $this->fields(['Person' => $this->guardianLabel($position), 'Elternzugang' => self::RECORDED])
                    : [...$this->fields(['Person' => $this->guardianLabel($position)]), ...$this->accessFields($access)];
            }

            return $entries;
        });

        $categories[] = $this->category('parent_reports', 'Rückmeldungen der Eltern zu den Personalien', 'transition_students.read_personal', fn (): array => $this->reports(
            ParentReportItem::query()->with('guardian:id,position')->where('transition_student_id', $s->id)->orderBy('created_at')->get()->all(),
            null,
        ));

        $categories[] = $this->category('preliminary', 'Vorinformation der Eltern vor dem Gespräch', 'placement_decisions.read_sensitive', function () use ($s): array {
            $entries = [];
            foreach (ParentPreliminaryResponse::query()->with('access.guardian:id,position')->where('transition_student_id', $s->id)->get() as $r) {
                $position = $r->access->guardian->position;
                $entries[] = $this->isOtherGuardian($position) || $this->isStudentRequest()
                    ? $this->fields(['Person' => $this->guardianLabel($position), 'Vorinformation' => self::RECORDED])
                    : $this->fields(['Person' => $this->guardianLabel($position), 'Vorinformation' => self::preliminaryLabel($r->response), 'Erfasst am' => self::date($r->created_at)]);
            }

            return $entries;
        });

        // ohne Brief gesendet, noch nicht bestätigt (#1046): die andere erziehungsberechtigte Person erfährt davon nichts (RO21 c)
        if ($this->isStudentRequest()) {
            $categories[] = $this->category('parent_pending', 'Eingaben der Eltern ohne Brief, noch nicht bestätigt', 'placement_decisions.read_sensitive', fn (): array => ParentPendingSubmission::query()
                ->where('transition_student_id', $s->id)->orderBy('received_at')->get()->map(fn (ParentPendingSubmission $p): array => $this->fields(['Eingabe' => self::RECORDED]))->values()->all());
        } else {
            // eigene Eingaben der gesuchstellenden Person; jene der anderen stehen nie in der Datei
            $categories[] = $this->category('parent_pending', 'Eigene Eingaben ohne Brief, noch nicht bestätigt', 'placement_decisions.read_sensitive', fn (): array => ParentPendingSubmission::query()
                ->with('access.guardian:id,position')->where('transition_student_id', $s->id)->orderBy('received_at')->get()
                ->reject(fn (ParentPendingSubmission $p): bool => $this->isOtherGuardian($p->access->guardian->position))
                ->map(fn (ParentPendingSubmission $p): array => $this->pendingFields($p))->values()->all());
        }

        // Provisorische Zuteilung der Klassenlehrperson (#288, Auflage 1106), solange sie besteht
        $categories[] = $this->category('provisional', 'Provisorische Zuteilung der Klassenlehrperson', 'placement_decisions.read_sensitive', fn (): array => ProvisionalPlacement::query()
            ->where('transition_student_id', $s->id)->get()
            ->map(fn (ProvisionalPlacement $p): array => $this->fields([
                'Abteilung' => $p->division ?? '–',
                'Stufen' => SchoolModel::describe($p->levels) ?: '–',
                'Erfasst am' => self::date($p->created_at),
            ]))->all());

        // Verzicht der Eltern auf einen Gesprächstermin (#294, Auflage 1106), solange er besteht
        $categories[] = $this->category('waiver', 'Verzicht auf einen Gesprächstermin', 'placement_decisions.read_sensitive', fn (): array => ConversationWaiver::query()
            ->where('transition_student_id', $s->id)->get()
            ->map(fn (ConversationWaiver $w): array => $this->fields([
                'Person' => $this->personOf($w->guardian),
                'Verzichtet am' => self::date($w->waived_at),
            ]))->all());

        $categories[] = $this->restrictionCategory(RestrictionHold::STUDENTS, $s->id);

        $learner = $s->learner_id !== null ? Learner::query()->find($s->learner_id) : null;
        $this->learnerId = $learner?->id;
        $this->learner = $learner;
        $categories[] = $this->careerCategory($learner);
        $categories[] = $this->careerMeasuresCategory($learner);

        return $categories;
    }

    /**
     * Schullaufbahn (Ereignisse und Klassenzuteilungen) einer lernenden Person; Abteilung, Anforderungsstufen und
     * Bemerkung nur mit career_events.read_sensitive, dann Leseprotokoll (Auflagen 934, 1017). Auch für #267.
     *
     * @return array<string, mixed>
     */
    private function careerCategory(?Learner $learner): array
    {
        return $this->category('career', 'Schullaufbahn', 'career_events.read', function () use ($learner): array {
            if ($learner === null) {
                return [];
            }
            $withSensitive = $this->can('career_events.read_sensitive');
            $entries = [];
            foreach (CareerEvent::query()->where('learner_id', $learner->id)->orderBy('occurred_on')->orderBy('created_at')->orderBy('id')->get() as $e) {
                $entries[] = $this->fields([
                    'Ereignis' => $e->event_type->label(),
                    'Datum' => self::date($e->occurred_on),
                    'Schuljahr' => $e->school_year_start.'/'.($e->school_year_start + 1),
                    'Stufe' => $e->school_level instanceof SchoolLevel ? $e->school_level->label() : null,
                    'Klasse' => $e->grade !== null ? (string) $e->grade : null,
                    'Von Schule' => $e->origin_school,
                    'Zu Schule' => $e->destination_school,
                    'Abteilung' => $withSensitive ? $e->division : null,
                    'Anforderungsstufen' => $withSensitive ? SchoolModel::describe($e->levels) : null,
                    'Bemerkung' => $withSensitive ? $this->free($e->note) : null,
                ]);
            }
            foreach (CareerClassAssignment::query()->where('learner_id', $learner->id)->orderBy('starts_on')->get() as $c) {
                $entries[] = $this->fields([
                    // ohne Klasse steht nur das Schulhaus fest, oft aus der Regel des Primarschulhauses
                    $c->class_name !== null ? 'Klassenzuteilung' : 'Schulhaus' => trim(($c->school_house_name ?? '').' '.($c->class_name ?? '')),
                    'Schuljahr' => $c->school_year_start.'/'.($c->school_year_start + 1),
                    'Von' => self::date($c->starts_on),
                    'Bis' => self::date($c->ends_on),
                ]);
            }
            if ($withSensitive && $entries !== []) {
                $this->reads['career_sensitive'] = true;
            }

            return $entries;
        });
    }

    /**
     * Sonderpädagogische Massnahmen der Schullaufbahn; mit Recht immer Leseprotokoll, auch ohne Einträge
     * (Auflagen 221, 1017). Von/Bis als Datum (TT.MM.JJJJ). Auch für #267.
     *
     * @return array<string, mixed>
     */
    private function careerMeasuresCategory(?Learner $learner): array
    {
        return $this->category('career_measures', 'Sonderpädagogische Massnahmen der Schullaufbahn', 'career_measures.read', function () use ($learner): array {
            if ($learner === null) {
                return [];
            }
            $measures = CareerMeasure::query()->where('learner_id', $learner->id)->get();
            $this->reads['career_measures'] = true;
            $this->measureCount = $measures->count();

            return $measures->map(fn (CareerMeasure $m): array => $this->fields([
                'Massnahme' => MeasureType::tryFrom($m->measure_type)?->label() ?? $m->measure_type,
                'Beschreibung' => $this->free($m->detail),
                'Von' => self::isoDate($m->starts_on),
                'Bis' => self::isoDate($m->ends_on),
            ]))->values()->all();
        });
    }

    /** @return array<string, mixed> Zeiten eingeschränkter Bearbeitung (#506), solange sie gespeichert sind */
    private function restrictionCategory(string $resource, string $id): array
    {
        return $this->category('restriction', 'Eingeschränkte Bearbeitung', null, fn (): array => array_map(fn (array $period): array => $this->fields([
            'Eingeschränkt seit' => self::date($period['from']),
            'Aufgehoben am' => self::date($period['to']),
        ]), RestrictionHold::periodsOf($resource, $id)));
    }

    /** Verknüpftes Kind im Übertritt (learner_id) vorhanden: nur Hinweis, keine Daten (Auflage 1018). */
    private function linkedStudent(): bool
    {
        return $this->learnerId !== null && TransitionStudent::query()->where('learner_id', $this->learnerId)->exists();
    }

    /**
     * Empfänger der Auskunft aus der Schullaufbahn (#267, Auflage 1019): connect nur, wenn Meldungen (Outbox) zur
     * Person bestehen; ohne Kennungen. Ohne gespeicherte Meldung nicht «keine Stellen»: zugestellte Meldungen werden
     * nach `outbox.retention_delivered_days` gelöscht (`registry:ereignisse-aufraeumen`), frühere Meldungen sind dann
     * nicht mehr ersichtlich.
     *
     * @return list<string>
     */
    private function learnerRecipients(): array
    {
        $sent = $this->learnerId !== null && OutboxEvent::query()->where('organization_id', strtolower(Organization::id()))
            ->where('subject_id', $this->learnerId)->exists();

        return $sent
            ? ['connect (Plattform der Schule): Meldungen zur Schullaufbahn, nur Kennungen ohne Namen.']
            : [self::learnerNoMessagesNotice()];
    }

    /** Hinweis ohne gespeicherte Meldung an connect, mit der Löschfrist aus der Konfiguration (Auflage 1019). */
    public static function learnerNoMessagesNotice(): string
    {
        $days = (int) config('outbox.retention_delivered_days', 30);

        return 'Keine Meldungen an connect gespeichert. Frühere Meldungen werden nach '.$days.' Tagen gelöscht und sind hier nicht mehr ersichtlich.';
    }

    /** @return list<array<string, mixed>> */
    private function guardianCategories(TransitionGuardian $guardian): array
    {
        $s = $this->student();
        $s->loadMissing('round');
        $k4 = $this->can('transition_students.read_special_needs');

        $categories = [];
        $categories[] = $this->category('guardian', 'Personalien und Beziehung zum Kind', 'transition_students.read_personal', fn (): array => [[
            ...$this->fields([
                'Erziehungsberechtigt' => $guardian->authority->label(),
                'Beziehung zum Kind' => $guardian->relationship_type->label(),
                'Schuljahr des Übertritts' => self::schoolYear($s),
                'Name' => $guardian->last_name,
                'Vorname' => $guardian->first_name,
                'E-Mail' => $guardian->email,
                'Telefon mobil' => $guardian->mobile_phone,
                'Darf die Adresse des Kindes im Elternzugang sehen seit' => self::date($guardian->address_released_at),
                'Aufnahmen des Kindes erlaubt' => $guardian->image_answered_at === null ? null : self::yesNo($guardian->image_recording),
                'Aufnahmen in der Klasse weitergeben erlaubt' => $guardian->image_answered_at === null ? null : self::yesNo($guardian->image_sharing),
                'Bildverwendung beantwortet am' => self::date($guardian->image_answered_at),
                // nur die eigene Antwort (#1081)
                'Weitere Angaben an die neue Schule erlaubt' => $guardian->handover_answered_at === null ? null : self::yesNo($guardian->handover_consent),
                'Weitere Angaben beantwortet am' => self::date($guardian->handover_answered_at),
                'Fassung des Einwilligungstexts' => $guardian->handover_text,
            ]),
            ...$this->detailFields($guardian->details ?? [], false, 'guardian'.$guardian->position.'_'),
        ]]);

        $categories[] = $this->category('delivered', 'Eigene Angaben im gelieferten Stand der Primarschule', 'transition_students.read_personal', fn (): array => DeliveredStudent::query()
            ->where('transition_student_id', $s->id)->get()->map(fn (DeliveredStudent $d): array => DeliveredState::visible($d, false))
            ->map(fn (array $values): array => $this->deliveredPerson($guardian, $values))->values()->all());

        $categories[] = $this->category('parent_access', 'Elternzugang', 'transition_students.read_personal', function () use ($s, $guardian): array {
            $access = ParentAccess::query()->where('transition_student_id', $s->id)->where('transition_guardian_id', $guardian->id)->first();

            return $access === null ? [] : [$this->accessFields($access)];
        });

        $categories[] = $this->category('parent_reports', 'Eigene Meldungen zu den Personalien', 'transition_students.read_personal', fn (): array => $this->reports(
            ParentReportItem::query()->with('guardian:id,position')->where('transition_student_id', $s->id)
                ->where('transition_guardian_id', $guardian->id)->orderBy('created_at')->get()->all(),
            $guardian,
        ));

        $categories[] = $this->category('preliminary', 'Eigene Vorinformation vor dem Gespräch', 'placement_decisions.read_sensitive', function () use ($s, $guardian): array {
            $accessId = ParentAccess::query()->where('transition_student_id', $s->id)->where('transition_guardian_id', $guardian->id)->value('id');

            return $accessId === null ? [] : ParentPreliminaryResponse::query()->where('parent_access_id', $accessId)->get()
                ->map(fn (ParentPreliminaryResponse $r): array => $this->fields(['Vorinformation' => self::preliminaryLabel($r->response), 'Erfasst am' => self::date($r->created_at)]))
                ->values()->all();
        });

        $categories[] = $this->category('parent_pending', 'Eigene Eingaben ohne Brief, noch nicht bestätigt', 'placement_decisions.read_sensitive', fn (): array => ParentPendingSubmission::query()
            ->whereIn('parent_access_id', ParentAccess::query()->where('transition_guardian_id', $guardian->id)->select('id'))->orderBy('received_at')->get()
            ->map(fn (ParentPendingSubmission $p): array => $this->pendingFields($p))
            ->values()->all());

        $categories[] = $this->category('parent_mail', 'Vermerk «Eltern wünschen Mail»', 'placement_decisions.read_sensitive', fn (): array => $this->parentMail());

        $categories[] = $this->category('signatures', 'Eigene Unterschriften (Deepsign)', 'placement_decisions.read_sensitive', function () use ($guardian, $k4): array {
            return SignatureSignee::query()->with('request:id,document_kind,status,sent_at')->where('transition_guardian_id', $guardian->id)->get()
                ->filter(fn (SignatureSignee $signee): bool => $k4 || $signee->request->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS)
                ->map(fn (SignatureSignee $signee): array => $this->fields([
                    'Dokument' => self::KIND_LABELS[$signee->request->document_kind] ?? $signee->request->document_kind,
                    'Versendet am' => self::date($signee->request->sent_at),
                    'Unterschrieben am' => self::dateTime($signee->signed_at),
                    'Abgelehnt am' => self::dateTime($signee->declined_at),
                ]))->values()->all();
        }, fn (): bool => SignatureSignee::query()->where('transition_guardian_id', $guardian->id)->exists());

        // Eigene Anwesenheit je Gespräch (#831, Auflage 2245): nie die der anderen Person
        $categories[] = $this->category('attendance', 'Eigene Anwesenheit an den Übertrittsgesprächen', 'placement_decisions.read_sensitive', function () use ($s, $guardian): array {
            $entries = [];
            foreach ($s->placementDecisions()->whereIn('stage', [1, 2])->whereNotNull('guardians_present')->orderBy('stage')->get() as $d) {
                $entries[] = $this->fields([
                    'Gespräch' => 'Zuteilungsentscheid '.$d->stage,
                    'Anwesenheit' => in_array($guardian->position, Attendance::present($d) ?? [], true) ? 'anwesend' : 'nicht anwesend',
                ]);
            }
            if ($entries !== []) {
                $this->reads['placement'] = true;
            }

            return $entries;
        });

        $categories[] = $this->category('onsite_signatures', 'Eigene Unterschriften vor Ort', 'placement_decisions.read_sensitive', fn (): array => OnsiteSignature::query()
            ->where('transition_student_id', $s->id)->where('signer_role', 'guardian_'.$guardian->position)
            ->when(! $k4, fn ($q) => $q->where('document', '!=', OnsiteSignature::SPECIAL_NEEDS_DOCUMENT))
            ->select(['id', 'document', 'signed_at'])->get()
            ->map(fn (OnsiteSignature $o): array => $this->fields([
                'Dokument' => DocumentCodes::LABELS[$o->document] ?? $o->document,
                'Unterschrieben am' => self::dateTime($o->signed_at),
            ]))->values()->all(),
            fn (): bool => OnsiteSignature::query()->where('transition_student_id', $s->id)->where('signer_role', 'guardian_'.$guardian->position)->exists());

        return $categories;
    }

    /**
     * Eine Kategorie mit Zweck, Rechtsgrundlage und Löschfrist; ohne Recht «nicht enthalten» (Auflagen 931, 952).
     *
     * «Gelöscht am» nur, wenn die Quelltabelle für die betroffene Person keine Zeilen mehr hat: `$stored` prüft das bei
     * Kategorien, deren Einträge nach Rechten gefiltert werden (z. B. Rückseite ohne read_special_needs). Sonst würde
     * eine Teilauskunft ausgeblendete, noch gespeicherte Angaben als gelöscht melden (#260).
     *
     * @param  callable(): array<int, list<array{label: string, value: string}>>  $entries
     * @param  (callable(): bool)|null  $stored  Quelltabelle hat noch Zeilen (ungefiltert); null: Einträge sind ungefiltert
     * @return array<string, mixed>
     */
    private function category(string $key, string $title, ?string $ability, callable $entries, ?callable $stored = null): array
    {
        $category = [
            'key' => $key,
            'title' => $title,
            ...SubjectAccessTexts::for($key),
        ];
        // erhöhter Schutz: Ein Zugriff zählt erst mit Angaben, darum hier still und unten mit Eintrag (Auflage 1359)
        $elevated = in_array($ability, self::ELEVATED, true);
        if ($ability !== null && ! ($elevated ? $this->has($ability) : $this->can($ability))) {
            return $category + ['status' => 'omitted', 'status_label' => self::OMITTED_NOTE, 'entries' => []];
        }
        if ($this->counting && (in_array($ability, self::COUNT_WITHHELD, true) || in_array($key, self::COUNT_WITHHELD_KEYS, true))) {
            return $category + ['status' => 'protected', 'entries' => []];
        }
        $data = array_values(array_filter($entries(), fn (array $entry): bool => $entry !== []));
        if ($this->counting) {
            return $category + ['status' => $data === [] ? 'empty' : 'data', 'entries' => $data];
        }
        if ($elevated && $data !== []) {
            $this->can($ability);   // bricht ab, wenn sich der Zugriff nicht festhalten lässt
        }
        // Angaben fehlen erst, wenn auch die Quelltabelle leer ist, nicht schon die gefilterten Einträge
        $missing = $data === [] && ($stored === null || ! $stored());
        if ($missing && $this->student?->not_entering_at !== null && in_array($key, self::DELETED_ON_NOT_ENTERING, true)) {
            // «nicht eintretend» löscht sofort (U31): genauer als die Löschfrist (Auflage 955)
            $on = CarbonImmutable::instance($this->student->not_entering_at)->setTimezone(RetentionDates::TIMEZONE);

            return $category + ['status' => 'deleted', 'status_label' => 'Gelöscht am '.$on->format('d.m.Y').' (Kind tritt nicht in die Sekundarschule ein).',
                'deleted_on' => $on->toDateString(), 'deleted_reason' => 'not_entering', 'entries' => []];
        }
        $due = $missing ? $this->retentionDeletedOn($key) : null;
        if ($due !== null) {
            // Löschfrist abgelaufen, Kategorie aktiv, keine Sperre, Lösch-Job seither gelaufen (Auflage 955, #260)
            $this->retentionDeleted = true;

            return $category + ['status' => 'deleted', 'status_label' => 'Keine Angaben. Allfällige Angaben wurden am '.$due->format('d.m.Y').' nach Ablauf der Löschfrist gelöscht.',
                'deleted_on' => $due->toDateString(), 'deleted_reason' => 'retention', 'entries' => []];
        }

        return $category + ($data === []
            ? ['status' => 'empty', 'status_label' => 'Keine Angaben.', 'entries' => []]
            : ['status' => 'data', 'status_label' => 'Angaben vorhanden.', 'entries' => $data]) + $this->retentionNote($key, $data !== []);
    }

    /**
     * Abgelaufene Löschfrist trotz gespeicherter Angaben und Anteil der Rückseite (#272, Auflage 1003). Zur Rückseite nur mit
     * K4-Recht: Sonst verriete schon das Fehlen des Hinweises, dass es noch Angaben dazu gibt.
     *
     * @return array<string, string> leer, wenn es nichts zu sagen gibt
     */
    private function retentionNote(string $key, bool $data): array
    {
        $note = $data ? $this->deferred($key) : [];
        $due = $this->guardianSubject || ! in_array($key, self::SPECIAL_NEEDS_SHARE, true) || ! $this->can('transition_students.read_special_needs')
            ? null : $this->dueOf('special_needs');
        if ($due === null) {
            return $note;
        }
        if ($this->specialNeedsShareLeft($key)) {
            $remote = $key === 'signatures' && Holds::remotePending($this->student()->id, SignatureRequest::KIND_SPECIAL_NEEDS);
            $share = self::deferredNote($due, $remote ? 'signature_service' : 'pending', 'Beilage «Fördermassnahmen»: ');
        } elseif ($this->retentionRanSince($due)) {
            $this->retentionDeleted = true;
            // Signierte Dokumente können schon früher gelöscht sein; das Datum ist die Fälligkeit
            $share = ['retention_note' => 'Allfällige Angaben zur Beilage «Fördermassnahmen» wurden gelöscht (Löschfrist bis '.$due->format('d.m.Y').').', 'partially_deleted_on' => $due->toDateString()];
        } else {
            return $note;
        }

        return ['retention_note' => trim(($note['retention_note'] ?? '').' '.$share['retention_note'])] + $note + $share;
    }

    /** @return array<string, string> */
    private function deferred(string $key): array
    {
        $due = $this->dueOf($key);
        if ($due === null) {
            return [];
        }
        $id = $this->student()->id;
        $placement = $this->has('placement_decisions.read_sensitive');
        // Stammdaten nach Ablauf der Frist hält nur ein Verfahren oder der Signaturdienst zurück: den Hinweis sieht nur, wer die Zuteilung sieht
        if ($key === 'master' && ! $placement) {
            return [];
        }
        // Aufträge der Rückseite haben eine eigene Frist; bei Erziehungsberechtigten zählen nur die eigenen Aufträge
        $requests = SignatureRequest::query()->where('transition_student_id', $id)
            ->when($key !== 'master' || ! $this->can('transition_students.read_special_needs'), fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))
            ->when($this->guardianSubject, fn ($q) => $q->whereIn('id', SignatureSignee::query()->where('transition_guardian_id', $this->guardianId)->select('signature_request_id')));
        if ($key === 'signatures' && ! (clone $requests)->exists()) {
            return [];
        }
        // die Sperre wegen Stufe 3 oder Rekurs nur nennen, wer die Zuteilung sieht, und nie in der Auskunft über Erziehungsberechtigte
        // (Angaben des Kindes, U63); sonst neutral wie ohne Sperre
        $reason = match (true) {
            ($this->retentionOf($key)[1] ?? false) && $placement && ! $this->guardianSubject && $this->appealHeld() => 'appeal',
            in_array($key, ['signatures', 'master'], true) && $placement
                && $requests->whereNotNull('provider_document_id')->whereNull('remote_deleted_at')->exists() => 'signature_service',
            default => 'pending',
        };

        return self::deferredNote($due, $reason);
    }

    /**
     * @param  'appeal'|'signature_service'|'pending'  $reason
     * @return array<string, string>
     */
    private static function deferredNote(CarbonImmutable $due, string $reason, string $prefix = ''): array
    {
        $why = match ($reason) {
            'appeal' => 'Die Löschung ist zurückgestellt, solange ein Verfahren (Stufe 3 oder Rekurs) hängig ist oder die Rekursfrist läuft.',
            'signature_service' => 'Die Löschung ist zurückgestellt, bis das Dokument beim Signaturdienst gelöscht ist.',
            'pending' => 'Die Löschung steht noch aus.',
        };

        return ['retention_note' => $prefix.'Löschfrist am '.$due->format('d.m.Y').' abgelaufen. '.$why, 'deferred_since' => $due->toDateString(), 'deferred_reason' => $reason];
    }

    /** Sind in dieser Kategorie noch Angaben zur Rückseite gespeichert? */
    private function specialNeedsShareLeft(string $key): bool
    {
        $id = $this->student()->id;
        $requests = SignatureRequest::query()->where('transition_student_id', $id)->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS);

        return match ($key) {
            'signatures' => $requests->exists(),
            'signed_documents' => SignedDocument::query()->whereIn('signature_request_id', $requests->select('id'))->exists()
                || SignedOriginal::query()->where('transition_student_id', $id)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists(),
            'onsite_signatures' => OnsiteSignature::query()->where('transition_student_id', $id)->where('document', OnsiteSignature::SPECIAL_NEEDS_DOCUMENT)->exists(),
            default => PaperScan::query()->where('transition_student_id', $id)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists(),
        };
    }

    /**
     * Fälligkeit der Löschfrist, wenn die Kategorie als gelöscht gilt (Auflage 955, #260): Frist für die Einschulung des
     * Kindes abgelaufen (Stichtag C = Beginn des Sek-Schuljahrs, RetentionDates), Kategorie im Lösch-Job aktiv und keine
     * Rekurs-Sperre mehr (Holds, wie im Job), seither mindestens ein Lauf des Jobs. Sonst null («Keine Angaben»).
     * Datum = Fälligkeit, nicht der Lauf: der
     * Job schreibt kein Datum je Kind (Auflage 900, Nachweis nur je Einschulung und Kategorie); er läuft täglich um
     * 03:35, Fristen enden um 00:00 – ohne Sperre also am selben Tag.
     */
    private function retentionDeletedOn(string $key): ?CarbonImmutable
    {
        if (! isset(self::RETENTION_OF[$key]) || ($this->guardianSubject && ! in_array($key, self::RETENTION_FOR_GUARDIAN, true))) {
            return null;
        }
        $due = $this->dueOf($key);
        if ($due === null || (self::RETENTION_OF[$key][1] && $this->appealHeld())) {
            return null;
        }

        return $this->retentionRanSince($due) ? $due : null;
    }

    /** Fälligkeit der Kategorie der Auskunft, wenn abgelaufen und im Lösch-Job aktiv. */
    private function dueOf(string $key): ?CarbonImmutable
    {
        $retention = $this->retentionOf($key)[0] ?? null;
        if ($this->student === null || $retention === null) {
            return null;
        }
        if (! array_key_exists($retention, $this->dueCache)) {
            $this->dueCache[$retention] = $this->retentionDue($retention);
        }

        return $this->dueCache[$retention];
    }

    /** @return array{0: string, 1: bool}|null */
    private function retentionOf(string $key): ?array
    {
        return self::RETENTION_OF[$key] ?? self::DEFERRED_ONLY[$key] ?? null;
    }

    private function appealHeld(): bool
    {
        return $this->appealHeld ??= Holds::appealPending($this->student()->id, CarbonImmutable::now());
    }

    /**
     * Mindestens ein Lauf des Lösch-Jobs seit der Fälligkeit im Sicherheitsprotokoll (retention.run, nur mit
     * Ausführung, nicht bei der Vorschau). Ohne Lauf (Job aus, Ausfall) sind die Angaben nicht gelöscht, nur leer.
     */
    private function retentionRanSince(CarbonImmutable $due): bool
    {
        $since = $due->utc()->toDateTimeString();

        return $this->runCache[$since] ??= DB::table(SecurityLog::table())->where('action', 'retention.run')
            ->where('organization_id', strtolower(Organization::id()))->where('occurred_at', '>=', $since)->exists();
    }

    /** Fälligkeit der Kategorie des Lösch-Jobs, wenn abgelaufen und aktiv; sonst null. */
    private function retentionDue(string $retention): ?CarbonImmutable
    {
        if (! RetentionCatalog::active($retention)) {
            return null;
        }
        // auch eine soft-gelöschte Einschulung (der Job erfasst sie, Auflage 913)
        $round = TransitionRound::query()->withTrashed()->find($this->student()->transition_round_id);
        if (! $round instanceof TransitionRound) {
            return null;
        }
        $due = match ($retention) {
            'personal', 'child' => RetentionDates::personalDue($round),
            'special_needs' => RetentionDates::specialNeedsDue($round),
            'round_work', 'wishes', 'second_talk_requests' => RetentionDates::roundDue($round),
            'signature_proof' => RetentionDates::signatureProofDue($round),
            default => null,
        };

        return $due !== null && CarbonImmutable::now()->gte($due) ? $due->setTimezone(RetentionDates::TIMEZONE) : null;
    }

    /**
     * Kopie vormerken (nur mit Option «Kopien beilegen»): sprechender Dateiname ohne Namen, Geschäftsnummer und IDs
     * (Auflage 1010), z. B. «Kopien/scan-formular-2026-11-03.pdf»; gleiche Namen erhalten «-2», «-3». Leseprotokoll wie
     * beim Ansehen (Rückseite K4, sonst Zuteilung). Rechte prüft die Kategorie bzw. der Filter der Abfrage (Auflage 1006).
     *
     * @param  'scan'|'signed'|'original'  $type
     */
    private function addCopy(string $type, string $id, string $base, mixed $date, bool $special, bool $socialSecurityNumber = false): ?string
    {
        // das Formular zeigt Nationalität und Erstsprache (1357)
        if (! $this->copies || (str_ends_with($base, '-formular') && ! $this->can('transition_students.read_protected'))) {
            return null;
        }
        // altes Formular: dieselbe Regel wie für die AHV-Nummer selbst (#446, Auflage 1350)
        if ($socialSecurityNumber) {
            if (! $this->can(PaperScans::SOCIAL_SECURITY_NUMBER)) {
                $this->oldFormOmitted = true;

                return self::COPY_SOCIAL_SECURITY_NUMBER;
            }
            $this->reads['ahv'] = true;
        }
        $stem = $base.($date instanceof DateTimeInterface ? '-'.Carbon::instance($date)->setTimezone('Europe/Zurich')->format('Y-m-d') : '');
        $name = $stem.'.pdf';
        for ($n = 2; isset($this->copyNames[$name]); $n++) {
            $name = $stem.'-'.$n.'.pdf';
        }
        $this->copyNames[$name] = true;
        $path = self::COPIES_FOLDER.'/'.$name;
        $this->copyList[] = ['type' => $type, 'id' => $id, 'path' => $path];
        $this->reads[$special ? 'special_needs' : 'placement'] = true;

        return $path;
    }

    /**
     * Felder ohne leere Werte.
     *
     * @param  array<string, string|null>  $values
     * @return list<array{label: string, value: string}>
     */
    private function fields(array $values): array
    {
        $fields = [];
        foreach ($values as $label => $value) {
            if ($value !== null && $value !== '') {
                $fields[] = ['label' => (string) $label, 'value' => $value];
            }
        }

        return $fields;
    }

    /**
     * @param  list<list<array{label: string, value: string}>>  $entries
     * @return list<list<array{label: string, value: string}>>
     */
    private function nonEmpty(array $entries): array
    {
        return array_values(array_filter($entries, fn (array $entry): bool => $entry !== []));
    }

    /**
     * Zusatzangaben mit Beschriftung aus ImportFields; Notfallkontakte sind Angaben Dritter: nur «erfasst».
     *
     * @param  array<array-key, mixed>  $values
     * @return list<array{label: string, value: string}>
     */
    private function detailFields(array $values, bool $special = false, string $prefix = ''): array
    {
        $fields = [];
        $known = ImportFields::all();
        foreach ($values as $key => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }
            $name = $prefix.$key;
            $label = $name === 'bista_school_type' ? 'Schulart (Code der Bildungsstatistik)' : (isset($known[$name]) ? $known[$name]['label'] : match ((string) $key) {
                'nationality_text' => 'Nationalität (Text)',
                'first_language_text' => 'Erstsprache (Text)',
                'isr_text' => 'Integrierte Sonderschulung (Text)',
                default => 'Weitere Angabe',
            });
            $third = str_starts_with((string) $key, 'emergency');
            $isFree = in_array((string) $key, ['remarks', 'complaints', 'note'], true);
            $fields[] = ['label' => $label, 'value' => $third ? self::RECORDED.' (Angaben Dritter, vor Übergabe prüfen)' : ($isFree || $special && $this->isFreeTextKey((string) $key) ? ($this->free($value) ?? '') : $value)];
        }

        return array_values(array_filter($fields, fn (array $f): bool => $f['value'] !== ''));
    }

    private function isFreeTextKey(string $key): bool
    {
        return str_contains($key, 'remark') || str_contains($key, 'note');
    }

    /**
     * Erziehungsberechtigte aus Sicht der gesuchstellenden Person (Auflage 950).
     *
     * @return list<array{label: string, value: string}>
     */
    private function guardianEntry(TransitionGuardian $g): array
    {
        $label = $this->guardianLabel($g->position);
        if ($this->isOtherGuardian($g->position)) {
            return $this->fields(['Person' => $label, 'Angaben' => self::RECORDED]);
        }
        $contacts = $this->requester === self::REQUESTER_STUDENT;

        return [
            ...$this->fields([
                'Person' => $label,
                'Erziehungsberechtigt' => $g->authority->label(),
                'Beziehung zum Kind' => $g->relationship_type->label(),
                'Name' => $g->last_name,
                'Vorname' => $g->first_name,
                'E-Mail' => $contacts ? ($g->email !== null ? self::RECORDED : null) : $g->email,
                'Telefon mobil' => $contacts ? ($g->mobile_phone !== null ? self::RECORDED : null) : $g->mobile_phone,
            ]),
            ...($contacts ? ($g->details !== null && $g->details !== [] ? $this->fields(['Weitere Angaben' => self::RECORDED]) : []) : $this->detailFields($g->details ?? [], false, 'guardian'.$g->position.'_')),
        ];
    }

    /**
     * Kopie für die Liste der Primarschule (#1031, Auflage 2706): eine Person sieht nur ihre eigenen Angaben, und nur wenn auf ihrem Platz
     * noch dieselbe Person steht; bei Schutz der Kontaktangaben fehlen die des Kindes im Gesuch einer erziehungsberechtigten Person (2214).
     *
     * @return list<array{label: string, value: string}>
     */
    private function deliveredEntry(DeliveredStudent $delivered, TransitionStudent $s): array
    {
        $values = DeliveredState::visible($delivered, ! $this->isStudentRequest() && ContactProtection::applies($s));
        $entry = $this->fields([
            'Name' => $values['family_name'] ?? null, 'Vorname' => $values['given_name'] ?? null, 'Klasse' => $values['class'] ?? null, 'Schulhaus' => $values['school'] ?? null,
            'Geschlecht' => match ($values['gender'] ?? null) {
                'female' => 'weiblich', 'male' => 'männlich', 'diverse' => 'divers', default => null
            },
        ]);
        array_push($entry, ...$this->detailFields(array_filter($values, fn (string $key): bool => preg_match('/^(guardian|family_name$|given_name$|class$|school$|gender$)/', $key) !== 1, ARRAY_FILTER_USE_KEY)));
        $own = $this->isStudentRequest() ? null : $s->guardians->first(fn (TransitionGuardian $g): bool => ! $this->isOtherGuardian($g->position));
        $place = $own === null ? null : self::deliveredPlace($own, $values);
        foreach ([1, 2] as $position) {
            if (DeliveredState::guardianName($values, $position) === '') {
                continue;
            }
            array_push($entry, ...($position === $place ? $this->deliveredGuardian($position, $values) : $this->fields([($own === null ? $this->guardianLabel($position) : 'Weitere gelieferte erziehungsberechtigte Person') => self::RECORDED])));
        }

        return $entry;
    }

    /**
     * Geschützte Angaben im gelieferten Stand, in der Kategorie mit demselben Recht (#1031, Auflage 2732).
     *
     * @return list<list<array{label: string, value: string}>>
     */
    private function deliveredSecret(TransitionStudent $s, string $group): array
    {
        $entries = [];
        foreach (DeliveredStudent::query()->where('transition_student_id', $s->id)->whereNotNull('protected_payload')->get() as $delivered) {
            $values = DeliveredState::secret($delivered, [$group], ! $this->isStudentRequest() && ContactProtection::applies($s));
            foreach (['isr', 'no_pork', 'food_allergies'] as $key) {
                $values[$key] = match ($values[$key] ?? null) {
                    'yes' => 'ja', 'no' => 'nein', default => $values[$key] ?? null,
                };
            }
            $values = ['nationality_text' => $values['nationality_code_text'] ?? null, 'first_language_text' => $values['first_language_code_text'] ?? null] + array_diff_key($values, ['nationality_code_text' => true, 'first_language_code_text' => true]);
            $entries[] = array_map(fn (array $field): array => ['label' => 'Gelieferter Stand der Primarschule: '.$field['label'], 'value' => $field['value']], $this->detailFields($values, true));
        }

        return $this->nonEmpty($entries);
    }

    /**
     * Platz dieser Person im gelieferten Stand, nach Name: Plätze und Namen kann die Sekundarschule inzwischen geändert haben.
     *
     * @param  array<string, string|null>  $values
     */
    private static function deliveredPlace(TransitionGuardian $g, array $values): ?int
    {
        $name = NameKey::normalize($g->last_name.$g->first_name);
        foreach ([1, 2] as $position) {
            if ($name !== '' && DeliveredState::guardianName($values, $position) === $name) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Eigene Angaben der Person; unter anderem Namen geliefert: ein Hinweis statt «Keine Angaben» (Auflage 2706).
     *
     * @param  array<string, string|null>  $values
     * @return list<array{label: string, value: string}>
     */
    private function deliveredPerson(TransitionGuardian $g, array $values): array
    {
        $place = self::deliveredPlace($g, $values);
        if ($place !== null) {
            return $this->deliveredGuardian($place, $values);
        }

        return DeliveredState::guardianName($values, 1).DeliveredState::guardianName($values, 2) === '' ? []
            : $this->fields(['Hinweis' => 'Unter diesem Namen ist keine Person geliefert. Die Lieferung nennt eine oder mehrere Personen mit anderem Namen.']);
    }

    /**
     * @param  array<string, string|null>  $values
     * @return list<array{label: string, value: string}>
     */
    private function deliveredGuardian(int $position, array $values): array
    {
        $prefix = "guardian{$position}_";
        $own = array_filter($values, fn (string $key): bool => str_starts_with($key, $prefix), ARRAY_FILTER_USE_KEY);
        $own[$prefix.'relationship'] = RelationshipType::tryFrom($own[$prefix.'relationship'] ?? '')?->label();

        return $this->detailFields($own);
    }

    private static function yesNo(?bool $value): ?string
    {
        return $value === null ? null : ($value ? 'Ja' : 'Nein');
    }

    /** @return list<array{label: string, value: string}> */
    private function accessFields(ParentAccess $a): array
    {
        return $this->fields([
            'Vermerk «kein Elternzugang» seit' => self::date($a->no_access_at),
            'E-Mail-Adresse bestätigt am' => self::date($a->email_confirmed_at),
            'Eingeladen am' => self::date($a->invited_at),
            'Link versendet am' => self::date($a->link_sent_at),
            'Über die Klassenzuteilung benachrichtigt am' => self::date($a->class_announced_at),
            'Datum des Standortgesprächs per E-Mail mitgeteilt am' => self::date($a->talk_mail_at),
            'Mitgeteiltes Datum des Standortgesprächs' => self::date($a->talk_mail_for),
            'Code ausgestellt am' => self::date($a->code_issued_at),
            'Link gilt bis' => self::date($a->link_expires_at),
            'Brief mit Code gilt bis' => self::date($a->code_expires_at),
            'Code zuletzt durch die Verwaltung ausgestellt am' => self::date($a->code_issued_by_office_at),
            'Anmeldung ohne Brief seit' => self::date($a->login_mode_confirmed_at),
            'Von der Verwaltung auf Brief zurückgestellt am' => self::date($a->login_mode_reset_at),
            'Zuletzt benutzt am' => self::dateTime($a->last_used_at),
            'Anmeldungen mit dem geltenden Zugang (höchstens 30 Tage, ohne frühere Zugänge)' => implode(', ', array_map(self::dateTime(...), GuestAccesses::logins($a))) ?: null,
            'Gesperrt am' => self::date($a->locked_at),
            'Widerrufen am' => self::date($a->revoked_at),
            'Personalien bestätigt am' => self::date($a->personal_data_confirmed_at),
            'Einzelne Bereiche geprüft' => ($a->confirmed_areas ?? []) === [] ? null : implode(', ', array_intersect_key(DetailFields::AREAS, $a->confirmed_areas)),
            'Name und E-Mail-Adresse für die andere Person freigegeben am' => self::date($a->contact_shared_at),
            // Angaben der eingeladenen Person gehören ihr und fehlen hier (#846, Auflage 2220)
            'Einladungen einer zweiten Person' => self::invitations($a),
        ]);
    }

    private static function invitations(ParentAccess $a): ?string
    {
        $labels = [ParentPersonInvitation::OPEN => 'offen', ParentPersonInvitation::SUBMITTED => 'Angaben eingereicht', ParentPersonInvitation::WITHDRAWN => 'zurückgezogen', ParentPersonInvitation::EXPIRED => 'abgelaufen'];
        $rows = ParentPersonInvitation::query()->where('parent_access_id', $a->id)->orderBy('created_at')->get()
            ->map(fn (ParentPersonInvitation $i): string => self::date($i->created_at).' ('.($labels[$i->status] ?? $i->status).')')->all();

        return $rows === [] ? null : implode(', ', $rows);
    }

    /**
     * Meldungen der Eltern (Auflagen 738, 950): Werte nur zum Kind und zur eigenen Person; Angaben zur zweiten Person
     * («Zugeordnete erziehungsberechtigte Person» = transition_guardian_id, die betroffene Person, nicht die meldende)
     * nur Feld, Stand und Datum.
     *
     * @param  array<int, ParentReportItem>  $items
     * @return list<list<array{label: string, value: string}>>
     */
    private function reports(array $items, ?TransitionGuardian $self): array
    {
        $entries = [];
        $invited = false;
        foreach ($items as $item) {
            $position = $item->guardian?->position;
            if ($self === null && $this->isOtherGuardian($position)) {
                $entries[] = $this->fields(['Zugeordnete erziehungsberechtigte Person' => $this->guardianLabel($position), 'Meldung' => self::RECORDED]);

                continue;
            }
            // Gesuch des Kindes (Auflage 956): Meldungen zu einem Elternteil nur «erfasst», zum Kind mit Wert
            if ($self === null && $this->isStudentRequest() && $item->target !== ParentReports::STUDENT) {
                $entries[] = $this->fields([
                    'Zugeordnete erziehungsberechtigte Person' => $this->guardianLabel($position),
                    'Betrifft' => ParentReports::TARGET_LABELS[$item->target] ?? $item->target,
                    'Meldung' => self::RECORDED,
                ]);

                continue;
            }
            // von der eingeladenen Person selbst gemeldet: ihre Angaben, auch nicht welche (#846, Auflage 2221)
            if ($item->target === ParentReports::SECOND_GUARDIAN && $item->parent_access_id === null) {
                if (! $invited) {
                    $entries[] = $this->fields(['Betrifft' => ParentReports::TARGET_LABELS[$item->target], 'Meldung' => self::RECORDED, 'Gemeldet am' => self::date($item->created_at)]);
                    $invited = true;
                }

                continue;
            }
            // Auskunft über die Person: Meldungen zum Kind bzw. zu einer zweiten Person ohne Wert (U63)
            $withValue = $self === null
                ? $item->target === ParentReports::STUDENT || $item->target === ParentReports::GUARDIAN
                : $item->target === ParentReports::GUARDIAN;
            $entries[] = $this->fields([
                'Zugeordnete erziehungsberechtigte Person' => $self === null ? $this->guardianLabel($position) : null,
                'Betrifft' => ParentReports::TARGET_LABELS[$item->target] ?? $item->target,
                'Feld' => ParentReports::fields($item->target)[$item->field] ?? $item->field,
                // AHV-Nummer, Herkunft und Sprache haben eigene Rechte: hier nur «erfasst» (Auflage 2215)
                'Gemeldeter Wert' => match (true) {
                    ! $withValue || $item->new_value === null => null,
                    DetailFields::rights($item->target, $item->field) !== null => self::RECORDED,
                    default => ParentReports::display($item, $item->new_value),
                },
                'Stand' => match ($item->status) {
                    ParentReportItem::OPEN => 'offen', ParentReportItem::ACCEPTED => 'übernommen', ParentReportItem::REJECTED => 'abgelehnt', default => $item->status,
                },
                'Gemeldet am' => self::date($item->created_at),
                'Entschieden am' => self::date($item->decided_at),
            ]);
        }

        return $entries;
    }

    /** @return list<list<array{label: string, value: string}>> */
    private function parentMail(): array
    {
        return array_values(ParentMailRequest::query()->where('transition_student_id', $this->student()->id)->get()
            ->map(fn (ParentMailRequest $r): array => $this->fields([
                'Dokument' => match ($r->document) {
                    'ze1' => 'Zuteilungsentscheid 1', 'ze2' => 'Zuteilungsentscheid 2', default => $r->document,
                },
                'Gewünscht am' => self::date($r->requested_at),
                'Zuletzt gesendet am' => self::date($r->last_sent_at),
            ]))->all());
    }

    /**
     * Unbestätigte Eingabe der gesuchstellenden Person; Gesuche mit denselben Regeln wie {@see wishes()}: nie der Name des anderen Kindes.
     *
     * @return list<array{label: string, value: string}>
     */
    private function pendingFields(ParentPendingSubmission $pending): array
    {
        $base = ['Eingabe' => PendingSubmissions::LABELS[$pending->kind]];
        $received = ['Eingegangen am' => self::date($pending->received_at)];
        if (! in_array($pending->kind, PendingSubmissions::WISHES, true)) {
            return $this->fields($base + ['Inhalt' => implode('; ', PendingInbox::lines($pending))] + $received);
        }
        $kind = WishKind::tryFrom($pending->subject);
        $wish = ParentWishes::filled($pending->kind === ParentPendingSubmission::WISH ? $pending->payload : []);
        $child = $kind?->needsStudent() === true;

        return $this->fields($base + [
            'Art' => $kind?->label() ?? $pending->subject,
            'Sek-Schulhaus' => $wish->house?->name,
            'Kind' => $child ? 'ein anderes Kind' : null,
            'Lehrperson' => $wish->teacher_name,
            'Grund des Gesuchs' => WishReason::tryFrom((string) $wish->reason_code)?->label(),
            'Hinweis zum Grund' => match (true) {
                $wish->reason_note === null => null,
                $child => 'Hinweis vorhanden, vor der Übergabe prüfen',
                default => $this->free($wish->reason_note),
            },
        ] + $received);
    }

    /**
     * Wünsche (Auflage 938): andere Kinder «ein anderes Kind», Nennungen in Wünschen anderer Eltern nur als Anzahl. Ein
     * Gesuch der anderen Person oder aus einer E-Mail nur als Hinweis ohne Inhalt (#746, Auflage 1999).
     *
     * @return list<list<array{label: string, value: string}>>
     */
    private function wishes(): array
    {
        $positions = $this->student()->guardians()->pluck('position', 'id');
        $entries = array_values(PlacementWish::query()->with('house:id,name')->where('transition_student_id', $this->student()->id)->orderBy('created_at')->get()
            ->map(fn (PlacementWish $w): array => $this->isWishOfOther($w, $positions->get((string) $w->submitted_by_guardian_id)) ? $this->fields([
                'Hinweis' => 'Weiteres Gesuch vorhanden, vor der Übergabe prüfen',
            ]) : $this->fields([
                'Art' => WishKind::tryFrom($w->kind)?->label() ?? $w->kind,
                'Sek-Schulhaus' => $w->house?->name,
                'Kind' => $w->target_student_id !== null || $w->isUnassigned() ? 'ein anderes Kind' : null,
                'Lehrperson' => $w->teacher_name,
                'Wunsch (Text)' => $this->free($w->content),
                'Grund des Gesuchs' => WishReason::tryFrom((string) $w->reason_code)?->label(),
                // bei «mit Kind» kann der Hinweis den Namen des anderen Kindes enthalten (#746, Auflage 2079)
                'Hinweis zum Grund' => match (true) {
                    $w->reason_note === null => null,
                    WishKind::tryFrom($w->kind)?->needsStudent() === true => 'Hinweis vorhanden, vor der Übergabe prüfen',
                    default => $this->free($w->reason_note),
                },
                'Erhalten am' => self::date($w->received_on),
                'Erfasst durch' => match ($w->source) {
                    PlacementWish::SOURCE_CLASS_TEACHER => 'Klassenlehrperson',
                    PlacementWish::SOURCE_PARENT => 'Eltern im Elternzugang',
                    default => 'Verwaltung Sek',
                },
                'Ergebnis' => WishOutcome::tryFrom((string) $w->outcome)?->label(),
                'Grund' => $this->free($w->outcome_reason),
            ]))->all());
        // Wünsche fremder Kinder bleiben für die Schulleitung unsichtbar, auch als Zahl (#439, Auflage 1558)
        $sight = HouseScope::sight($this->user, 'placement_wishes.write');
        $mentions = PlacementWish::query()->where('target_student_id', $this->student()->id)
            ->when($sight->limited(), fn ($q) => $q->whereIn('transition_student_id', $sight->idsIn($this->student()->transition_round_id)))->count();
        if ($sight->limited()) {
            $entries[] = $this->fields(['Nennungen durch andere Schulhäuser' => 'nicht geprüft; darüber gibt die Verwaltung der Sekundarschule Auskunft']);
        }
        if ($mentions > 0) {
            $entries[] = $this->fields(['In Wünschen anderer Eltern genannt' => $mentions === 1 ? '1 Mal (ohne Angaben zu den anderen Kindern)' : $mentions.' Mal (ohne Angaben zu den anderen Kindern)']);
        }

        return $entries;
    }

    /**
     * Empfänger ausserhalb der Registry (Auflage 943), ohne interne Kennungen.
     *
     * @return list<string>
     */
    private function recipients(): array
    {
        $s = $this->student();
        $k4 = $this->can('transition_students.read_special_needs');
        $list = [];
        $deepsign = SignatureRequest::query()->where('transition_student_id', $s->id)->whereNotNull('sent_at')
            ->when(! $k4, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))->exists();
        if ($deepsign) {
            $list[] = 'Deepsign (digitale Unterschrift): Dokumente zur Unterschrift; nach dem Abholen dort gelöscht.';
        }
        if (EscolaTransfer::query()->where('transition_student_id', $s->id)->where('dry_run', false)->where('status', 'succeeded')->exists()) {
            $list[] = 'Escola (Dossier der Sekundarschule): signierte Dokumente.';
        }
        if ($s->learner_id !== null) {
            $list[] = 'connect (Plattform der Schule): Meldungen zur Schullaufbahn, nur Kennungen ohne Namen.';
        }
        if ($s->not_entering_at === null && SecondaryClassAssignment::query()->where('transition_student_id', $s->id)->exists()) {
            $list[] = 'CMI bzw. Escola (Importdateien der Administration): Personalien mit Einteilung, sobald die Klasseneinteilung abgeschlossen und die Datei heruntergeladen ist.';
        }
        if (ParentMailRequest::query()->where('transition_student_id', $s->id)->whereNotNull('last_sent_at')->exists()) {
            $list[] = 'Erziehungsberechtigte: PDF des Zuteilungsentscheids per E-Mail (mit Passwort).';
        }
        // «sofern»: Das Versandprotokoll hat bewusst keinen Bezug zum Kind (Auflage 1919)
        if (SecondTalkPlan::query()->where('transition_student_id', $s->id)->whereNotNull('notified_at')->exists()) {
            $list[] = 'Lehrperson der Sekundarschule, Klassenlehrpersonen und, sofern erfasst, Schulleitung der Primarschule: Mitteilung zum Zweitgespräch (ohne Link).';
        }
        if (BoardHearing::query()->where('transition_student_id', $s->id)->whereNotNull('notified_at')->exists()) {
            $list[] = 'Lehrperson der Sekundarschule bzw. Schulleitung: Mitteilung zur Anhörung (ohne Link).';
        }

        return $list === [] ? ['Keine Stellen ausserhalb der Registry.'] : $list;
    }

    /** @return list<array{label: string, value: string}> */
    private function signeeFields(SignatureSignee $signee): array
    {
        $role = self::SIGNEE_ROLES[$signee->role] ?? $signee->role;
        if ($signee->role === 'guardian' && $signee->transition_guardian_id !== null) {
            $position = TransitionGuardian::query()->whereKey($signee->transition_guardian_id)->value('position');
            if ($this->isOtherGuardian(is_numeric($position) ? (int) $position : null)) {
                return $this->fields(['Andere erziehungsberechtigte Person' => self::RECORDED]);
            }
            $role = $this->guardianLabel(is_numeric($position) ? (int) $position : null);
        }

        return $this->fields([
            $role.': unterschrieben am' => self::dateTime($signee->signed_at),
            $role.': abgelehnt am' => self::dateTime($signee->declined_at),
        ]);
    }

    private function signerLabel(string $role): string
    {
        return match ($role) {
            'guardian_1' => $this->guardianLabel(1),
            'guardian_2' => $this->guardianLabel(2),
            'teacher' => 'Klassenlehrperson',
            'secondary_teacher' => 'Lehrperson der Sekundarschule',
            'school_head' => 'Schulleitung',
            default => $role,
        };
    }

    private function isOtherGuardianRole(string $role): bool
    {
        return in_array($role, ['guardian_1', 'guardian_2'], true) && $this->isOtherGuardian((int) substr($role, -1));
    }

    /** Steht bei zwei Personen immer gleich da, egal wer unterschrieben hat (#831, Auflage 2245) */
    private const GUARDIAN_SIGNATURES = 'Unterschriften der erziehungsberechtigten Personen';

    private ?bool $neutralSignatures = null;

    /** Auch wenn die Anwesenheit schon gelöscht ist: Sonst verraten die Unterschriften, wer am Gespräch war (#831, Auflage 2245). */
    private function neutralSignatures(): bool
    {
        return $this->neutralSignatures ??= $this->student()->guardians()->count() > 1
            || PlacementDecision::query()->where('transition_student_id', $this->student()->id)->whereNotNull('guardians_present')->exists();
    }

    /** Wer unterschrieben hat, war am Gespräch: Bei zwei Personen nur die eigene Unterschrift einzeln (#831, Auflage 2245). */
    private function hidesSigner(string $role): bool
    {
        return str_starts_with($role, 'guardian') && $role !== $this->requester && $this->neutralSignatures();
    }

    /**
     * Anwesenheit am Gespräch (#831, Auflage 2245): mit Wert nur für die gesuchstellende Person selbst. Bei der anderen Person und beim
     * Gesuch des Kindes steht für alle gleich nur, dass etwas erfasst ist.
     *
     * @return array<string, string>
     */
    private function attendance(PlacementDecision $decision): array
    {
        $present = Attendance::present($decision);
        if ($present === null) {
            return [];
        }
        $fields = [];
        foreach ([1, 2] as $position) {
            $fields['Anwesenheit am Gespräch: '.$this->guardianLabel($position)] = $this->requester === 'guardian_'.$position
                ? (in_array($position, $present, true) ? 'anwesend' : 'nicht anwesend')
                : self::RECORDED;
        }

        return $fields;
    }

    /** Erziehungsberechtigte Person zu Termin und Verzicht (#1074, Auflage 2740): die andere und im Gesuch des Kindes alle nur als «erfasst». */
    private function personOf(?TransitionGuardian $guardian): ?string
    {
        return match (true) {
            $guardian === null => null,
            $this->isStudentRequest() || $this->isOtherGuardian($guardian->position) => self::RECORDED,
            default => $this->guardianLabel($guardian->position),
        };
    }

    /** Andere erziehungsberechtigte Person als die gesuchstellende (Auflage 950); beim Gesuch des Kindes keine. */
    private function isOtherGuardian(?int $position): bool
    {
        return $position !== null && $this->requester !== self::REQUESTER_STUDENT && $this->requester !== 'guardian_'.$position;
    }

    /** Gesuch der Eltern, das nicht nachweislich die gesuchstellende Person gestellt hat: E-Mail, andere Person, Gesuch des Kindes. */
    private function isWishOfOther(PlacementWish $wish, ?int $position): bool
    {
        return $wish->source === PlacementWish::SOURCE_EMAIL
            || ($wish->source === PlacementWish::SOURCE_PARENT && ($position === null || $this->isStudentRequest() || $this->isOtherGuardian($position)));
    }

    /** Das Kind stellt das Gesuch (Auflage 956): Angaben der Eltern nur «erfasst». */
    private function isStudentRequest(): bool
    {
        return $this->requester === self::REQUESTER_STUDENT;
    }

    private function guardianLabel(?int $position): string
    {
        if ($position === null) {
            return 'Erziehungsberechtigte Person';
        }
        $label = 'Erziehungsberechtigte Person '.$position;

        return $this->requester === 'guardian_'.$position ? $label.' (gesuchstellende Person)' : $label;
    }

    /** Kind der Auskunft (nur bei Kind und erziehungsberechtigter Person, nicht bei #267). */
    private function student(): TransitionStudent
    {
        return $this->student ?? throw new \LogicException('Auskunft ohne Kind.');
    }

    /** Recht ohne Eintrag im Protokoll; ein Recht nur aus der Funktion Schulleitung gilt nur für ihr Schulhaus (#439) */
    private function has(string $ability): bool
    {
        // Angaben der Schullaufbahn gelten für die Person, Massnahmen nur bei bekanntem Schulhaus (H5)
        if ($this->learner !== null && ($this->student === null || str_starts_with($ability, 'career_'))) {
            return HouseScope::hasLearner($this->user, $this->learner, $ability);
        }

        return $this->student !== null ? HouseScope::has($this->user, $this->student, $ability) : AccountRights::has($this->user, $ability);
    }

    private function can(string $ability): bool
    {
        if (! $this->has($ability)) {
            return false;
        }
        if ($this->counting) {
            return true;
        }

        // je Auskunft ein Eintrag; ein fehlendes Recht nennt schon die Auskunft. Erhöhter Schutz: Das Protokoll nennt das Kind (#322)
        return $this->granted[$ability] ??= in_array($ability, self::ELEVATED, true)
            ? AccountRights::grantedOrFail($this->user, $ability, [$this->student()->id])
            : AccountRights::grantedOrFail($this->user, $ability);
    }

    /** Freitext (Auflage 951): ohne Bestätigung nur der Hinweis, dass einer vorhanden ist. */
    private function free(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return $this->freeText ? $text : self::FREE_TEXT_HIDDEN;
    }

    private static function preliminaryLabel(?string $response): ?string
    {
        return match ($response) {
            ParentPreliminaryResponse::AGREED => 'einverstanden',
            ParentPreliminaryResponse::DISCUSS => 'im Gespräch besprechen',
            default => $response,
        };
    }

    private static function schoolYear(TransitionStudent $student): ?string
    {
        $start = $student->round->school_year_start ?? null;

        return is_int($start) ? $start.'/'.($start + 1) : null;
    }

    private static function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone('Europe/Zurich')->format('d.m.Y');
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Datum JJJJ-MM-TT (z. B. verschlüsselt gespeichert) als TT.MM.JJJJ; Unbekanntes unverändert. */
    private static function isoDate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 ? $m[3].'.'.$m[2].'.'.$m[1] : $value;
    }

    private static function dateTime(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? Carbon::instance($value)->setTimezone('Europe/Zurich')->format('d.m.Y H:i') : null;
    }
}
