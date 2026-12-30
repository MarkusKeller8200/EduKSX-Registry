<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Mail\MailSettingsChangedMail;
use App\Models\FormTemplate;
use App\Models\SignedOriginal;
use App\Support\Organization;
use App\Transition\CurrentRound;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormExample;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\Form\Templates\StandardForms;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Übertritt › Übertrittsformulare (#933, U146): die vier Formulare V8 ansehen, als PDF hochladen, Felder platzieren, freigeben. Recht
 * `transition_rounds.write` (Route); Bearbeiten und Entwürfe nur mit `settings.write`, Hochladen und Freigeben mit frischem zweitem
 * Faktor (Route). Keine Angaben zu Kindern: Vorschau nur mit erfundenen Werten.
 */
class FormTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $canEdit = self::canEdit($request);
        $forms = [];
        foreach (FormCatalog::inUse() as $slug => $document) {
            [$title, $text] = FormCatalog::TITLES[$document];
            $current = FormTemplates::current($document);
            $draft = $canEdit ? FormTemplates::draft($document) : null;
            $forms[] = [
                'slug' => $slug,
                'title' => $title,
                'text' => $text,
                'version' => self::version($current),
                'news' => $canEdit && StandardForms::news($document) !== null,
                'fields' => count(FormTemplates::placement($current, $document)['fields']),
                'draft' => $draft === null ? null : ['open' => count(FormLayout::open($document, FormTemplates::placement($draft)))],
            ];
        }

        return Inertia::render('verwaltung/formulare/index', ['forms' => $forms, 'can_edit' => $canEdit, 'school_year' => CurrentRound::find()?->schoolYearLabel('lang')]);
    }

    public function show(Request $request, string $form): Response
    {
        $document = self::document($form);
        $canEdit = self::canEdit($request);
        $current = FormTemplates::current($document);
        $draft = $canEdit ? FormTemplates::draft($document) : null;
        $shown = $draft ?? $current;
        $placement = FormTemplates::placement($shown, $document);
        $entries = [];
        $standard = FormCatalog::entries($document);
        $spots = FormLayout::standard($document);
        foreach (FormCatalog::all($document) as $id => $entry) {
            // Felder neuer Ausgaben nur auf einem Formular, das sie kennt (#977)
            if (! isset($standard[$id]) && ! isset($placement['fields'][$id]) && ! in_array($id, $placement['omitted'], true)) {
                continue;
            }
            // das V8 hat dafür keine Stelle: oben links, zum Verschieben
            $spots['fields'][$id] ??= ['page' => $entry['page'], 'x' => 20.0, 'y' => 20.0, 'w' => $entry['kind'] === 'box' ? 3.7 : 60.0, 'h' => $entry['kind'] === 'box' ? 3.7 : 5.0];
            $entries[] = ['id' => (string) $id] + array_intersect_key($entry, array_flip(['key', 'page', 'kind', 'label', 'group', 'required']));
        }
        $signatures = [];
        foreach (FormsV8::signatures($document) as $key => $box) {
            $signatures[$key] = $box['label'];
        }

        $versions = FormTemplates::versions($document);
        $printed = FormTemplates::printed($versions);
        $stored = $this->storedSheets($request, $document);

        return Inertia::render('verwaltung/formulare/show', [
            'school_year' => CurrentRound::find()?->schoolYearLabel('lang'),
            'form' => ['slug' => $form, 'title' => FormCatalog::TITLES[$document][0], 'text' => FormCatalog::TITLES[$document][1]],
            'entries' => $entries,
            'signatures' => $signatures,
            'placement' => self::json($placement),
            'standard' => self::json($spots),
            'code_size' => ['w' => FormLayout::CODE_WIDTH, 'h' => FormLayout::CODE_HEIGHT],
            'minimum' => FormLayout::MIN,
            'current' => self::version($current),
            // neue Ausgabe des Standards (#962)
            'news' => $canEdit ? StandardForms::news($document) : null,
            'draft' => $draft === null ? null : ['id' => $draft->id, 'lock' => $draft->lock_version, 'own' => $draft->ownBackground(), 'updated_at' => $draft->updated_at?->toIso8601String()],
            'background' => $shown === null || ! $shown->ownBackground() ? 'standard' : $shown->id,
            'versions' => $versions->map(fn (FormTemplate $version): array => (array) self::version($version) + [
                'current' => $version->id === $current?->id,
                // Ausgabe von EduKSX, mit der Blätter gedruckt sind (Auflage 2357)
                'locked' => $version->edition !== null && in_array($version->sha256, $printed, true),
                // unterschriebene Blätter im Original, die beim Löschen der Fassung bleiben (Auflage 2440)
                'stored' => $stored[$version->id] ?? 0,
            ])->values()->all(),
            'can_edit' => $canEdit,
            // ZE1 und ZE2 dürfen nicht auf die Fördermassnahmen hinweisen (Auflage 2190)
            'decision' => in_array($document, [DocumentCodes::FIRST_DECISION, DocumentCodes::SECOND_DECISION], true),
            'max_bytes' => FormBackground::MAX_BYTES,
        ]);
    }

    /** Hintergrund ohne Einträge, für den Editor. */
    public function background(Request $request, string $form, string $version): HttpResponse
    {
        $template = $version === 'standard' ? null : self::find($request, self::document($form), $version);
        if ($template === null || ! $template->ownBackground()) {
            return self::pdf((string) file_get_contents(base_path(FormsV8::layouts(self::document($form))[0]['template'])), 'Hintergrund.pdf');
        }

        return self::pdf($template->background(), 'Hintergrund.pdf');
    }

    /** Vorschau einer Fassung mit erfundenen Angaben, mit `leer` ohne. */
    public function preview(Request $request, FormsV8 $forms, string $form, string $version): HttpResponse
    {
        $document = self::document($form);
        $template = match ($version) {
            'standard' => null,
            'aktuell' => FormTemplates::current($document),
            default => self::find($request, $document, $version),
        };
        $blank = $request->boolean('leer');

        return self::pdf($forms->exampleBytes(FormTemplates::layouts($document, $template), $blank ? [] : FormExample::values($document), FormExample::CODE), FormCatalog::TITLES[$document][0].' (Vorschau).pdf');
    }

    /** Vorschau einer neuen Ausgabe des Standards mit erfundenen Angaben (#962) */
    public function editionPreview(FormsV8 $forms, string $form, int $edition): HttpResponse
    {
        $document = self::document($form);
        abort_unless($edition === StandardForms::latest($document), 404);
        ['background' => $background, 'placement' => $placement] = StandardForms::edition($document, $edition);

        return self::pdf($forms->exampleBytes(FormTemplates::onBackground(FormLayout::layouts($document, $placement), fn (): string => $background), FormExample::values($document), FormExample::CODE), FormCatalog::TITLES[$document][0].' (Vorschau).pdf');
    }

    /** Neue Ausgabe des Standards als Entwurf übernehmen; sie gilt erst nach der Freigabe. */
    public function take(FormTemplates $templates, string $form, int $edition): RedirectResponse
    {
        $document = self::document($form);
        self::assertNews($document, $edition);
        self::log($templates->take($document, $edition), 'taken');

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Neues Standardformular als Entwurf übernommen. Es gilt erst nach der Freigabe.');
    }

    /** Bisheriges Formular behalten: der Hinweis erscheint erst mit der nächsten Ausgabe wieder. */
    public function keep(string $form, int $edition): RedirectResponse
    {
        $document = self::document($form);
        self::assertNews($document, $edition);
        StandardForms::decided($document, $edition);
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['form.template'], 'template' => $document, 'change' => 'standard_kept', 'edition' => $edition]);

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Das bisherige Formular bleibt.');
    }

    private static function assertNews(string $document, int $edition): void
    {
        if (StandardForms::news($document) !== $edition) {
            throw ValidationException::withMessages(['layout' => FormTemplates::STALE]);
        }
    }

    /** Vorschau der noch nicht gespeicherten Stellen; speichert nichts. */
    public function draftPreview(Request $request, FormsV8 $forms, string $form): HttpResponse
    {
        $document = self::document($form);
        $shown = FormTemplates::draft($document) ?? FormTemplates::current($document);
        $layouts = FormLayout::layouts($document, FormTemplates::keepLabels(FormLayout::clean($document, $request->input('layout')), $shown));
        if ($shown?->ownBackground()) {
            $layouts = FormTemplates::onBackground($layouts, $shown->background(...));
        }

        return self::pdf($forms->exampleBytes($layouts, FormExample::values($document), FormExample::CODE), FormCatalog::TITLES[$document][0].' (Vorschau).pdf');
    }

    public function upload(Request $request, FormTemplates $templates, string $form): RedirectResponse
    {
        $document = self::document($form);
        $request->validate([
            'file' => ['required', 'file', 'max:'.intdiv(FormBackground::MAX_BYTES, 1024)],
            'layout' => ['required', 'string', 'max:200000'],
            'lock' => ['nullable', 'integer', 'min:0'],
            'draft' => ['nullable', 'uuid'],
        ], ['file.*' => 'Wählen Sie ein PDF bis 5 MB.']);
        $layout = FormLayout::clean($document, json_decode((string) $request->input('layout'), true));
        try {
            $background = FormBackground::normalize((string) $request->file('file')?->getContent());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        self::log($templates->upload($document, $background, $layout, self::lock($request), self::seen($request)), 'uploaded');

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Datei als Entwurf übernommen.');
    }

    public function save(Request $request, FormTemplates $templates, string $form): RedirectResponse
    {
        $document = self::document($form);
        $request->validate(['basis' => ['nullable', 'uuid'], 'draft' => ['nullable', 'uuid']]);
        $templates->save($document, FormLayout::clean($document, $request->input('layout')), self::lock($request), self::seen($request), $request->input('basis'));

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Entwurf gespeichert.');
    }

    public function release(Request $request, FormTemplates $templates, string $form): RedirectResponse
    {
        $document = self::document($form);
        $draft = FormTemplates::draft($document);
        $request->validate(['lock' => ['required', 'integer', 'min:0'], 'draft' => ['required', 'uuid']] + ($draft?->ownBackground() && $draft->id === self::seen($request) ? [
            // die Software sieht nicht, was auf dem Blatt steht (Auflagen 2331, 2337)
            'blank' => ['accepted'],
            'questions' => ['accepted'],
        ] : []), ['accepted' => 'Bitte bestätigen Sie diesen Punkt.']);
        self::log($templates->release($document, (int) $request->integer('lock'), (string) self::seen($request)), 'released');
        MailSettingsChangedMail::notify();

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Formular freigegeben. Es gilt ab sofort.');
    }

    public function discard(Request $request, FormTemplates $templates, string $form): RedirectResponse
    {
        $document = self::document($form);
        $request->validate(['lock' => ['required', 'integer', 'min:0'], 'draft' => ['required', 'uuid']]);
        self::log($templates->discard($document, (int) $request->integer('lock'), (string) self::seen($request)), 'discarded');

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Entwurf verworfen.');
    }

    public function restore(Request $request, FormTemplates $templates, string $form, string $version): RedirectResponse
    {
        $document = self::document($form);
        self::log($templates->restore($document, $version === 'standard' ? null : self::find($request, $document, $version)), 'restored');
        MailSettingsChangedMail::notify();

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', $version === 'standard' ? 'Es gilt wieder der Standard.' : 'Die frühere Fassung gilt wieder.');
    }

    public function withdraw(Request $request, FormTemplates $templates, string $form, string $version): RedirectResponse
    {
        $template = self::find($request, self::document($form), $version);
        $sha = $template->sha256;
        foreach ($templates->withdraw($template) as $deleted) {
            self::log($deleted, 'withdrawn', $sha);
        }

        return redirect()->route('verwaltung.formulare.show', $form)->with('status', 'Fassung gelöscht.');
    }

    private static function document(string $form): string
    {
        return FormCatalog::inUse()[$form] ?? abort(404);
    }

    private static function find(Request $request, string $document, string $id): FormTemplate
    {
        $template = FormTemplate::query()->where('document', $document)->find($id, FormTemplate::COLUMNS) ?? abort(404);
        // Entwürfe sieht nur, wer sie bearbeiten darf (Auflage 2338); zurückgezogene niemand mehr
        abort_if($template->withdrawn_at !== null || ($template->version === null && ! self::canEdit($request)), 404);

        return $template;
    }

    private static function canEdit(Request $request): bool
    {
        return AccountRights::granted($request->user(), 'settings.write');
    }

    private static function lock(Request $request): ?int
    {
        $lock = $request->input('lock');

        return is_numeric($lock) ? (int) $lock : null;
    }

    /**
     * Unterschriebene Blätter im Original je Fassung (Auflage 2440); bei den Fördermassnahmen nur mit dem Recht dafür (Auflage 632).
     *
     * @return array<string, int>
     */
    private function storedSheets(Request $request, string $document): array
    {
        if ($document === DocumentCodes::SPECIAL_NEEDS && $request->user()?->can('transition_students.read_special_needs') !== true) {
            return [];
        }

        return SignedOriginal::query()->join('document_codes', 'document_codes.id', '=', 'signed_originals.document_code_id')
            ->where('signed_originals.document', $document)->whereNotNull('document_codes.form_template_id')
            ->groupBy('document_codes.form_template_id')->selectRaw('document_codes.form_template_id as template, count(*) as sheets')
            ->toBase()->pluck('sheets', 'template')->map(fn (mixed $n): int => (int) $n)->all();
    }

    /** Entwurf, den die Seite zeigt (#940) */
    private static function seen(Request $request): ?string
    {
        $draft = $request->input('draft');

        return is_string($draft) ? $draft : null;
    }

    /** @return array{id: string, number: int|null, own: bool, edition: int|null, adapted: bool, moved: bool, withdrawn: bool, released_at: string|null}|null */
    private static function version(?FormTemplate $template): ?array
    {
        return $template === null ? null : [
            'id' => $template->id,
            'number' => $template->version,
            'own' => $template->ownBackground(),
            'edition' => $template->edition,
            'adapted' => $template->adapted,
            'moved' => $template->layout !== null,
            'withdrawn' => $template->withdrawn_at !== null,
            'released_at' => $template->released_at?->toIso8601String(),
        ];
    }

    /**
     * Leere Listen als Objekte, damit der Browser immer dieselbe Form erhält.
     *
     * @param  array{fields: array<string, mixed>, signatures: array<string, mixed>, code: array<int, mixed>, omitted: list<string>}  $placement
     * @return array<string, mixed>
     */
    private static function json(array $placement): array
    {
        return ['fields' => (object) $placement['fields'], 'signatures' => (object) $placement['signatures'], 'code' => (object) $placement['code'], 'omitted' => $placement['omitted']];
    }

    /** Nachweis ohne Inhalt (Auflage 2338). */
    private static function log(FormTemplate $template, string $change, ?string $sha = null): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['form.template'], 'template' => $template->document, 'change' => $change, 'version_id' => $template->id, 'sha256' => $sha ?? $template->sha256]);
    }

    private static function pdf(string $bytes, string $name): HttpResponse
    {
        return new HttpResponse($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('ö', 'oe', $name).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
