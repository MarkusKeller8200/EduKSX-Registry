<?php

namespace App\Transition\Form;

use App\Documents\DocumentLogo;
use App\Models\DocumentCode as DocumentCodeModel;
use App\Models\FormTemplate;
use App\Models\OnsiteSignature;
use App\Models\RoundLegalBasis;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Support\CodeNames;
use App\Support\RegistrySettings;
use App\Support\SchoolYear;
use App\Transition\CurrentRound;
use App\Transition\Division;
use App\Transition\Form\Templates\AddedFields;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormTemplateIncomplete;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverFields;
use App\Transition\Legal\LegalBases;
use App\Transition\Legal\LegalBlock;
use App\Transition\Level;
use App\Transition\LevelSubject;
use App\Transition\MeasureType;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\ImageConsent;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumbers;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Formulare V8 (#825, U114): Personaldaten, Zuteilungsentscheid 1 und 2 und Fördermassnahmen, je zwei Seiten und je ein eigenes
 * Dokument. Sie ersetzen Formular und Rückseite für Einschulungen mit TransitionRound::FORMS_V8.
 *
 * Werte: Fehlt ein Schlüssel, bleibt das Feld leer (nicht enthalten oder von Hand auszufüllen); ein leerer Wert heisst «nicht
 * erfasst» und erscheint als «-» (Auflage 2194). Der Dokumentcode folgt immer den vollständigen Werten, nie dem Recht der
 * abrufenden Person. Schlüssel mit `header_` sind Angaben der Schule und zählen nicht zum Stand.
 *
 * @phpstan-import-type Page from OverlayPdf
 * @phpstan-import-type Layout from OverlayPdf
 */
final class FormsV8
{
    /** @var array<string, string> Dokument → Name der Layouts (v8-{name}-{seite}.php) */
    public const LAYOUTS = [
        DocumentCodes::PERSONAL_DATA => 'personal',
        DocumentCodes::FIRST_DECISION => 'ze1',
        DocumentCodes::SECOND_DECISION => 'ze2',
        DocumentCodes::SPECIAL_NEEDS => 'foerder',
    ];

    public const PAGES = 2;

    /** Lesehilfe in der Fusszeile */
    public const LEGEND = '- = nicht erfasst; leer = in dieser Ausgabe nicht enthalten oder von Hand auszufüllen';

    /** Felder der Personaldaten für alle mit Zugang zum Kind */
    private const BASE = ['family_name', 'given_name', 'born_on', 'municipality', 'school', 'class',
        'teacher_family_name', 'teacher_given_name', 'teacher_phone', 'teacher_email', 'placement_requests_due'];

    /** Dazu mit Personalien (K2), wie auf der Seite des Kindes */
    private const PERSONAL = ['street_address', 'postal_code', 'locality', 'phone'];

    private const GUARDIAN = ['last_name', 'first_name', 'relationship', 'email', 'mobile_phone'];

    /** Kopf der Entscheide und Fördermassnahmen: wo das Kind zur Schule geht; `school_class_teachers` steht im früheren Formular */
    private const SCHOOLING_HEAD = ['municipality', 'school', 'class', 'teacher_family_name', 'teacher_given_name', 'teacher_phone', 'school_class_teachers'];

    /**
     * Angaben zu Schule, Klasse, Gemeinde und Klassenlehrperson auf den Personaldaten: Sie verraten, wo das Kind lebt (#847, Auflage 2192).
     */
    private const SCHOOLING = ['municipality', 'school', 'class', 'division', 'curriculum', 'curriculum_status', 'bista_school_type', 'external_school',
        'previous_school_location', 'entry_on', 'kindergarten_entry_on', 'teacher_family_name', 'teacher_given_name', 'teacher_phone', 'teacher_email'];

    public function __construct(
        private readonly OverlayPdf $overlay = new OverlayPdf,
        private readonly DocumentCodes $codes = new DocumentCodes,
    ) {}

    /** @return list<Layout> mitgeliefertes Formular; eigene Fassungen über FormTemplates::layouts (#933) */
    public static function layouts(string $document): array
    {
        $name = self::LAYOUTS[$document] ?? throw new InvalidArgumentException("Dokument {$document} gibt es nicht.");

        return array_map(fn (int $page): array => OverlayPdf::layout("v8-{$name}-{$page}"), range(1, self::PAGES));
    }

    /**
     * Unterschriftsfelder beider Seiten, mit eigener Fassung an ihren Stellen.
     *
     * @return array<string, array{label: string, page: int, x: float|int, y: float|int, width: float|int, height: float|int}>
     */
    public static function signatures(string $document, ?FormTemplate $template = null): array
    {
        $fields = [];
        foreach ($template === null ? self::layouts($document) : FormTemplates::layouts($document, $template) as $layout) {
            foreach ($layout['signatures'] ?? [] as $key => $field) {
                $fields[$key] = ['page' => $layout['page']] + $field;
            }
        }

        return $fields;
    }

    public function bytes(TransitionStudent $student, string $document, FormView $view = new FormView, #[\SensitiveParameter] ?string $password = null): string
    {
        return $this->overlay->renderPages($this->pages($student, $document, $view), $password);
    }

    /**
     * Leere Vorlage mit den Angaben der Schule, ohne Daten eines Kindes und ohne Dokumentcode.
     */
    public function blankBytes(string $document): string
    {
        $school = Arr::except(self::schoolValues(), 'header_legend');

        $template = FormTemplates::current($document);
        // ohne Kind: Rechtsgrundlagen der laufenden Einschulung
        $legal = LegalBases::current(CurrentRound::find());

        return $this->overlay->renderPages(array_map(
            fn (array $layout): array => self::withLegal(self::offered(self::withLogo($layout), SchoolModel::fromSettings(), $school), $document, $template, $legal),
            FormTemplates::layouts($document, $template),
        ));
    }

    /**
     * Vorschau mit erfundenen Angaben (#933), ohne Kind und ohne gültigen Code.
     *
     * @param  list<Layout>  $layouts
     * @param  array<string, string|bool|null>  $values
     */
    public function exampleBytes(array $layouts, array $values, string $code): string
    {
        $values += self::schoolValues();

        return $this->overlay->renderPages(array_map(
            fn (array $layout): array => [...self::offered(self::withLogo($layout), SchoolModel::fromSettings(), $values), $code, [], ['preview' => true]],
            $layouts,
        ));
    }

    /**
     * Mitgeliefertes Formular mit einer Fassung der Rechtsgrundlagen und erfundenen Angaben (#832).
     *
     * @param  array<string, string|bool|null>  $values
     */
    public function legalExample(string $document, array $values, string $code, RoundLegalBasis $legal): string
    {
        $values += self::schoolValues();

        return $this->overlay->renderPages(array_map(
            fn (array $layout): array => [...self::withLegal(self::offered(self::withLogo($layout), SchoolModel::fromSettings(), $values), $document, null, $legal), $code, [], ['preview' => true]],
            self::layouts($document),
        ));
    }

    /**
     * Fassung für dieses Kind (#933, U146, Auflage 2340), null = Standard. Unterschrieben: jene des unterschriebenen Blatts. Sonst jene des
     * Blatts, das es zu diesem Stand schon gibt, sonst die geltende. Eine zurückgezogene Fassung ersetzt die geltende nur, solange nichts
     * unterschrieben ist (Auflage 2332).
     *
     * @param  array<string, string|bool|null>|null  $values
     */
    public function template(TransitionStudent $student, string $document, ?array $values = null): ?FormTemplate
    {
        $values ??= $this->values($student, $document);
        $signed = self::signed($student, $document);
        $row = ($signed ? self::signedSheet($student, $document) : null) ?? $this->printedSheet($student, $document, $values);
        if ($row === null) {
            // unterschrieben ohne vermerktes Blatt: nur vor #933 möglich (pin, pinPaper), damals gab es nur den Standard
            return $signed ? null : FormTemplates::current($document);
        }
        $template = FormTemplates::find($row->form_template_id);
        if ($template?->withdrawn_at === null) {
            return $template;
        }
        if ($signed) {
            throw new FormTemplateWithdrawn;
        }

        return FormTemplates::current($document);
    }

    /**
     * Rechtsgrundlagen für dieses Kind (#832, U156), null = mitgelieferter Stand. Dieselbe Regel wie bei der Fassung des Formulars: Ein
     * unterschriebenes oder zu diesem Stand schon gedrucktes Blatt behält seine, sonst gilt die heute gültige der Einschulung.
     *
     * @param  array<string, string|bool|null>|null  $values
     */
    public function legal(TransitionStudent $student, string $document, ?array $values = null): ?RoundLegalBasis
    {
        if (! in_array($document, LegalBlock::DOCUMENTS, true)) {
            return null;
        }
        $signed = self::signed($student, $document);
        $row = ($signed ? self::signedSheet($student, $document) : null) ?? $this->printedSheet($student, $document, $values ?? $this->values($student, $document));
        if ($row === null) {
            $student->loadMissing('round');

            return $signed ? null : LegalBases::current($student->round);
        }

        return self::legalOf($row);
    }

    private static function legalOf(DocumentCodeModel $row): ?RoundLegalBasis
    {
        return $row->round_legal_basis_id === null ? null : RoundLegalBasis::query()->findOrFail($row->round_legal_basis_id);
    }

    /** Kennzeichen der gezeigten Fassung von Formular und Rechtsgrundlagen; geht mit der Unterschrift vor Ort zurück. */
    public function shown(TransitionStudent $student, string $document): string
    {
        $values = $this->values($student, $document);
        $legal = $this->legal($student, $document, $values);

        return OnsiteSignatures::version($this->template($student, $document, $values)).($legal === null ? '' : '.'.$legal->id);
    }

    /**
     * Fassung festhalten, bevor jemand unterschreibt: legt den Code zu diesem Stand an, falls es ihn noch nicht gibt, und vermerkt das Blatt.
     */
    public function pin(TransitionStudent $student, string $document): ?FormTemplate
    {
        $values = $this->values($student, $document);
        [$row, $template] = $this->sheet($student, $document, $values);
        $row->fill(['signed_at' => now()])->save();

        return $template;
    }

    /**
     * Papier liegt vor; vor dem Setzen der Bestätigung aufrufen. Unterschrieben ist das zugeordnete Blatt, ohne Code (Bestätigung auf der
     * Seite des Kindes) jenes zum heutigen Stand, sonst das zuletzt gedruckte, sonst eines in der geltenden Fassung.
     */
    public function pinPaper(TransitionStudent $student, string $document, ?DocumentCodeModel $sheet = null): void
    {
        $values = $this->values($student, $document);
        $sheet ??= $this->printedSheet($student, $document, $values)
            ?? DocumentCodeModel::query()->where('transition_student_id', $student->id)->where('document', $document)->orderByDesc('created_at')->orderByDesc('id')->first()
            ?? $this->sheet($student, $document, $values, false)[0];
        $sheet->fill(['signed_at' => now()])->save();
    }

    /**
     * Blatt zu diesem Stand mit seiner Fassung. Fehlt der Fassung die Stelle für ein Kreuz, entsteht kein Dokumentcode: Er bände das Kind an
     * diese Fassung, auch wenn eine berichtigte gilt (#941).
     *
     * @param  array<string, string|bool|null>  $values
     * @param  bool  $complete  false nur für Papier, das schon vorliegt
     * @return array{0: DocumentCodeModel, 1: FormTemplate|null}
     */
    private function sheet(TransitionStudent $student, string $document, array $values, bool $complete = true): array
    {
        $template = $this->template($student, $document, $values);
        if ($complete) {
            self::assertTicks($document, $template, $values);
        }
        $legal = $this->legal($student, $document, $values)?->id;
        $row = $this->codes->rowFor($student, $document, self::state($student, $document, $values, $template), $template?->id, $legal);
        // unterschrieben ist ein Blatt mit anderem Rechtsstand: Es gilt auch für diesen Stand; sonst behält das gedruckte seinen
        if ($row->round_legal_basis_id !== $legal && self::signed($student, $document)) {
            $row->fill(['round_legal_basis_id' => $legal])->save();
        }
        if ($row->form_template_id !== $template?->id) {
            $printed = FormTemplates::find($row->form_template_id);
            if ($printed?->withdrawn_at === null && ! self::signed($student, $document)) {
                // gleichzeitig gedruckt: das bestehende Blatt gilt
                return [$row, $printed];
            }
            $row->fill(['form_template_id' => $template?->id])->save();
        }

        return [$row, $template];
    }

    /**
     * Einträge, die zum Stand eines Blatts zählen: Neue Angaben (#977) nur, wenn die Fassung sie zeigt. So bleiben die Codes aller anderen
     * Blätter gültig (Auflage 2373).
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    public static function state(TransitionStudent $student, string $document, array $values, ?FormTemplate $template): array
    {
        $placed = $template?->layout['fields'] ?? [];
        if ($placed === []) {
            return $values;
        }
        $keys = array_map(fn (string $id): string => substr($id, (int) strpos($id, '.') + 1), array_map(strval(...), array_keys($placed)));

        return $values + Arr::only(AddedFields::values($student, $document), $keys);
    }

    /**
     * Schon gedrucktes Blatt zu diesem Stand, jedes an seiner eigenen Fassung gemessen.
     *
     * @param  array<string, string|bool|null>  $values
     */
    private function printedSheet(TransitionStudent $student, string $document, array $values): ?DocumentCodeModel
    {
        if (AddedFields::values($student, $document) === []) {
            return $this->codes->lookup($student, $document, $values);
        }

        return DocumentCodeModel::query()->where('transition_student_id', $student->id)->where('document', $document)->where('may_show_social_security_number', false)
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->first(fn (DocumentCodeModel $row): bool => hash_equals($row->state_hash, DocumentCodes::stateHash(self::state($student, $document, $values, FormTemplates::find($row->form_template_id)), $document)));
    }

    /**
     * Unterschriebene Dokumente, die sich nicht mehr ausgeben lassen, weil ihre Fassung gelöscht ist (Auflage 2332).
     *
     * @param  array<int, string>  $students  IDs der Kinder
     * @return array<string, array<string, true>> Kind → Dokument
     */
    public static function withdrawnSheets(array $students): array
    {
        $deleted = FormTemplate::query()->whereNotNull('withdrawn_at')->pluck('id')->flip();
        if ($deleted->isEmpty()) {
            return [];
        }
        $sheets = [];
        foreach (DocumentCodeModel::query()->whereIn('transition_student_id', $students)->whereNotNull('signed_at')->orderBy('signed_at')->orderBy('id')->get() as $row) {
            // das zuletzt unterschriebene Blatt zählt, wie in signedSheet()
            if ($deleted->has((string) $row->form_template_id)) {
                $sheets[$row->transition_student_id][$row->document] = true;
            } else {
                unset($sheets[$row->transition_student_id][$row->document]);
            }
        }

        return $sheets;
    }

    /** Das zuletzt unterschriebene Blatt eines Dokuments. */
    public static function signedSheet(TransitionStudent $student, string $document): ?DocumentCodeModel
    {
        return DocumentCodeModel::query()->where('transition_student_id', $student->id)->where('document', $document)
            ->whereNotNull('signed_at')->orderByDesc('signed_at')->orderByDesc('id')->first();
    }

    /**
     * Kein Kreuz des Entscheids darf still fehlen (Auflage 2336): Führt die Schule eine Abteilung oder Stufe erst seit der Freigabe, hat die
     * Fassung dafür vielleicht keine Stelle.
     *
     * @param  array<string, string|bool|null>  $values
     */
    private static function assertTicks(string $document, ?FormTemplate $template, array $values): void
    {
        if ($template === null || $template->layout === null) {
            return;
        }
        $fields = array_merge(...array_map(fn (array $layout): array => array_keys($layout['fields']), FormTemplates::layouts($document, $template)));
        $known = array_column(FormCatalog::entries($document, false), 'key');
        foreach ($values as $key => $value) {
            if ($value === true && FormCatalog::decides($key) && in_array($key, $known, true) && ! in_array($key, $fields, true)) {
                throw new FormTemplateIncomplete(FormCatalog::label($key));
            }
        }
    }

    /** Unterschrieben oder zur Unterschrift unterwegs, vor Ort, mit DeepSign oder auf Papier? */
    private static function signed(TransitionStudent $student, string $document): bool
    {
        if ($document === DocumentCodes::PERSONAL_DATA) {
            return false;
        }
        $student->loadMissing(['form', 'placementDecisions']);
        $kind = match ($document) {
            DocumentCodes::SPECIAL_NEEDS => SignatureRequest::KIND_SPECIAL_NEEDS,
            DocumentCodes::SECOND_DECISION => SignatureRequest::KIND_SECOND_DECISION,
            default => SignatureRequest::KIND_FORM,
        };

        return OnsiteSignature::query()->where('transition_student_id', $student->id)->where('document', $document)->exists()
            || PaperConfirmation::confirmedOn($student, $document) !== null
            || SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', $kind)
                ->whereIn('status', array_diff(SignatureRequest::ACTIVE, ['prepared', 'sending']))->exists();
    }

    /** @return list<Page> */
    public function pages(TransitionStudent $student, string $document, FormView $view): array
    {
        $values = $this->values($student, $document);
        // Vorschau ohne Wirkung: kein neuer Code (Auflage 2199)
        [$row, $template] = $view->output === Output::Preview ? [null, $this->template($student, $document, $values)] : $this->sheet($student, $document, $values);
        self::assertTicks($document, $template, $values);
        $legal = $row === null ? $this->legal($student, $document, $values) : self::legalOf($row);
        $values = self::limit($student, $document, $values + AddedFields::values($student, $document), $view) + self::socialSecurityNumber($student, $document, $view) + self::schoolValues();
        $marks = [];
        // Datei zum Hochladen: unterschrieben wird erst digital (Auflagen 607, 2196)
        if ($view->onsite && $view->remarks && $view->output !== Output::Upload && $document !== DocumentCodes::PERSONAL_DATA) {
            $student->loadMissing(['guardians', 'placementDecisions', 'round']);
            $marks = OnsiteSignatures::marks($student, $document, $template);
        }
        // Platzhalter nie auf den Fördermassnahmen und nie auf den Personaldaten (Auflage 2196)
        $placeholders = RegistrySettings::signaturePlaceholders() && in_array($document, [DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION], true)
            ? match ($view->output) {
                Output::Preview => 'visible',
                Output::Upload => 'hidden',
                Output::Document => null,
            } : null;

        $student->loadMissing('round');
        $model = SchoolModel::fromRound($student->round);

        $pages = array_map(fn (array $layout): array => [
            ...self::withLegal(self::offered(self::withLogo($layout), $model, $values), $document, $template, $legal),
            $row?->code,
            array_values(array_filter($marks, fn (array $mark): bool => $mark['page'] === $layout['page'])),
            ['preview' => $view->output === Output::Preview, 'placeholders' => $placeholders],
        ], FormTemplates::layouts($document, $template));

        // auch ohne gedruckte Nummer: Das Blatt darf nicht verraten, dass sie gesperrt ist (Auflage 2764)
        return $document === DocumentCodes::PERSONAL_DATA && $view->socialSecurityNumber && $view->output === Output::Document
            ? DataConfirmation::add($pages, $template, $view->guardian) : $pages;
    }

    /**
     * Rechtsgrundlagen einsetzen, wenn sie vom Aufdruck des mitgelieferten Formulars abweichen (#832).
     *
     * @param  array{0: Layout, 1: array<string, string|bool|null>}  $page
     * @return array{0: Layout, 1: array<string, string|bool|null>}
     */
    private static function withLegal(array $page, string $document, ?FormTemplate $template, ?RoundLegalBasis $legal): array
    {
        if ($legal === null || $legal->printedOnForm() || $page[0]['page'] !== LegalBlock::PAGE || ! in_array($document, LegalBlock::DOCUMENTS, true) || $template?->ownBackground()) {
            return $page;
        }

        return LegalBlock::apply($page[0], $page[1], $legal->content, $legal->checked_on);
    }

    /**
     * Ohne Kästchen und Beschriftung für Abteilungen, Fächer und Stufen, welche die Schule nicht führt (#826). Ein gesetztes Kreuz bleibt sichtbar.
     *
     * @param  Layout  $layout
     * @param  array<string, string|bool|null>  $values
     * @return array{0: Layout, 1: array<string, string|bool|null>}
     */
    private static function offered(array $layout, SchoolModel $model, array $values): array
    {
        $boxes = array_map(fn (string $division): string => 'division_'.strtolower($division), $model->divisionValues());
        foreach ($model->subjectValues() as $subject) {
            foreach ($model->levelValues() as $level) {
                $boxes[] = 'level_'.$subject.'_'.strtolower($level);
            }
        }
        $all = $layout['fields'];
        $layout['fields'] = array_filter(
            $all,
            fn (string $key): bool => ! FormCatalog::decides($key) || in_array($key, $boxes, true) || ($values[$key] ?? null) === true,
            ARRAY_FILTER_USE_KEY,
        );
        // Beschriftung der mitgelieferten Vorlage weiss abdecken (eigene Hintergründe zeigen nur, was die Schule führt, #933): Abteilung rechts vom Kästchen, Fach in der mittleren Spalte, Stufe über der Spalte
        $all = $layout['printed'] ?? $all;
        $labels = [];
        $has = fn (string $pattern): bool => preg_grep($pattern, array_keys($layout['fields'])) !== [];
        foreach (Division::cases() as $division) {
            $key = 'division_'.strtolower($division->value);
            if (isset($all[$key]) && ! isset($layout['fields'][$key])) {
                $labels[$key] = ['x' => $all[$key]['x'], 'y' => $all[$key]['y'] - 0.6, 'w' => 50, 'h' => 5.2];
            }
        }
        foreach (LevelSubject::cases() as $subject) {
            $box = $all['level_'.$subject->value.'_i'] ?? null;
            if ($box !== null && ! $has('/^level_'.$subject->value.'_/')) {
                $labels[$subject->value] = ['x' => 74, 'y' => $box['y'] - 0.6, 'w' => 60, 'h' => 5.2];
            }
        }
        foreach (Level::cases() as $level) {
            $box = $all['level_'.LevelSubject::Mathematics->value.'_'.strtolower($level->value)] ?? null;
            if ($box !== null && ! $has('/^level_.*_'.strtolower($level->value).'$/')) {
                $labels[$level->value] = ['x' => $box['x'] - 1, 'y' => $box['y'] - 6.2, 'w' => 6.5, 'h' => 5];
            }
        }
        if (isset($all['level_mathematics_i']) && ! $has('/^level_/')) {
            $labels['title'] = ['x' => 74, 'y' => $all['level_mathematics_i']['y'] - 6.2, 'w' => 70, 'h' => 5];
        }
        // eine neue Ausgabe nennt ihre Beschriftungen selbst (#977)
        $shown = array_filter(array_keys($values), fn (string $key): bool => $values[$key] === true);
        $shows = fn (string $pattern): bool => preg_grep($pattern, [...$boxes, ...$shown]) !== [];
        foreach ($layout['labels'] ?? [] as $index => $label) {
            $pattern = match (true) {
                FormCatalog::decides($label['for']) => '/^'.$label['for'].'$/',
                $label['for'] === 'levels' => '/^level_/',
                Level::tryFrom(strtoupper($label['for'])) !== null => '/^level_[a-z]+_'.$label['for'].'$/',
                default => '/^level_'.$label['for'].'_i+$/',
            };
            if (! $shows($pattern)) {
                $labels['label_'.$index] = ['x' => $label['x'], 'y' => $label['y'], 'w' => $label['w'], 'h' => $label['h']];
            }
        }
        $blanks = [];
        foreach ($labels as $name => $area) {
            $blanks['blank_'.$name] = ['type' => 'blank'] + $area;
            $values['blank_'.$name] = true;
        }
        // zuerst abdecken: ein verschobenes Feld darf auf der freien Fläche liegen
        $layout['fields'] = $blanks + $layout['fields'];

        return [$layout, $values];
    }

    /**
     * Alle Einträge des Dokuments, auch solche, die nur ein Teil der Personen sehen darf; massgebend für den Dokumentcode.
     *
     * @return array<string, string|bool|null>
     */
    public function values(TransitionStudent $student, string $document): array
    {
        return match ($document) {
            DocumentCodes::PERSONAL_DATA => $this->personalValues($student),
            DocumentCodes::FIRST_DECISION => $this->decisionValues($student, 1),
            DocumentCodes::SECOND_DECISION => $this->decisionValues($student, 2),
            DocumentCodes::SPECIAL_NEEDS => $this->specialNeedsValues($student),
            default => throw new InvalidArgumentException("Dokument {$document} gibt es nicht."),
        };
    }

    /**
     * Nur, was diese Ausgabe enthalten darf. Zuerst das Recht, dann der Wert: Zurückgehaltenes fehlt immer, auch wenn nichts
     * erfasst ist (Auflage 2194).
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    public static function limit(TransitionStudent $student, string $document, array $values, FormView $view): array
    {
        $values = AddedFields::limit($student, $document, $values, $view);
        if ($document !== DocumentCodes::PERSONAL_DATA) {
            $values = self::protect($student, $values);

            return $view->personal ? $values : array_filter($values, fn (string $key): bool => ! str_starts_with($key, 'gender_') && ! str_starts_with($key, 'guardian_'), ARRAY_FILTER_USE_KEY);
        }
        if (! ($view->personal && $view->office)) {
            $allowed = self::BASE;
            if ($view->personal) {
                $allowed = [...$allowed, ...self::PERSONAL];
                foreach ([1, 2] as $position) {
                    $allowed = [...$allowed, ...array_map(fn (string $key): string => "guardian_{$position}_{$key}", self::GUARDIAN)];
                }
            }
            $values = Arr::only($values, [...$allowed, 'nationality', 'first_language']);
        }
        // Blatt der Sekundarschule (office): weitere Angaben nur mit Einwilligung (#1081)
        if ($view->office && ! HandoverConsent::allows($student)) {
            $values = Arr::except($values, [...HandoverFields::withConsent('transition_student_details.personal'), ...HandoverFields::withConsent('transition_student_details.schooling')]);
        }
        if (! $view->nationality) {
            $values = Arr::except($values, ['nationality', 'origin_country', 'place_of_origin']);
        }
        if (! $view->language) {
            $values = Arr::except($values, ['first_language', 'colloquial_language']);
        }

        if ($view->guardian !== null) {
            return self::forGuardian($student, $values, $view->guardian);
        }
        // internes Blatt: Haben Eltern geantwortet, gilt ihr Ergebnis und nicht mehr die Angabe der Gemeinde (#944)
        if (array_key_exists('image_use', $values)) {
            $values['image_use'] = ImageConsent::text($student) ?? $values['image_use'];
        }

        return $values;
    }

    /**
     * AHV-Nummer zur Kontrolle (#1081, AH7, Auflage 2758): erst nach den Werten des Blatts, damit sie weder im Stand noch im Dokumentcode
     * steht. Eine gesperrte erscheint wie nicht erfasst. Bei geschützten Kontaktangaben fehlt sie auf dem Blatt für eine Person.
     *
     * @return array<string, string|null>
     */
    private static function socialSecurityNumber(TransitionStudent $student, string $document, FormView $view): array
    {
        $printed = $view->socialSecurityNumber && $view->personal && $document === DocumentCodes::PERSONAL_DATA && $view->output === Output::Document
            && ! self::withholdsForGuardian($student, $view->guardian);

        return $printed ? ['social_security_number' => $view->withoutNumber ? null : SocialSecurityNumbers::output($student)] : [];
    }

    /** Steht auf dem verlangten Blatt «Personaldaten» wirklich eine Nummer? Nur dann gehört der Abruf ins Leseprotokoll. */
    public static function printsSocialSecurityNumber(TransitionStudent $student, ?int $guardian): bool
    {
        return SocialSecurityNumbers::output($student) !== null && ! self::withholdsForGuardian($student, $guardian);
    }

    private static function withholdsForGuardian(TransitionStudent $student, ?int $guardian): bool
    {
        return $guardian !== null && ContactProtection::applies($student);
    }

    /**
     * Bei geschützten Kontaktangaben (#884, U134, Auflage 2242) nennen Entscheide und Fördermassnahmen nicht, wo das Kind zur Schule geht:
     * ohne Schulgemeinde, Schulhaus, Klasse, Klassenlehrperson, Schulleitung und ohne Ort vor dem Datum. Gilt für jede Ausgabe, denn es ist ein Blatt für
     * alle. Der Dokumentcode bleibt gleich, bereits gedruckte Blätter lassen sich einlesen.
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    public static function protect(TransitionStudent $student, array $values): array
    {
        if (! ContactProtection::applies($student)) {
            return $values;
        }
        foreach ($values as $key => $value) {
            if (is_string($value) && str_ends_with($key, 'place_date')) {
                // «Ort, 12.02.2027»: nur das Datum
                $values[$key] = preg_match('/\d{2}\.\d{2}\.\d{4}$/', $value, $date) === 1 ? $date[0] : null;
            }
        }

        return Arr::except($values, [...self::SCHOOLING_HEAD, 'school_head_name']);
    }

    /**
     * Blatt für eine erziehungsberechtigte Person (Auflage 2192): ohne die andere Person, Notfallkontakte und interne Angaben;
     * Adresse, Telefon und Angaben zur Schule nur bei gleicher Adresse (Auflage 751) und ohne Schutz der Kontaktangaben (Auflage 2214).
     *
     * @param  array<string, string|bool|null>  $values
     * @return array<string, string|bool|null>
     */
    private static function forGuardian(TransitionStudent $student, array $values, int $position): array
    {
        $guardian = $student->guardians->firstWhere('position', $position);
        $hidden = ['external_ref', 'email', 'mobile_phone', 'emergency1_person', 'emergency1_phone', 'emergency2_person', 'emergency2_phone'];
        if ($guardian === null || ContactProtection::applies($student) || ! ChildAddress::visibleTo($guardian, $student)) {
            $hidden = [...$hidden, ...ChildAddress::FIELDS, 'address_type', 'country', 'moved_in_on', ...self::SCHOOLING];
        }
        // nur die eigenen Antworten: das Ergebnis würde jene der anderen Person verraten (#878, Auflage 2235)
        if ($guardian !== null) {
            $values['image_use'] = ImageConsent::own($guardian) ?? $values['image_use'] ?? null;
        }
        $other = 'guardian_'.($position === 1 ? 2 : 1).'_';

        return array_filter(Arr::except($values, $hidden), fn (string $key): bool => ! str_starts_with($key, $other), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Ohne Bemerkungen und ohne Hinweis auf Beilagen (Kachel vom 02.01.2027, #1081, UT13): Das Blatt geht immer an die neue Schule. Sie stehen
     * auf dem Blatt «Weitere Angaben».
     *
     * @return array<string, string|bool|null>
     */
    private function decisionValues(TransitionStudent $student, int $stage): array
    {
        $student->loadMissing(['municipality', 'transitionClass.school', 'transitionClass.teachers', 'placementDecisions', 'guardians', 'details', 'form', 'round']);
        $decision = $student->placementDecisions->firstWhere('stage', $stage);
        $gender = $student->details?->gender;
        $values = $this->head($student) + [
            // das laufende Schuljahr der Primarschule, ein Jahr vor dem Eintritt in die Sekundarschule
            'school_year' => SchoolYear::format($student->round->school_year_start - 1),
            'birth_year' => $student->born_on->format('Y'),
            'gender_female' => $gender === 'female',
            'gender_male' => $gender === 'male',
            'conversation_on' => null,
        ];
        foreach ([1, 2] as $position) {
            $guardian = $student->guardians->first(fn (TransitionGuardian $g): bool => $g->position === $position && $g->parental());
            // die zweite Zeile bleibt ohne zweite Person frei: sie kann von Hand ausgefüllt werden
            if ($guardian !== null || $position === 1) {
                $values["guardian_{$position}_first_name"] = $guardian?->first_name;
                $values["guardian_{$position}_last_name"] = $guardian?->last_name;
            }
        }
        if ($stage === 1) {
            $values += [
                'gymnasium' => (bool) $student->form?->is_registered_gymnasium,
                'private_school' => (bool) $student->form?->is_registered_private_school,
                'sport_school' => $student->form?->is_registered_sport_school ? 'X Sportschule' : null,
            ];
        } else {
            $values += ['school_head_name' => $decision?->school_head_name, 'secondary_teacher_name' => $decision?->secondary_teacher_name];
        }
        if ($decision === null) {
            return $values;
        }

        return array_merge(
            $values,
            FormPdf::divisions('division', $decision, ''),
            FormPdf::levels($decision),
            FormPdf::consent('', $decision),
            ['conversation_on' => FormPdf::conversationOn($decision)],
            // Ort und Datum fehlen, solange nichts erfasst ist: Das Feld ist dann von Hand auszufüllen
            array_filter([
                'decided_place_date' => FormPdf::placeDate($decision->decided_place, $decision->decided_on),
                'conversation_place_date' => FormPdf::placeDate($decision->conversation_place, $decision->conversation_held_on),
                'parents_place_date' => FormPdf::placeDate($decision->parents_declared_place, $decision->parents_declared_on),
            ], fn (?string $value): bool => $value !== null),
        );
    }

    /** @return array<string, string|bool|null> */
    private function specialNeedsValues(TransitionStudent $student): array
    {
        $student->loadMissing(['municipality', 'transitionClass.school', 'transitionClass.teachers', 'guardians', 'measures', 'form', 'round']);
        $form = $student->form;
        $values = $this->head($student);
        foreach ([1, 2] as $position) {
            $guardian = $student->guardians->first(fn (TransitionGuardian $g): bool => $g->position === $position && $g->parental());
            if ($guardian !== null || $position === 1) {
                $values["guardian_{$position}_first_name"] = $guardian?->first_name;
                $values["guardian_{$position}_last_name"] = $guardian?->last_name;
            }
        }
        $notes = [];
        $measures = $student->measures->groupBy('measure_type');
        foreach (MeasureType::cases() as $type) {
            $key = $type->value;
            $rows = $measures->get($key, new Collection);
            $measure = $rows->first();
            $values[$key] = $measure !== null;
            $values[$key.'_since'] = $measure?->started_in;
            $values[$key.'_person'] = $measure?->provider_name;
            foreach (['continue', 'suspend', 'complete'] as $recommendation) {
                $values[$key.'_'.$recommendation] = $measure?->recommendation === $recommendation;
            }
            // nähere Beschreibung und weitere Einträge derselben Art: im Formular gibt es je Art eine Zeile
            foreach ($rows as $index => $row) {
                $text = implode(', ', array_filter([$row->detail, ...($index > 0 ? [$row->started_in, $row->provider_name] : [])]));
                if ($text !== '') {
                    $notes[] = $type->label().': '.$text;
                }
            }
        }
        $values += [
            'measures_note' => implode("\n", $notes),
            'disadvantage_compensation' => (bool) $form?->disadvantage_compensation,
            'disadvantage_compensation_note' => $form?->disadvantage_compensation_note,
            'special_attention_note' => $form?->special_attention_note,
        ];

        return $values + array_filter([
            'teacher_place_date' => FormPdf::date($form?->special_needs_teacher_signed_on),
            'completeness_place_date' => FormPdf::date($form?->parents_confirmed_completeness_on),
            'records_access_place_date' => FormPdf::date($form?->records_access_acknowledged_on),
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * Personaldaten: alle Angaben der Gemeindeliste ausser AHV-Nummer und besonderen Angaben (K5). Beide stehen nie im Stand des
     * Codes (Auflagen 1423, 2193); die AHV-Nummer kommt nur auf Verlangen dazu (#1081); für die besonderen Angaben gibt es keine Felder (#847).
     *
     * @return array<string, string|bool|null>
     */
    private function personalValues(TransitionStudent $student): array
    {
        $student->loadMissing(['municipality', 'transitionClass.school', 'transitionClass.teachers', 'guardians', 'details', 'round']);
        $personal = $student->details->personal ?? [];
        $schooling = $student->details->schooling ?? [];
        $values = $this->head($student) + [
            'teacher_email' => $this->teachers($student)->pluck('email')->filter()->first(),
            'placement_requests_due' => FormPdf::date($student->round->placement_requests_due_on),
            'street_address' => $student->street_address,
            'postal_code' => $student->postal_code,
            'locality' => $student->locality,
            'phone' => $student->phone,
            'nationality' => ($personal['nationality_text'] ?? '') !== '' ? $personal['nationality_text'] : CodeNames::country($student->nationality_code),
            'first_language' => ($personal['first_language_text'] ?? '') !== '' ? $personal['first_language_text'] : CodeNames::language($student->first_language_code),
            'gender' => self::gender($student->details?->gender),
            'external_ref' => $student->external_ref,
        ];
        foreach (['salutation', 'title', 'call_name', 'all_given_names', 'email', 'mobile_phone', 'address_type', 'country', 'origin_country', 'place_of_origin',
            'moved_in_on', 'image_use', 'colloquial_language', 'emergency1_phone', 'emergency1_person', 'emergency2_phone', 'emergency2_person'] as $key) {
            $values[$key] = $personal[$key] ?? null;
        }
        foreach (['curriculum', 'division', 'curriculum_status', 'external_school', 'entry_on', 'kindergarten_entry_on', 'previous_school_location', 'bista_school_type'] as $key) {
            $values[$key] = $schooling[$key] ?? null;
        }
        foreach ([1, 2] as $position) {
            $values += self::guardianValues($student->guardians->firstWhere('position', $position), "guardian_{$position}_");
        }

        return $values;
    }

    /** @return array<string, string|bool|null> */
    private static function guardianValues(?TransitionGuardian $guardian, string $prefix): array
    {
        $details = is_array($guardian?->details) ? $guardian->details : [];
        $values = [
            'last_name' => $guardian?->last_name,
            'first_name' => $guardian?->first_name,
            'relationship' => $guardian?->relationship_type->label(),
            'email' => $guardian?->email,
            'mobile_phone' => $guardian?->mobile_phone,
            'gender' => self::gender($details['gender'] ?? null),
        ];
        foreach (['salutation', 'title', 'call_name', 'all_given_names', 'born_on', 'phone', 'work_phone', 'work_email', 'care_of', 'street_address', 'postal_code', 'locality', 'address_type'] as $key) {
            $values[$key] = $details[$key] ?? null;
        }
        foreach (['custody', 'correspondence'] as $key) {
            $values[$key.'_yes'] = ($details[$key] ?? null) === 'yes';
            $values[$key.'_no'] = ($details[$key] ?? null) === 'no';
        }

        return array_combine(array_map(fn (string $key): string => $prefix.$key, array_keys($values)), array_values($values));
    }

    /** @return array<string, string|bool|null> */
    private function head(TransitionStudent $student): array
    {
        $teachers = $this->teachers($student);

        return [
            'municipality' => $student->municipality->name,
            'school' => $student->schoolName(),
            'teacher_family_name' => $teachers->pluck('family_name')->implode(' / '),
            'teacher_given_name' => $teachers->pluck('given_name')->implode(' / '),
            'teacher_phone' => $teachers->pluck('phone')->filter()->first(),
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => FormPdf::date($student->born_on),
            'class' => $student->transitionClass?->name,
        ];
    }

    /** @return Collection<int, TransitionTeacher> */
    private function teachers(TransitionStudent $student): Collection
    {
        return ($student->transitionClass->teachers ?? new Collection)->sortBy(['family_name', 'given_name'])->values();
    }

    /**
     * Angaben der Schule aus den Einstellungen: Name (ohne Logo), Fusszeile, Adresse für Gesuche und Hinweis der Fördermassnahmen.
     *
     * @return array<string, string>
     */
    public static function schoolValues(): array
    {
        $school = RegistrySettings::school();
        $line = fn (array $parts): string => implode(', ', array_filter($parts, fn (string $part): bool => $part !== ''));

        return array_filter([
            'header_name' => DocumentLogo::current() === null ? $school['name'] : '',
            'header_legend' => self::LEGEND,
            'header_address' => $line([$school['name'], $school['office'], $school['street'], $school['locality']]),
            'header_contact' => $line([$school['phone'], $school['email'], $school['website']]),
            'header_requests' => 'Gut begründete Wünsche schriftlich an die '.($school['office'] !== '' ? $school['office'].' der '.$school['name'] : $school['name']).' senden.',
            'header_special_needs_note' => 'Der '.$school['name'].' liegen die bei der Primarschule hinterlegten Angaben noch nicht vor.',
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * @param  Layout  $layout
     * @return Layout
     */
    private static function withLogo(array $layout): array
    {
        return ['logo' => DocumentLogo::current()] + $layout;
    }

    private static function gender(mixed $value): ?string
    {
        return match ($value) {
            'female' => 'weiblich',
            'male' => 'männlich',
            'diverse' => 'divers',
            default => null,
        };
    }
}
