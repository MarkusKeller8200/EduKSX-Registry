<?php

namespace App\Transition\Form;

use App\Models\PlacementDecision;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureWorkflow;
use App\Support\RegistrySettings;
use App\Transition\Level;
use App\Transition\LevelSubject;
use App\Transition\MeasureType;
use App\Transition\ParentConsent;
use App\Transition\Parents\ContactProtection;
use App\Transition\Process\ConversationMode;
use App\Transition\Process\TalkWaiver;
use App\Transition\Recommendation;
use App\Transition\RelationshipType;
use App\Transition\SchoolModel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Formulare exakt nach Vorlage (U26, U27, #65) als Dienst: Overlay auf die Vorlagen-PDF (OverlayPdf, Layouts in
 * resources/forms), liefert Bytes (für Download und für die digitale Signatur, U18 ff.), nie gespeichert.
 *
 * - Formular der Sekundarschule (Stories F1, F2): Vorderseite der Vorlage (SJ 27/28, ohne Angaben einer Schule), Kopf und Hinweise mit
 *   den Angaben der Schule aus den Einstellungen (Platzhalter, auch für andere Sekundarschulen); die Rückseite «Sonderpädagogische Massnahmen» (K4)
 *   ist ein eigenes Dokument (Auflage 45).
 * - VSA Zuteilungsentscheid 1 und 2: Vektor-PDF aus den VSA-Vorlagen; Anforderungsstufen I/II/III bleiben leer (U9).
 *
 * Dateiname und Metadaten ohne Kindernamen (Auflage 20). Leseprotokoll schreibt der Aufrufer. Jede Seite eines PDFs zu
 * einem Kind trägt den Dokumentcode des Stands (#199, DocumentCodes); die leere Vorlage nicht.
 *
 * Unterschriftsfelder stehen an festen Positionen (Millimeter ab der linken oberen Ecke der A4-Seite) über den Linien
 * der Vorlage, damit sie an einen Signaturdienst übergeben werden können: FORM_SIGNATURES und SPECIAL_NEEDS_SIGNATURES.
 * Die Linien «Klassenlehrperson» und «Eltern» beim Elterngespräch bei Uneinigkeit bleiben für Papier frei.
 * Ohne eigenes Formular der Schule (#124, M6, Entscheid A) unterschreibt Deepsign die VSA-Zuteilungsentscheide als
 * eigene Dokumente (placementDecisionBytes, ZE2 nur bei Nichteinigung, Entscheid 08.12.2026 14:32); deren Felder stehen
 * in den Layouts ze1/ze2 (placementDecisionSignatures).
 * Nicht final: ein Test prüft mit einer Unterklasse, dass der Signaturversand ohne AHV-Nummer erzeugt (Auflage 148).
 *
 * @phpstan-import-type Page from OverlayPdf
 */
class FormPdf
{
    /** @var array<string, array{label: string, page: int, x: int, y: int, width: int, height: int, stage: int}> */
    public const FORM_SIGNATURES = [
        'teacher_ze1' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 1)', 'page' => 1, 'x' => 147, 'y' => 116, 'width' => 38, 'height' => 8, 'stage' => 1],
        'teacher_conversation' => ['label' => 'Klassenlehrperson (Elterngespräch)', 'page' => 1, 'x' => 113, 'y' => 166, 'width' => 76, 'height' => 7, 'stage' => 1],
        'parents_conversation' => ['label' => 'Eltern (Elterngespräch)', 'page' => 1, 'x' => 66, 'y' => 174, 'width' => 123, 'height' => 7, 'stage' => 1],
        'teacher_ze2' => ['label' => 'Klassenlehrperson (Zuteilungsentscheid 2)', 'page' => 1, 'x' => 117, 'y' => 247, 'width' => 62, 'height' => 7, 'stage' => 2],
        'secondary_teacher_ze2' => ['label' => 'Lehrperson(en) Sekundarschule', 'page' => 1, 'x' => 48, 'y' => 222, 'width' => 26, 'height' => 7, 'stage' => 2],
        'school_head_ze2' => ['label' => 'Schulleitung Primarschule', 'page' => 1, 'x' => 113, 'y' => 222, 'width' => 67, 'height' => 7, 'stage' => 2],
        'parents_ze2' => ['label' => 'Eltern (Zuteilungsentscheid 2)', 'page' => 1, 'x' => 130, 'y' => 274, 'width' => 49, 'height' => 7, 'stage' => 2],
    ];

    /** @var array<string, array{label: string, page: int, x: int, y: int, width: int, height: int}> */
    public const SPECIAL_NEEDS_SIGNATURES = [
        'teacher_special_needs' => ['label' => 'Lehrperson(en) 6. Klasse', 'page' => 1, 'x' => 86, 'y' => 172, 'width' => 40, 'height' => 6],
        'parents_completeness' => ['label' => 'Eltern: Vollständigkeit bestätigt', 'page' => 1, 'x' => 86, 'y' => 189, 'width' => 40, 'height' => 7],
        'teacher_remarks' => ['label' => 'Klassenlehrperson (Bemerkungen)', 'page' => 1, 'x' => 137, 'y' => 242, 'width' => 48, 'height' => 7],
        'parents_records_access' => ['label' => 'Eltern: Kenntnisnahme Abklärungsakten', 'page' => 1, 'x' => 144, 'y' => 284, 'width' => 45, 'height' => 7],
    ];

    /** Layout je Dokument (resources/forms/{name}.php). */
    public const LAYOUT_FORM = 'sek-formular';

    public const LAYOUT_SPECIAL_NEEDS = 'sek-rueckseite';

    /** @var array<int, string> */
    public const LAYOUT_PLACEMENT_DECISION = [1 => 'ze1', 2 => 'ze2'];

    /** Elterngespräch beim ZE1 auf dem Korrespondenzweg (#66, U35): Text statt Datum im Formular und im ZE1 */
    public const CORRESPONDENCE = 'auf dem Korrespondenzweg';

    /** Verzicht auf das Elterngespräch (#879) */
    public const WAIVED = 'kein Gespräch gewünscht';

    public function __construct(
        private readonly OverlayPdf $overlay = new OverlayPdf,
        private readonly DocumentCodes $codes = new DocumentCodes,
        private readonly FormsV8 $v8 = new FormsV8,
    ) {}

    /**
     * Formular (ohne Rückseite) als PDF-Bytes. Der Dokumentcode (#199) folgt dem Stand ohne AHV-Nummer und mit allen
     * Personalien, damit dasselbe Blatt unabhängig von den Rechten der druckenden Person denselben Code trägt.
     */
    public function formBytes(TransitionStudent $student, bool $withPersonal = true, bool $withOnsite = true, bool $withProtected = true, bool $withOrigin = true): string
    {
        return $this->overlay->renderPages([$this->formPage($student, $withPersonal, $withOnsite, $withProtected, $withOrigin)]);
    }

    /** @return Page */
    private function formPage(TransitionStudent $student, bool $withPersonal, bool $withOnsite, bool $withProtected, bool $withOrigin, Output $output = Output::Document): array
    {
        $code = $output === Output::Preview ? null : $this->codes->codeFor($student, DocumentCodes::FORM, $this->documentValues($student, DocumentCodes::FORM));

        $values = FormsV8::protect($student, $this->labelled($student, $this->formValues($student, $withPersonal, $withProtected, $withOrigin)));
        // dasselbe Blatt geht an beide Eltern: bei Schutz auch ohne Adresse und Kontakte (#884)
        if (ContactProtection::applies($student)) {
            $values = Arr::except($values, ['address', 'phone', 'mother_email', 'mother_mobile', 'father_email', 'father_mobile']);
        }

        return [OverlayPdf::layout(self::LAYOUT_FORM), $values, $code, $this->marks($student, DocumentCodes::FORM, $withOnsite), ['preview' => $output === Output::Preview]];
    }

    /**
     * Beschriftung der beiden Zeilen für Erziehungsberechtigte nach der erfassten Rolle (#723): Wer nicht Vater ist, steht
     * nicht unter «Vater». Erst beim Drucken, nicht in formValues(): Der Dokumentcode bereits verteilter Blätter bleibt gleich.
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    public function labelled(TransitionStudent $student, array $values): array
    {
        foreach ($this->parents($student) as $slot => $guardian) {
            $type = $guardian->relationship_type;
            if ($type->value === $slot || ! isset($values[$slot])) {
                continue;
            }
            $values[$slot] = trim($guardian->first_name.' '.$guardian->last_name);
            [$values[$slot.'_label'], $suffix] = $type === RelationshipType::Guardian ? ['Erz.-ber. Person:', ''] : [$type->label().':', ' '.$type->label()];
            $values[$slot.'_email_label'] = 'Email'.$suffix.':';
            $values[$slot.'_mobile_label'] = 'Mobile'.$suffix.':';
        }

        return $values;
    }

    /**
     * Blätter zum Unterschreiben mehrerer Kinder in einem PDF (#723): je Kind das Formular der Sekundarschule bzw. ohne
     * eigenes Formular die Zuteilungsentscheide, dieselben Blätter mit denselben Codes wie einzeln gedruckt. Nie die
     * Rückseite (K4): sie braucht einen frischen Code und wird je Kind gedruckt (Auflage 2153).
     *
     * @param  iterable<TransitionStudent>  $students
     * @param  callable(TransitionStudent): bool  $withOnsite
     */
    public function signatureSheets(iterable $students, callable $withOnsite, Output $output = Output::Document): Response
    {
        $pages = [];
        foreach ($students as $student) {
            $onsite = $withOnsite($student);
            if (SchoolModel::schoolFormFor($student)) {
                $pages[] = $this->formPage($student, true, $onsite, true, TransitionFormService::originOpen($student), $output);

                continue;
            }
            array_push($pages, ...$this->placementDecisionPages($student, 1, new FormView(onsite: $onsite, output: $output)));
            if (SignatureWorkflow::separateSecondDecision($student) && $this->decision($student, 2) !== null) {
                array_push($pages, ...$this->placementDecisionPages($student, 2, new FormView(onsite: $onsite, output: $output)));
            }
        }

        return self::download($this->overlay->renderPages($pages), self::fileName('uebertritt-unterschriften-klasse'));
    }

    /**
     * Unterschriften vor Ort (#201) für das PDF; nicht im Stand des Dokumentcodes (der Code bleibt gleich) und nicht im
     * PDF für Deepsign ($withOnsite false).
     *
     * @return list<array{page: int, x: float, y: float, width: float, height: float, image: string|null, text: string|null}>
     */
    private function marks(TransitionStudent $student, string $document, bool $withOnsite): array
    {
        if (! $withOnsite) {
            return [];
        }
        $student->loadMissing(['guardians', 'placementDecisions', 'round']);

        return OnsiteSignatures::marks($student, $document);
    }

    /**
     * Einträge eines Dokuments im massgebenden Stand für den Dokumentcode (#199): Formular ohne AHV-Nummer mit allen
     * Personalien, Rückseite, ZE1 bzw. ZE2.
     *
     * @return array<string, string|bool|null>
     */
    public function documentValues(TransitionStudent $student, string $document): array
    {
        if ($document !== DocumentCodes::FORM && SchoolModel::v8For($student)) {
            return $this->v8->values($student, $document);
        }

        return match ($document) {
            DocumentCodes::FORM => $this->formValues($student),
            DocumentCodes::SPECIAL_NEEDS => $this->specialNeedsValues($student),
            DocumentCodes::FIRST_DECISION => $this->placementDecisionValues($student, 1),
            DocumentCodes::SECOND_DECISION => $this->placementDecisionValues($student, 2),
            default => throw new InvalidArgumentException("Dokument {$document} gibt es nicht."),
        };
    }

    /**
     * Einträge des Formulars der Sekundarschule (für PDF und Tests); K2 nur mit $withPersonal, Nationalität und Erstsprache dazu mit
     * $withProtected, die Nationalität ausserdem nur mit $withOrigin (Klassenlehrperson bis zum Abschluss der Klasse, RS10).
     * Die AHV-Nummer steht nie im Formular (DB-Standard RS10, Auflage 1423); das Feld der Vorlage bleibt leer.
     *
     * @return array<string, string|bool|null>
     */
    public function formValues(TransitionStudent $student, bool $withPersonal = true, bool $withProtected = true, bool $withOrigin = true): array
    {
        $student->loadMissing(['transitionClass.school', 'transitionClass.teachers', 'guardians', 'placementDecisions', 'form', 'round']);
        $first = $this->decision($student, 1);
        $second = $this->decision($student, 2);

        $values = [
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => self::date($student->born_on),
            'social_security_number' => null,
            'gymnasium' => (bool) $student->form?->is_registered_gymnasium,
            'private_school' => (bool) $student->form?->is_registered_private_school,
            // Sportschule (#324, U67): die Vorlage hat kein Kästchen, darum als Text zwischen Gymnasium und Privatschule
            'sport_school' => $student->form?->is_registered_sport_school ? 'X Sportschule' : null,
            'school_class_teachers' => implode(' / ', array_filter([
                $student->schoolName(),
                $student->transitionClass?->name,
                $this->teachers($student)->map(fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name))->implode(', '),
            ])),
            // Hinweis auf die Rückseite (Auflage 210): darf weder vom Inhalt noch von «erforderlich» abhängen (Z7, #202,
            // Auflage 632), weil das Formular an Personen ohne read_special_needs geht; gleich für alle abgeschlossenen
            // Formulare einer Einschulung mit Rückseite
            'special_needs_hint' => $student->round->special_needs_page && $student->form?->submitted_at !== null,
        ] + self::headerValues();
        if ($withPersonal) {
            $values += [
                'nationality' => $withProtected && $withOrigin ? $student->nationality_code : null,
                'first_language' => $withProtected ? $student->first_language_code : null,
                'address' => implode(', ', array_filter([$student->street_address, trim($student->postal_code.' '.$student->locality)])),
                'phone' => $student->phone,
            ];
            foreach ($this->parents($student) as $slot => $guardian) {
                $name = trim($guardian->first_name.' '.$guardian->last_name);
                $values[$slot] = $guardian->relationship_type === RelationshipType::Guardian ? $guardian->relationship_type->label().': '.$name : $name;
                $values[$slot.'_email'] = $guardian->email;
                $values[$slot.'_mobile'] = $guardian->mobile_phone;
            }
        }
        if ($first !== null) {
            $values += self::divisions('ze1', $first) + self::consent('ze1', $first) + [
                'ze1_place_date' => self::placeDate($first->decided_place, $first->decided_on),
                'conversation_on' => self::conversationOn($first),
                'conversation_place_date' => self::placeDate($first->parents_declared_place, $first->parents_declared_on),
            ];
        }
        if ($second !== null) {
            $values += self::divisions('ze2', $second) + self::consent('ze2', $second) + [
                'second_conversation_on' => self::date($second->conversation_held_on),
                'second_conversation_place_date' => self::placeDate($second->conversation_place, $second->conversation_held_on),
                'ze2_place_date' => self::placeDate($second->decided_place, $second->decided_on),
                'ze2_parents_place_date' => self::placeDate($second->parents_declared_place, $second->parents_declared_on),
            ];
        }

        return $values;
    }

    /** Rückseite «Sonderpädagogische Massnahmen» (K4) als eigenes Dokument. */
    public function specialNeedsBytes(TransitionStudent $student, bool $withOnsite = true): string
    {
        return $this->overlay->renderPages($this->specialNeedsPages($student, $withOnsite, Output::Document));
    }

    /** @return list<Page> */
    private function specialNeedsPages(TransitionStudent $student, bool $withOnsite, Output $output): array
    {
        if (SchoolModel::v8For($student)) {
            return $this->v8->pages($student, DocumentCodes::SPECIAL_NEEDS, new FormView(onsite: $withOnsite, output: $output));
        }
        $values = $this->specialNeedsValues($student);
        $code = $output === Output::Preview ? null : $this->codes->codeFor($student, DocumentCodes::SPECIAL_NEEDS, $values);

        return [[OverlayPdf::layout(self::LAYOUT_SPECIAL_NEEDS), FormsV8::protect($student, $values), $code, $this->marks($student, DocumentCodes::SPECIAL_NEEDS, $withOnsite), ['preview' => $output === Output::Preview]]];
    }

    /** Weiterer Eintrag derselben Art als Text: Im Formular gibt es je Art eine Zeile. */
    public static function furtherMeasure(TransitionMeasure $measure): string
    {
        return implode(', ', array_filter([$measure->detail, $measure->started_in === null ? null : 'seit '.$measure->started_in, $measure->provider_name,
            $measure->recommendation === null ? null : 'Empfehlung: '.(Recommendation::tryFrom($measure->recommendation)?->label() ?? $measure->recommendation)]));
    }

    /** @return array<string, string|bool|null> */
    public function specialNeedsValues(TransitionStudent $student): array
    {
        $student->loadMissing(['round', 'measures', 'form']);
        $form = $student->form;
        $values = [];
        // je Art die erste Massnahme (eine Zeile im Formular)
        foreach ($student->measures->groupBy('measure_type') as $name => $rows) {
            $measure = $rows->firstOrFail();
            $type = MeasureType::tryFrom((string) $name);
            if ($type === null) {
                continue;
            }
            $key = $type->value;
            $values[$key] = true;
            $values[$key.'_since'] = $measure->started_in;
            // weitere Einträge derselben Art, z. B. von einer zweiten Lehrperson (#1044)
            $values[$key.'_person'] = implode(' · ', array_filter([$measure->detail, $measure->provider_name, ...$rows->slice(1)->map(self::furtherMeasure(...))->all()]));
            if ($measure->recommendation !== null) {
                $values[$key.'_'.$measure->recommendation] = true;
            }
        }
        $due = $student->round->placement_requests_due_on;

        return $values + self::specialNeedsSchoolValues($due?->format('d.m.Y')) + [
            'disadvantage_compensation' => (bool) $form?->disadvantage_compensation,
            'disadvantage_compensation_note' => $form?->disadvantage_compensation_note,
            'special_attention' => (bool) $form?->special_attention,
            'special_attention_note' => $form?->special_attention_note,
            'special_needs_teacher_signed_on' => self::date($form?->special_needs_teacher_signed_on),
            'parents_confirmed_completeness_on' => self::date($form?->parents_confirmed_completeness_on),
            // Frist der Einteilungsgesuche aus der Einschulung (U27); im PDF steht sie im Satz placement_requests
            'placement_requests_due' => $due !== null ? $due->format('d.m.Y') : null,
            'remarks' => trim((string) $form?->remarks) !== '',
            'remarks_note' => $form?->remarks,
            'remarks_place_date' => self::placeDate($form?->remarks_signed_place, $form?->remarks_signed_on),
            'records_access_date' => self::date($form?->records_access_acknowledged_on),
        ];
    }

    /**
     * Leere Vorlage (Vorder- und Rückseite) mit den Angaben der Schule, ohne Daten eines Kindes; zum Herunterladen
     * als Hilfestellung (TemplateController). Die Frist der Einteilungsgesuche bleibt offen.
     */
    public function blankFormBytes(): string
    {
        return $this->overlay->renderPages([
            [OverlayPdf::layout(self::LAYOUT_FORM), self::headerValues()],
            [OverlayPdf::layout(self::LAYOUT_SPECIAL_NEEDS), self::specialNeedsSchoolValues(null)],
        ]);
    }

    /**
     * Kopf des Formulars aus den Angaben der Sekundarschule (Platzhalter, Entscheid 2026-12-08): Logo-Datei je Instanz
     * (config registry.school.logo), ohne Logo der Name der Schule.
     *
     * @return array<string, string|bool|null>
     */
    public static function headerValues(): array
    {
        $school = RegistrySettings::school();
        $logo = self::logo();

        return [
            'header_blank' => true,
            'header_logo' => $logo,
            'header_name' => $logo === null ? $school['name'] : null,
            'header_office' => $school['office'],
            'header_street' => $school['street'],
            'header_phone' => $school['phone'] !== '' ? 'Tel.  '.$school['phone'] : null,
            'header_locality' => $school['locality'],
            'header_email' => $school['email'],
            'header_website' => $school['website'],
        ];
    }

    /**
     * Pfad des Logos (REGISTRY_FORM_LOGO) oder null: leer bzw. nicht gesetzt = kein Logo, dann steht der Name der Schule
     * im Kopf (#612). Nur JPEG und PNG ohne Transparenz und Interlacing: Dafür braucht TCPDF weder GD noch Imagick
     * und legt keine temporären Dateien an (Auflage 95); andere Dateien → Name statt Logo, mit Warnung im Log.
     */
    public static function logo(): ?string
    {
        $path = trim((string) config('registry.school.logo'));
        if ($path === '') {
            return null;
        }
        $path = str_starts_with($path, '/') ? $path : base_path($path);
        if (! self::supportedImage($path)) {
            Log::warning('Logo für das Formular fehlt oder wird nicht unterstützt (JPEG oder PNG ohne Transparenz).');

            return null;
        }

        return $path;
    }

    /** JPEG, oder PNG mit Farbtyp 0/2/3 ohne tRNS und ohne Interlacing. */
    private static function supportedImage(string $path): bool
    {
        $info = is_file($path) ? @getimagesize($path) : false;
        if ($info === false) {
            return false;
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            return true;
        }
        if ($info[2] !== IMAGETYPE_PNG) {
            return false;
        }
        $bytes = (string) file_get_contents($path);
        $colorType = ord($bytes[25] ?? "\0");
        $interlace = ord($bytes[28] ?? "\0");

        return in_array($colorType, [0, 2, 3], true) && $interlace === 0 && ! str_contains($bytes, 'tRNS');
    }

    /**
     * Rückseite: Hinweis und Einteilungsgesuche mit Name und Adresse der Schule und der Frist der Einschulung.
     *
     * @return array<string, string>
     */
    public static function specialNeedsSchoolValues(?string $due): array
    {
        $school = RegistrySettings::school();

        return [
            'special_needs_note' => '(Die '.$school['name'].' hat keine Kenntnis von in der Primarschule bereits hinterlegten Angaben)',
            'placement_requests' => 'Sehr gut begründete Wünsche, die nicht hier aufgeführt sind, können '
                .($due !== null ? 'bis spätestens '.$due.' ' : '')
                .'schriftlich direkt an die '.$school['requests_address'].', gerichtet werden.',
        ];
    }

    /**
     * Unterschriftsfelder eines Zuteilungsentscheids (Layout ze1 bzw. ze2, Schlüssel «signatures») für die digitale
     * Unterschrift ohne eigenes Formular der Schule (#124, M6): Jeder Zuteilungsentscheid ist ein eigenes, einseitiges
     * Dokument (placementDecisionBytes, ohne AHV-Nummer, Auflage 335), die Felder stehen daher auf Seite 1.
     *
     * @return array<string, array{label: string, page: int, x: float|int, y: float|int, width: float|int, height: float|int, stage: int}>
     */
    public static function placementDecisionSignatures(int $stage): array
    {
        $name = self::LAYOUT_PLACEMENT_DECISION[$stage] ?? throw new InvalidArgumentException("Zuteilungsentscheid {$stage} gibt es nicht.");
        $fields = [];
        foreach (OverlayPdf::layout($name)['signatures'] ?? [] as $key => $field) {
            $fields[$key] = $field + ['page' => 1, 'stage' => $stage];
        }

        return $fields;
    }

    /** Zuteilungsentscheid 1 oder 2 (VSA bzw. V8) als PDF-Bytes. */
    public function placementDecisionBytes(TransitionStudent $student, int $stage, bool $withOnsite = true, #[\SensitiveParameter] ?string $password = null): string
    {
        return $this->overlay->renderPages($this->placementDecisionPages($student, $stage, new FormView(onsite: $withOnsite)), $password);
    }

    /** Personaldaten (V8, #825); nur für Einschulungen mit V8. */
    public function personalDataBytes(TransitionStudent $student, FormView $view): string
    {
        return $this->v8->bytes($student, DocumentCodes::PERSONAL_DATA, $view);
    }

    /** @return list<Page> */
    private function placementDecisionPages(TransitionStudent $student, int $stage, FormView $view): array
    {
        if (SchoolModel::v8For($student)) {
            return $this->v8->pages($student, $stage === 1 ? DocumentCodes::FIRST_DECISION : DocumentCodes::SECOND_DECISION, $view);
        }
        $name = self::LAYOUT_PLACEMENT_DECISION[$stage] ?? throw new InvalidArgumentException("Zuteilungsentscheid {$stage} gibt es nicht.");
        $values = $this->placementDecisionValues($student, $stage);
        $document = $stage === 1 ? DocumentCodes::FIRST_DECISION : DocumentCodes::SECOND_DECISION;

        $code = $view->output === Output::Preview ? null : $this->codes->codeFor($student, $document, $values);

        return [[OverlayPdf::layout($name), FormsV8::protect($student, $values), $code, $this->marks($student, $document, $view->onsite), ['preview' => $view->output === Output::Preview]]];
    }

    /** @return array<string, string|bool|null> */
    public function placementDecisionValues(TransitionStudent $student, int $stage): array
    {
        $student->loadMissing(['municipality', 'transitionClass.school', 'transitionClass.teachers', 'placementDecisions']);
        $teachers = $this->teachers($student);
        $decision = $this->decision($student, $stage);

        $values = [
            // Gemeinde direkt am Kind, auch ohne Klasse (#159 Teil B)
            'municipality' => $student->municipality->name,
            'school' => $student->schoolName(),
            'teacher_family_name' => $teachers->pluck('family_name')->implode(' / '),
            'teacher_given_name' => $teachers->pluck('given_name')->implode(' / '),
            'teacher_phone' => $teachers->pluck('phone')->filter()->first(),
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'birth_year' => $student->born_on->format('Y'),
            'class' => $student->transitionClass->name ?? '',
        ];
        if ($decision === null) {
            return $values;
        }

        return $values + self::divisions('division', $decision, '') + self::levels($decision) + self::consent('', $decision) + [
            'decided_on' => self::date($decision->decided_on),
            'conversation_on' => self::conversationOn($decision),
            'conversation_date' => self::date($decision->conversation_held_on),
            'parents_declared_on' => self::date($decision->parents_declared_on),
        ];
    }

    /**
     * Elterngespräch: Datum, beim ZE1 auf dem Korrespondenzweg (#66, U35) statt des Datums der feste Text.
     */
    public static function conversationOn(PlacementDecision $decision): ?string
    {
        if ($decision->stage === 1 && $decision->conversation_mode === ConversationMode::Correspondence->value) {
            return self::CORRESPONDENCE;
        }
        if (TalkWaiver::chosen($decision)) {
            return self::WAIVED;
        }

        return self::date($decision->conversation_held_on);
    }

    /**
     * Unterschriftsfelder des Formulars; die Felder des ZE2 nur bei Nichteinigung.
     *
     * @return array<string, array{label: string, page: int, x: int, y: int, width: int, height: int, stage: int}>
     */
    public static function formSignatures(bool $withSecondStage): array
    {
        return array_filter(self::FORM_SIGNATURES, fn (array $field): bool => $withSecondStage || $field['stage'] === 1);
    }

    /**
     * $withOnsite: Unterschriften vor Ort (#201) einsetzen (Verwaltung nur mit read_personal, KLP nur vor der Frist).
     * $withId: Registry-ID im Dateinamen (#142, Auflagen 850/851) – nur auf Routen der Verwaltung Sek, nie für
     * Klassenlehrperson Primar oder Eltern.
     */
    public function form(TransitionStudent $student, bool $withPersonal = true, bool $withOnsite = true, bool $withId = false, bool $withProtected = true, bool $withOrigin = true, Output $output = Output::Document): Response
    {
        return self::download($output === Output::Document
            ? $this->formBytes($student, $withPersonal, $withOnsite, $withProtected, $withOrigin)
            : $this->overlay->renderPages([$this->formPage($student, $withPersonal, $withOnsite, $withProtected, $withOrigin, $output)]), self::fileName('uebertritt-formular', $withId ? $student : null));
    }

    public function specialNeeds(TransitionStudent $student, bool $withId = false, Output $output = Output::Document): Response
    {
        return self::download($output === Output::Document ? $this->specialNeedsBytes($student) : $this->overlay->renderPages($this->specialNeedsPages($student, true, $output)), self::fileName(self::specialNeedsName($student), $withId ? $student : null));
    }

    public static function specialNeedsName(TransitionStudent $student): string
    {
        return SchoolModel::v8For($student) ? 'uebertritt-foerdermassnahmen' : 'uebertritt-rueckseite';
    }

    public function placementDecision(TransitionStudent $student, int $stage, FormView $view = new FormView, bool $withId = false): Response
    {
        $name = 'uebertritt-zuteilungsentscheid-'.$stage.($view->output === Output::Upload ? '-deepsign' : '');

        return self::download($this->overlay->renderPages($this->placementDecisionPages($student, $stage, $view)), self::fileName($name, $withId ? $student : null));
    }

    /** Blatt der Personaldaten für eine erziehungsberechtigte Person (`person` = 1 oder 2); nicht bei «keine Zustellung» (Auflage 2192). */
    public static function guardianPosition(Request $request, TransitionStudent $student): ?int
    {
        $position = $request->query('person');
        if ($position === null) {
            return null;
        }
        abort_unless(in_array($position, ['1', '2'], true), 404);
        $guardian = $student->guardians->firstWhere('position', (int) $position);
        abort_if($guardian === null || ! $guardian->parental() || $guardian->no_delivery_at !== null, 404);

        return (int) $position;
    }

    public function personalData(TransitionStudent $student, FormView $view, bool $withId = false): Response
    {
        $name = 'uebertritt-personaldaten'.($view->guardian !== null ? '-person-'.$view->guardian : '');

        return self::download($this->personalDataBytes($student, $view), self::fileName($name, $withId ? $student : null));
    }

    /**
     * Dateiname aus festem Teil und, wenn ein Kind übergeben wird, dessen Registry-ID (UUID, gleiche Kennung wie in den
     * Dateien für CMI und Escola, #142). Nie Namen oder Freitext (Auflage 851).
     */
    public static function fileName(string $base, ?TransitionStudent $student = null): string
    {
        if ($student === null) {
            return $base.'.pdf';
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $student->id) !== 1) {
            throw new InvalidArgumentException('Registry-ID ist keine UUID.');
        }

        return $base.'-'.$student->id.'.pdf';
    }

    /** Antwort ohne Zwischenspeicher, Dateiname ohne Kindernamen. */
    public static function download(string $bytes, string $filename): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function decision(TransitionStudent $student, int $stage): ?PlacementDecision
    {
        return $student->placementDecisions->firstWhere('stage', $stage);
    }

    /** @return Collection<int, TransitionTeacher> */
    private function teachers(TransitionStudent $student): Collection
    {
        return ($student->transitionClass->teachers ?? new Collection)->sortBy(['family_name', 'given_name'])->values();
    }

    /**
     * Vater und Mutter in ihre Zeilen; andere Erziehungsberechtigte (nach Reihenfolge) in eine leere der beiden Zeilen.
     * Das Formular hat nur zwei Zeilen: eine dritte Person erscheint nicht (heute höchstens zwei je Kind).
     *
     * @return array<string, TransitionGuardian>
     */
    private function parents(TransitionStudent $student): array
    {
        $guardians = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental())->sortBy('position')->values();
        $slots = [];
        foreach ([RelationshipType::Father->value => 'father', RelationshipType::Mother->value => 'mother'] as $type => $slot) {
            $match = $guardians->first(fn (TransitionGuardian $g): bool => $g->relationship_type->value === $type);
            if ($match !== null) {
                $slots[$slot] = $match;
            }
        }
        foreach ($guardians as $guardian) {
            if (in_array($guardian, $slots, true)) {
                continue;
            }
            foreach (['father', 'mother'] as $slot) {
                if (! isset($slots[$slot])) {
                    $slots[$slot] = $guardian;
                    break;
                }
            }
        }

        return $slots;
    }

    /**
     * Kreuze der Anforderungsstufen (#124): level_<fach>_<i|ii|iii>; ohne Stufen alle leer.
     *
     * @return array<string, bool>
     */
    public static function levels(PlacementDecision $decision): array
    {
        $values = [];
        foreach (LevelSubject::cases() as $subject) {
            foreach (Level::cases() as $level) {
                $values['level_'.$subject->value.'_'.strtolower($level->value)] = ($decision->levels[$subject->value] ?? null) === $level->value;
            }
        }

        return $values;
    }

    /** @return array<string, bool> */
    public static function divisions(string $prefix, PlacementDecision $decision, string $separator = '_division'): array
    {
        $values = [];
        foreach (['a', 'b', 'c'] as $division) {
            $values[$prefix.$separator.'_'.$division] = strtolower((string) $decision->division) === $division;
        }

        return $values;
    }

    /** @return array<string, bool> */
    public static function consent(string $prefix, PlacementDecision $decision): array
    {
        $prefix = $prefix === '' ? '' : $prefix.'_';

        return [
            $prefix.'agreed' => $decision->parent_consent === ParentConsent::Agreed->value,
            $prefix.'disagreed' => $decision->parent_consent === ParentConsent::Disagreed->value,
        ];
    }

    public static function date(Carbon|string|null $value): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->format('d.m.Y');
    }

    public static function placeDate(?string $place, Carbon|string|null $date): ?string
    {
        $text = trim(implode(', ', array_filter([$place, self::date($date)])));

        return $text === '' ? null : $text;
    }
}
