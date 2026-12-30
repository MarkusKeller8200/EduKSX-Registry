<?php

namespace App\Standards;

use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\TemplateStore;
use App\Mail\MailSettingsChangedMail;
use App\Models\LetterTemplate;
use App\Models\TitleImage;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Support\TitlePictures;
use App\Transition\Form\Templates\FormBackground;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use App\Transition\LevelSubject;
use App\Transition\SchoolModel;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Standardwerte als Datei ausgeben und einlesen (#963). Enthalten sein kann nur, was `StandardCatalog` nennt, dazu eigene
 * Korrespondenzvorlagen und eigene Übertrittsformulare; keine Zugänge, Angaben der Schule, Konten oder Personen (Auflage 2358). Was
 * jemand einliest, zählt als Anpassung der Schule, nie als Standard von EduKSX (Auflage 2360).
 *
 * @phpstan-import-type StandardItem from StandardCatalog
 * @phpstan-import-type FileItem from StandardFile
 *
 * @phpstan-type ExportEntry array{id: string, section: string, group: string, label: string, state: string, review: bool, stamp: string, preview: string|null, fields: list<array{label: string, value: string}>}
 * @phpstan-type ImportEntry array{id: string, section: string, group: string, label: string, status: string, reason: string|null, approval: bool, draft: bool, stamp: string, fields: list<array{label: string, file: string, own: string|null}>, value: mixed}
 */
final class StandardTransfer
{
    public const LETTERS = 'letters';

    public const FORMS = 'forms';

    /** eigene Titelbilder (#964) */
    public const IMAGES = 'images';

    public const SECTIONS = [self::IMAGES => 'Eigene Titelbilder', self::LETTERS => 'Eigene Korrespondenzvorlagen', self::FORMS => 'Übertrittsformulare'];

    public const NEW = 'new';

    public const CHANGED = 'changed';

    public const UNCHANGED = 'unchanged';

    /** im Zielsystem angepasst, bleibt ohne ausdrückliche Wahl */
    public const CUSTOMIZED = 'customized';

    public const REJECTED = 'rejected';

    public function __construct(
        private readonly Settings $settings,
        private readonly Standards $standards,
        private readonly TemplateStore $documents,
        private readonly FormTemplates $forms,
    ) {}

    /** @return list<array{key: string, label: string}> */
    public static function sections(): array
    {
        $sections = [];
        foreach (array_map(fn (array $section): string => $section[0], StandardCatalog::SECTIONS) + self::SECTIONS as $key => $label) {
            $sections[] = ['key' => $key, 'label' => $label];
        }

        return $sections;
    }

    /**
     * Was sich ausgeben lässt; eigene Texte und Formulare muss die Person zuerst ansehen (`review`).
     *
     * @param  bool  $forms  darf die Übertrittsformulare bearbeiten
     * @return list<ExportEntry>
     */
    public function exportable(bool $forms): array
    {
        $entries = [];
        foreach ($this->entries($forms) as $entry) {
            unset($entry['data']);
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @param  array<string, string>  $stamps  Prüfwert je gewählter ID, wie die Seite sie gezeigt hat
     *
     * @throws ValidationException
     */
    public function export(array $stamps, bool $forms, bool $confirmed, bool $picturesConfirmed = false): string
    {
        $entries = array_intersect_key($this->entries($forms), $stamps);
        foreach ($stamps as $id => $stamp) {
            // sonst stünde etwas in der Datei, das niemand angesehen hat (Auflage 2359)
            if (! isset($entries[$id]) || ! hash_equals($entries[$id]['stamp'], $stamp)) {
                throw ValidationException::withMessages(['items' => 'Ein Eintrag hat sich inzwischen geändert. Bitte laden Sie die Seite neu und sehen Sie ihn nochmals an.']);
            }
        }
        if (! $confirmed && in_array(true, array_column($entries, 'review'), true)) {
            throw ValidationException::withMessages(['confirmed' => 'Bitte bestätigen Sie, dass die Datei keine Personendaten enthält.']);
        }
        if (! $picturesConfirmed && in_array(self::IMAGES, array_column($entries, 'section'), true)) {
            throw ValidationException::withMessages(['pictures' => 'Bitte bestätigen Sie, dass auf den Bildern keine Person erkennbar ist und Ihre Schule sie weitergeben darf.']);
        }
        $items = array_map(fn (array $entry): array => $entry['data'], $entries);
        // Hintergrund erst jetzt laden, nur für gewählte Formulare
        foreach ($items as $id => $data) {
            if (isset($data['image'])) {
                $items[$id] = ['image' => TitleImage::query()->whereKey($data['image']->id)->value('content')] + $data;
            }
            if (isset($data['template'])) {
                $template = $data['template'];
                if ($template->ownBackground() && strlen($template->background()) > FormBackground::MAX_BYTES) {
                    throw ValidationException::withMessages(['items' => "Das PDF von «{$entries[$id]['label']}» ist grösser als 5 MB und lässt sich nicht als Datei weitergeben."]);
                }
                $items[$id] = ['background' => $template->ownBackground() ? base64_encode($template->background()) : null, 'layout' => FormTemplates::placement($template)];
            }
        }
        try {
            $file = StandardFile::encode($items);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }
        SecurityLog::record('standards.exported', Organization::id(), ['items' => array_keys($items), 'sha256' => hash('sha256', $file)]);

        return $file;
    }

    /**
     * Was die Datei hier bewirken würde; speichert nichts.
     *
     * @param  string|null  $only  nur dieser Eintrag
     * @return array{version: string, created_on: string, items: list<ImportEntry>}
     *
     * @throws ValidationException
     */
    public function preview(string $content, bool $forms, ?string $only = null): array
    {
        try {
            $file = StandardFile::decode($content);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['content' => $e->getMessage()]);
        }
        // jedes Bild wird neu geschrieben: Anzahl begrenzen, bevor der Server rechnet
        if (count(array_filter(array_keys($file['items']), fn (string $id): bool => str_starts_with($id, 'picture:'))) > TitleImage::MAX_IMAGES) {
            throw ValidationException::withMessages(['content' => 'Die Datei enthält mehr als '.TitleImage::MAX_IMAGES.' Bilder.']);
        }
        $catalog = StandardCatalog::items();
        $entries = [];
        foreach ($only === null ? $file['items'] : array_intersect_key($file['items'], [$only => true]) as $id => $data) {
            $entries[] = match (true) {
                isset($catalog[$id]) => $this->setting($catalog[$id], $data),
                str_starts_with($id, 'picture:') => $this->picture($id, $data),
                str_starts_with($id, 'letter:') => $this->letter($id, $data),
                str_starts_with($id, 'form:') => $this->form($id, $data, $forms),
                default => self::rejected($id, '', '', 'Unbekannter Eintrag', 'Diese Installation kennt den Eintrag nicht.'),
            };
        }

        return ['version' => $file['version'], 'created_on' => $file['created_on'], 'items' => $entries];
    }

    /**
     * Gewählte Einträge übernehmen.
     *
     * @param  array<string, string>  $stamps  Prüfwert je gewählter ID aus der Vorschau
     * @return array{changed: int, drafts: int}
     *
     * @throws ValidationException
     */
    public function import(string $content, array $stamps, bool $forms, ?string $actorId, bool $picturesConfirmed = false): array
    {
        $entries = array_filter(array_column($this->preview($content, $forms)['items'], null, 'id'), fn (array $entry): bool => isset($stamps[$entry['id']]));
        if (count($entries) !== count($stamps) || array_any($entries, fn (array $entry): bool => ! hash_equals($entry['stamp'], $stamps[$entry['id']])
            || ! in_array($entry['status'], [self::NEW, self::CHANGED, self::CUSTOMIZED], true))) {
            throw ValidationException::withMessages(['take' => 'Inzwischen hat sich hier etwas geändert. Bitte prüfen Sie die Datei nochmals.']);
        }
        $catalog = StandardCatalog::items();
        $items = array_intersect_key($catalog, $entries);
        $values = array_merge([], ...array_map(fn (string $id): array => (array) $entries[$id]['value'], array_keys($items)));
        // alles prüfen, was die Auswahl als Ganzes betrifft, bevor etwas gespeichert ist
        $this->assertSubjects($values);
        $letters = count(array_filter($entries, fn (array $entry): bool => $entry['section'] === self::LETTERS && $entry['status'] === self::NEW));
        if ($letters > 0 && LetterTemplate::query()->count() + $letters > TemplateStore::MAX_OWN) {
            throw ValidationException::withMessages(['take' => 'Mehr als '.TemplateStore::MAX_OWN.' eigene Vorlagen sind nicht möglich. Wählen Sie weniger oder löschen Sie zuerst eine.']);
        }
        $pictures = count(array_filter($entries, fn (array $entry): bool => $entry['section'] === self::IMAGES));
        if ($pictures > 0 && ! $picturesConfirmed) {
            throw ValidationException::withMessages(['pictures' => 'Bitte bestätigen Sie, dass auf den Bildern keine Person erkennbar ist und Ihre Schule sie verwenden darf.']);
        }
        if ($pictures > 0 && TitleImage::query()->count() + $pictures > TitleImage::MAX_IMAGES) {
            throw ValidationException::withMessages(['take' => 'Mehr als '.TitleImage::MAX_IMAGES.' eigene Titelbilder sind nicht möglich. Wählen Sie weniger oder löschen Sie zuerst eines.']);
        }
        $done = [];
        try {
            return $this->store($entries, $items, $values, $actorId, $done);
        } catch (ValidationException $e) {
            if ($done !== []) {
                throw ValidationException::withMessages(['take' => count($done).' von '.count($entries).' Einträgen sind übernommen, danach ist ein Fehler aufgetreten: '.$e->getMessage()]);
            }
            throw $e;
        } finally {
            if ($done !== []) {
                SecurityLog::record('standards.imported', Organization::id(), ['items' => $done, 'sha256' => hash('sha256', $content)]);
            }
        }
    }

    /**
     * @param  array<string, ImportEntry>  $entries
     * @param  array<string, StandardItem>  $items
     * @param  array<string, mixed>  $values
     * @param  list<string>  $done  IDs der gespeicherten Einträge, auch wenn danach etwas scheitert
     * @return array{changed: int, drafts: int}
     */
    private function store(array $entries, array $items, array $values, ?string $actorId, array &$done): array
    {
        $changed = 0;
        if ($items !== []) {
            $keys = array_merge(...array_column($items, 'keys'));
            $before = array_combine($keys, array_map($this->settings->get(...), $keys));
            try {
                $this->standards->import($items, $values, $before, $actorId);
            } finally {
                // Dokumente speichern einzeln: Was vor einem Fehler lag, gilt
                foreach ($items as $id => $item) {
                    if (array_all($item['keys'], fn (string $key): bool => $this->settings->get($key) === $values[$key])) {
                        $done[] = $id;
                        $changed++;
                    }
                }
            }
        }
        $drafts = 0;
        foreach ($entries as $id => $entry) {
            if ($entry['section'] === self::LETTERS) {
                $this->saveLetter($entry['value'], $actorId);
                $done[] = $id;
                $changed++;
            } elseif ($entry['section'] === self::IMAGES) {
                $this->savePicture($entry['value'], $actorId);
                $done[] = $id;
                $changed++;
            } elseif ($entry['section'] === self::FORMS) {
                $draft = $this->forms->import($entry['value']['document'], $entry['value']['background'], $entry['value']['layout']);
                SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['form.template'], 'template' => $draft->document, 'change' => 'imported', 'version_id' => $draft->id, 'sha256' => $draft->sha256]);
                $done[] = $id;
                $drafts++;
            }
        }

        return ['changed' => $changed, 'drafts' => $drafts];
    }

    /** @return array<string, array{id: string, section: string, group: string, label: string, state: string, review: bool, stamp: string, preview: string|null, fields: list<array{label: string, value: string}>, data: array<string, mixed>}> */
    private function entries(bool $forms): array
    {
        /** @var array<string, array{id: string, section: string, group: string, label: string, state: string, review: bool, stamp: string, preview: string|null, fields: list<array{label: string, value: string}>, data: array<string, mixed>}> $entries */
        $entries = [];
        /**
         * @param  list<array{label: string, value: string}>  $fields
         * @param  array<string, mixed>  $data
         */
        $add = function (string $id, string $section, string $group, string $label, string $state, bool $review, array $fields, array $data, mixed $stamp, ?string $preview = null) use (&$entries): void {
            $entries[$id] = compact('id', 'section', 'group', 'label', 'state', 'review', 'preview', 'fields', 'data') + ['stamp' => StandardSettings::hash($stamp)];
        };
        foreach (StandardCatalog::items() as $id => $item) {
            $state = $this->standards->state($item);
            if ($state === Standards::STANDARD) {
                $add($id, $item['section'], $item['group'], $item['label'], $state, false, [], ['standard' => true], [$state]);

                continue;
            }
            $values = [];
            foreach ($item['keys'] as $key) {
                $values[$key] = $this->settings->get($key);
            }
            if ($item['section'] === StandardCatalog::PICTURES && TitlePictures::imageId((string) $values[$item['keys'][0]]) !== null) {
                continue;   // geht mit dem Bild, siehe unten
            }
            $add($id, $item['section'], $item['group'], $item['label'], $state, array_any($item['keys'], $this->isText(...)), array_map(
                fn (string $key): array => ['label' => $this->standards->fieldLabel($item, $key), 'value' => $this->standards->show($key, $values[$key])], $item['keys'],
            ), ['values' => $values], [$state, $values]);
        }
        // Bilddaten erst für gewählte Bilder laden
        foreach (TitleImage::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'sha256', 'animated']) as $image) {
            $pages = TitlePictures::pagesWith($image);
            $data = ['name' => $image->name, 'animated' => $image->animated, 'pages' => $pages];
            $add('picture:'.substr(hash('sha256', $image->id), 0, 16), self::IMAGES, '', $image->name, Standards::CUSTOMIZED, true, [
                ['label' => 'Seiten', 'value' => TitlePictures::names($pages)],
            ], $data + ['image' => $image], [$data, $image->sha256], TitleImage::urlOf($image->id, $image->sha256));
        }
        foreach (LetterTemplate::query()->orderBy('label')->get() as $letter) {
            $data = ['label' => $letter->label, 'recipients' => $letter->recipients, 'body' => $letter->body];
            $add(self::letterId($letter->label), self::LETTERS, '', $letter->label, Standards::CUSTOMIZED, true, [
                ['label' => 'Name', 'value' => $letter->label], ['label' => 'Empfänger', 'value' => $letter->recipients], ['label' => 'Text', 'value' => $letter->body],
            ], $data, $data);
        }
        foreach ($forms ? FormCatalog::inUse() : [] as $slug => $document) {
            $current = FormTemplates::current($document);
            if ($current !== null && ($current->ownBackground() || $current->layout !== null)) {
                $add('form:'.$document, self::FORMS, '', FormCatalog::TITLES[$document][0], Standards::CUSTOMIZED, true, [], ['template' => $current], [$current->id, $current->sha256], "/verwaltung/formulare/{$slug}/vorschau/aktuell.pdf?leer=1");
            }
        }

        return $entries;
    }

    /**
     * @param  StandardItem  $item
     * @param  FileItem  $data
     * @return ImportEntry
     */
    private function setting(array $item, array $data): array
    {
        $state = $this->standards->state($item);
        $reject = fn (string $reason): array => self::rejected($item['id'], $item['section'], $item['group'], $item['label'], $reason);
        if ($state === Standards::LOCKED) {
            return $reject('Der Server gibt den Wert vor.');
        }
        $own = array_combine($item['keys'], array_map($this->settings->get(...), $item['keys']));
        $standard = array_combine($item['keys'], array_map(fn (string $key): mixed => $this->settings->definition($key)->defaultValue(), $item['keys']));
        if (($data['standard'] ?? null) === true) {
            $values = $standard;
        } else {
            $given = $data['values'] ?? null;
            if (! is_array($given) || array_diff_key($given, $own) !== [] || array_diff_key($own, $given) !== []) {
                return $reject('Die Angaben passen nicht zu dieser Version von EduKSX-Registry.');
            }
            try {
                $values = array_combine($item['keys'], array_map(fn (string $key): mixed => StandardRules::check($item, $key, $given[$key]), $item['keys']));
            } catch (InvalidArgumentException $e) {
                return $reject($e->getMessage());
            }
        }

        return [
            'id' => $item['id'], 'section' => $item['section'], 'group' => $item['group'], 'label' => $item['label'],
            'status' => match (true) {
                $values === $own => self::UNCHANGED,
                $state === Standards::CUSTOMIZED => self::CUSTOMIZED,
                default => self::CHANGED,
            },
            'reason' => null, 'approval' => $item['approval'], 'draft' => false,
            'stamp' => StandardSettings::hash([$own, $values]),
            'fields' => array_map(fn (string $key): array => ['label' => $this->standards->fieldLabel($item, $key), 'file' => $this->standards->show($key, $values[$key]), 'own' => $this->standards->show($key, $own[$key])], $item['keys']),
            'value' => $values,
        ];
    }

    /**
     * @param  FileItem  $data
     * @return ImportEntry
     */
    private function letter(string $id, array $data): array
    {
        $value = [];
        foreach (['label', 'recipients', 'body'] as $field) {
            $text = $data[$field] ?? null;
            $value[$field] = is_string($text) ? trim(str_replace(["\r\n", "\r"], "\n", $text)) : '';
        }
        $label = mb_substr($value['label'], 0, LetterTemplate::MAX_LABEL);
        $problem = LetterTemplate::problem($value['label'], $value['recipients']) ?? DocumentTemplates::letterProblem($value['body']);
        if ($problem === null && in_array(mb_strtolower($value['label']), array_map(mb_strtolower(...), array_column(DocumentTemplateCatalog::all(), 'label')), true)) {
            $problem = 'Eine mitgelieferte Vorlage heisst gleich.';
        }
        // sonst käme freier Text als ID ins Protokoll, und zwei Einträge mit gleichem Namen überschrieben sich (Auflage 2361)
        if ($problem === null && $id !== self::letterId($value['label'])) {
            $problem = 'Der Eintrag passt nicht zu seinem Namen.';
        }
        if ($problem !== null) {
            return self::rejected($id, self::LETTERS, '', $label === '' ? 'Vorlage ohne Namen' : $label, $problem);
        }
        $existing = self::existing($value['label']);
        $own = $existing === null ? null : ['label' => $existing->label, 'recipients' => $existing->recipients, 'body' => $existing->body];

        return [
            'id' => $id, 'section' => self::LETTERS, 'group' => '', 'label' => $label,
            'status' => $own === null ? self::NEW : ($own === $value ? self::UNCHANGED : self::CUSTOMIZED),
            'reason' => null, 'approval' => false, 'draft' => false, 'stamp' => StandardSettings::hash([$own, $value]),
            'fields' => [
                ['label' => 'Empfänger', 'file' => $value['recipients'], 'own' => $own['recipients'] ?? null],
                ['label' => 'Text', 'file' => $value['body'], 'own' => $own['body'] ?? null],
            ],
            'value' => $value,
        ];
    }

    /**
     * @param  FileItem  $data
     * @return ImportEntry
     */
    private function form(string $id, array $data, bool $allowed): array
    {
        $document = substr($id, strlen('form:'));
        $label = FormCatalog::TITLES[$document][0] ?? null;
        $reject = fn (string $reason): array => self::rejected($id, self::FORMS, '', $label ?? 'Unbekanntes Formular', $reason);
        if ($label === null || ! in_array($document, FormCatalog::inUse(), true)) {
            return $reject('Ihre Schule verwendet dieses Formular nicht.');
        }
        if (! $allowed) {
            return $reject('Dafür fehlt Ihnen das Recht, Übertrittsformulare zu bearbeiten.');
        }
        if (FormTemplates::draft($document) !== null) {
            return $reject('Es gibt schon einen Entwurf. Geben Sie ihn zuerst frei oder verwerfen Sie ihn.');
        }
        try {
            $layout = FormLayout::clean($document, $data['layout'] ?? null);
            $background = $data['background'] ?? null;
            $sha256 = null;
            if ($background === null) {
                // Beschriftungen gehören zum Hintergrund einer neuen Ausgabe (#977)
                unset($layout['labels']);
            }
            if ($background !== null) {
                $bytes = is_string($background) ? base64_decode($background, true) : false;
                // Prüfsumme der Datei: Das Bereinigen ergibt bei jedem Durchlauf andere Bytes
                $sha256 = hash('sha256', (string) $bytes);
                $background = FormBackground::normalize((string) $bytes);
            }
        } catch (ValidationException|InvalidArgumentException $e) {
            return $reject($e->getMessage());
        }
        $current = FormTemplates::current($document);
        $own = $current !== null && ($current->ownBackground() || $current->layout !== null);
        $same = $current?->sha256 === $sha256 && FormTemplates::placement($current, $document) == $layout;

        return [
            'id' => $id, 'section' => self::FORMS, 'group' => '', 'label' => $label,
            'status' => $same ? self::UNCHANGED : ($own ? self::CUSTOMIZED : self::CHANGED),
            'reason' => null, 'approval' => false, 'draft' => true,
            'stamp' => StandardSettings::hash([$current?->id, $data]), 'fields' => [],
            'value' => ['document' => $document, 'background' => $background, 'layout' => $layout],
        ];
    }

    /**
     * Eigenes Titelbild (#964): neu geschrieben wie beim Hochladen. Es erscheint nur auf Seiten, deren Bild die Schule nicht selbst gewählt hat.
     *
     * @param  FileItem  $data
     * @return ImportEntry
     */
    private function picture(string $id, array $data): array
    {
        $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        $reject = fn (string $reason): array => self::rejected($id, self::IMAGES, '', $name === '' ? 'Bild ohne Bezeichnung' : mb_substr($name, 0, TitleImage::MAX_NAME), $reason);
        $pages = $data['pages'] ?? null;
        if (preg_match('/^picture:[0-9a-f]{16}$/', $id) !== 1 || $name === '' || mb_strlen($name) > TitleImage::MAX_NAME || preg_match('/\p{C}/u', $name) !== 0
            || ! is_bool($data['animated'] ?? null) || ! is_string($data['image'] ?? null) || ! is_array($pages)) {
            return $reject('Die Angaben zum Bild stimmen nicht.');
        }
        if (TitleImage::query()->where('name', $name)->exists()) {
            return $reject('Ein eigenes Bild mit dieser Bezeichnung gibt es schon.');
        }
        try {
            $bytes = (string) base64_decode($data['image'], true);
            if (strlen($bytes) > TitleImage::MAX_KILOBYTES * 1024) {
                return $reject('Das Bild ist grösser als 2 MB.');
            }
            $picture = TitleImage::clean($bytes);
        } catch (InvalidArgumentException $e) {
            return $reject($e->getMessage());
        }
        $pages = array_values(array_intersect(TitlePictures::pages(), array_filter($pages, is_string(...))));
        $free = array_values(array_filter($pages, fn (string $page): bool => ! $this->standards->customizedKey(TitlePictures::PREFIX.$page)));

        return [
            'id' => $id, 'section' => self::IMAGES, 'group' => '', 'label' => $name, 'status' => self::NEW, 'reason' => null, 'approval' => false, 'draft' => false,
            'stamp' => StandardSettings::hash([$data, $free]),
            'fields' => [
                ['label' => 'Erscheint auf', 'file' => TitlePictures::names($free), 'own' => null],
                ...($free === $pages ? [] : [['label' => 'Bleibt, wie Sie es gewählt haben', 'file' => TitlePictures::names(array_values(array_diff($pages, $free))), 'own' => null]]),
            ],
            'value' => ['image' => ['name' => $name, 'animated' => $data['animated']] + $picture, 'pages' => $free],
        ];
    }

    /** @param  array{image: array<string, mixed>, pages: list<string>}  $value */
    private function savePicture(array $value, ?string $actorId): void
    {
        DB::transaction(function () use ($value, $actorId): void {
            $image = TitleImage::query()->create($value['image']);
            TitlePictures::choose($value['pages'], null, $image, $actorId);
            // ohne Bild und Bezeichnung (Auflage 2330)
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['title_pictures'], 'title_picture' => 'image_imported', 'pages' => $value['pages'], 'title_image_id' => $image->id]);
        });
    }

    /** @param  array{label: string, recipients: string, body: string}  $value */
    private function saveLetter(array $value, ?string $actorId): void
    {
        $letter = self::existing($value['label']);
        if ($letter === null) {
            $letter = $this->documents->create($value['label'], $value['recipients'], $value['body']);
            $change = 'created';
        } else {
            $this->documents->describe($letter, $value['label'], $value['recipients']);
            $this->documents->save($letter->key(), $value['body'], TemplateStore::stamp($letter->body), $actorId);
            $change = 'updated';
        }
        // ohne Text und Bezeichnung (Auflage 1753)
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['document.template.own'], 'template' => $letter->key(), 'change' => $change]);
        MailSettingsChangedMail::notify();
    }

    private static function letterId(string $label): string
    {
        return 'letter:'.substr(hash('sha256', mb_strtolower($label)), 0, 16);
    }

    private static function existing(string $label): ?LetterTemplate
    {
        return LetterTemplate::query()->get()->first(fn (LetterTemplate $letter): bool => mb_strtolower($letter->label) === mb_strtolower($label));
    }

    /**
     * Höchstens drei Niveaufächer, wie beim Speichern der Einstellungen (#826)
     *
     * @param  array<string, mixed>  $values
     */
    private function assertSubjects(array $values): void
    {
        $keys = array_map(fn (LevelSubject $subject): string => RegistrySettings::LEVEL_SUBJECT_PREFIX.$subject->value, LevelSubject::cases());
        $after = array_filter($keys, fn (string $key): bool => (bool) ($values[$key] ?? $this->settings->bool($key)));
        if (count($after) > SchoolModel::MAX_SUBJECTS && array_any($after, fn (string $key): bool => ! $this->settings->bool($key))) {
            throw ValidationException::withMessages(['take' => SchoolModel::TOO_MANY_SUBJECTS]);
        }
    }

    private function isText(string $key): bool
    {
        return Standards::isText($key, $this->settings->definition($key)->type);
    }

    /** @return ImportEntry */
    private static function rejected(string $id, string $section, string $group, string $label, string $reason): array
    {
        return ['id' => $id, 'section' => $section, 'group' => $group, 'label' => $label, 'status' => self::REJECTED, 'reason' => $reason, 'approval' => false, 'draft' => false, 'stamp' => '', 'fields' => [], 'value' => null];
    }
}
