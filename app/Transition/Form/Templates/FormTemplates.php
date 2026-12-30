<?php

namespace App\Transition\Form\Templates;

use App\Models\DocumentCode;
use App\Models\FormTemplate;
use App\Support\Organization;
use App\Transition\Form\FormsV8;
use App\Transition\Form\OverlayPdf;
use Closure;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fassungen der Übertrittsformulare (#933, U146): Entwurf, Freigabe, frühere Fassung wiederherstellen, zurückziehen. Welche Fassung ein
 * Kind erhält, entscheidet FormsV8::template. Alles Schreiben läuft je Schule unter einer Sperre.
 *
 * @phpstan-import-type Placement from FormLayout
 * @phpstan-import-type Layout from OverlayPdf
 */
final class FormTemplates
{
    /** So viele freigegebene Fassungen bleiben; ältere nur, solange ein Dokumentcode auf sie verweist. */
    public const KEEP_VERSIONS = 10;

    public const STALE = 'Das Formular wurde inzwischen geändert. Bitte laden Sie die Seite neu.';

    /** Geltende Fassung, null = mitgelieferter Standard. */
    public static function current(string $document): ?FormTemplate
    {
        return FormTemplate::query()->where('document', $document)->whereNotNull('version')->orderByDesc('version')->first(FormTemplate::COLUMNS);
    }

    public static function draft(string $document): ?FormTemplate
    {
        return FormTemplate::query()->where('document', $document)->whereNull('version')->first(FormTemplate::COLUMNS);
    }

    /** @return Collection<int, FormTemplate> freigegebene Fassungen, neuste zuerst */
    public static function versions(string $document): Collection
    {
        return FormTemplate::query()->where('document', $document)->whereNotNull('version')->orderByDesc('version')->get(FormTemplate::COLUMNS);
    }

    public static function find(?string $id): ?FormTemplate
    {
        return $id === null ? null : FormTemplate::query()->findOrFail($id, FormTemplate::COLUMNS);
    }

    /**
     * Layouts einer Fassung, ohne Fassung der Standard.
     *
     * @return list<Layout>
     */
    public static function layouts(string $document, ?FormTemplate $template): array
    {
        if ($template === null || ($template->layout === null && ! $template->ownBackground())) {
            return FormsV8::layouts($document);
        }
        $layouts = FormLayout::layouts($document, self::placement($template));

        return $template->ownBackground() ? self::onBackground($layouts, fn (): string => $template->background()) : $layouts;
    }

    /**
     * Eigener Hintergrund statt des mitgelieferten; das PDF wird erst beim Ausgeben und nur einmal geladen.
     *
     * @param  list<Layout>  $layouts
     * @param  Closure(): string  $load
     * @return list<Layout>
     */
    public static function onBackground(array $layouts, Closure $load): array
    {
        $bytes = null;
        $source = function () use (&$bytes, $load): string {
            return $bytes ??= $load();
        };

        return array_map(fn (array $layout): array => ['source' => $source, 'printed' => []] + $layout, $layouts);
    }

    /** @return Placement Stellen einer Fassung, ohne eigene jene des Standards */
    public static function placement(?FormTemplate $template, ?string $document = null): array
    {
        if ($template?->layout === null) {
            return FormLayout::standard($template->document ?? (string) $document);
        }

        return $template->layout;
    }

    /**
     * Hochgeladenes PDF als Entwurf übernehmen; ersetzt einen bestehenden Entwurf.
     *
     * @param  Placement  $placement
     */
    public function upload(string $document, string $background, array $placement, ?int $lock, ?string $draft = null): FormTemplate
    {
        return $this->locked($document, fn (): FormTemplate => $this->write($document, self::keepLabels(self::keepAdded($document, $placement, self::draft($document) ?? self::current($document)), null), $lock, $draft, ['content' => base64_encode($background), 'sha256' => hash('sha256', $background), 'edition' => null, 'adapted' => false]));
    }

    /** Neue Ausgabe des Standards als Entwurf übernehmen (#962); sie gilt erst mit der Freigabe. Nie über einen bestehenden Entwurf. */
    public function take(string $document, int $edition): FormTemplate
    {
        ['background' => $background, 'placement' => $placement] = StandardForms::edition($document, $edition);

        return $this->locked($document, fn (): FormTemplate => self::newDraft($document, $background, $placement, $edition));
    }

    /**
     * Formular aus einer Datei als Entwurf übernehmen (#963), ohne Hintergrund mit jenem des mitgelieferten V8. Nie über einen bestehenden Entwurf.
     *
     * @param  Placement  $placement
     */
    public function import(string $document, ?string $background, array $placement): FormTemplate
    {
        return $this->locked($document, fn (): FormTemplate => self::newDraft($document, $background, $placement, null));
    }

    /** @param  Placement  $placement */
    private static function newDraft(string $document, ?string $background, array $placement, ?int $edition): FormTemplate
    {
        if (self::draft($document) !== null) {
            throw ValidationException::withMessages(['layout' => 'Es gibt schon einen Entwurf. Geben Sie ihn frei oder verwerfen Sie ihn zuerst.']);
        }

        if ($background === null) {
            unset($placement['labels']);
        }

        return FormTemplate::query()->create([
            'document' => $document, 'layout' => $placement, 'edition' => $edition,
            'content' => $background === null ? null : base64_encode($background), 'sha256' => $background === null ? null : hash('sha256', $background),
        ]);
    }

    /**
     * Stellen des Entwurfs speichern. Ohne Entwurf entsteht einer aus der geltenden Fassung; hat sie seit dem Öffnen gewechselt, passen die
     * Stellen nicht mehr zum Hintergrund.
     *
     * @param  Placement  $placement
     * @param  string|null  $basis  Fassung, von der die Eingaben ausgehen, null = Standard
     */
    public function save(string $document, array $placement, ?int $lock, ?string $draft = null, ?string $basis = null): FormTemplate
    {
        return $this->locked($document, function () use ($document, $placement, $lock, $draft, $basis): FormTemplate {
            $new = self::draft($document) === null;
            $current = $new ? self::current($document) : null;
            if ($new && $current?->id !== $basis) {
                throw self::stale();
            }
            $before = $current ?? self::draft($document);
            $placement = self::keepLabels(self::keepAdded($document, $placement, $before), $before);

            return $this->write($document, $placement, $lock, $draft, $current === null ? [] : ['content' => $current->ownBackground() ? base64_encode($current->background()) : null, 'sha256' => $current->sha256, 'edition' => $current->edition, 'adapted' => $current->edition !== null && ($current->adapted || $current->layout != $placement)]);
        });
    }

    /**
     * Felder neuer Ausgaben, für die sich keine Stelle mehr findet, gelten als weggelassen: So nennt sie der Editor weiterhin (#977).
     *
     * @param  Placement  $placement
     * @return Placement
     */
    private static function keepAdded(string $document, array $placement, ?FormTemplate $before): array
    {
        $added = array_keys(array_diff_key(FormCatalog::all($document, false), FormCatalog::entries($document, false)));
        $known = [...array_keys($before->layout['fields'] ?? []), ...$before->layout['omitted'] ?? []];
        foreach (array_intersect($added, $known) as $id) {
            if (! isset($placement['fields'][$id]) && ! in_array($id, $placement['omitted'], true)) {
                $placement['omitted'][] = $id;
            }
        }

        return $placement;
    }

    /**
     * Die Beschriftungen gehören zum Hintergrund, nie zur Eingabe des Browsers (#977).
     *
     * @param  Placement  $placement
     * @return Placement
     */
    public static function keepLabels(array $placement, ?FormTemplate $background): array
    {
        unset($placement['labels']);
        $labels = $background?->ownBackground() ? $background->layout['labels'] ?? [] : [];

        return $labels === [] ? $placement : $placement + ['labels' => $labels];
    }

    /** Entwurf freigeben: gilt ab sofort für alles, was noch nicht gedruckt oder unterschrieben ist. */
    public function release(string $document, int $lock, string $id): FormTemplate
    {
        return $this->locked($document, function () use ($document, $lock, $id): FormTemplate {
            $draft = self::draft($document) ?? throw self::stale();
            self::assertSeen($draft, $lock, $id);
            $problems = FormLayout::problems($document, self::placement($draft));
            if ($problems !== []) {
                throw ValidationException::withMessages(['layout' => $problems]);
            }
            $draft->fill(['version' => self::next($document), 'released_at' => now()])->save();
            if ($draft->edition !== null) {
                StandardForms::decided($document, $draft->edition);
            }
            self::prune($document);

            return $draft;
        });
    }

    public function discard(string $document, int $lock, string $id): FormTemplate
    {
        return $this->locked($document, function () use ($document, $lock, $id): FormTemplate {
            $draft = self::draft($document) ?? throw self::stale();
            self::assertSeen($draft, $lock, $id);
            $draft->delete();

            return $draft;
        });
    }

    /** Frühere Fassung oder (null) den Standard wieder gelten lassen; es entsteht eine neue Fassung. */
    public function restore(string $document, ?FormTemplate $version): FormTemplate
    {
        return $this->locked($document, function () use ($document, $version): FormTemplate {
            if ($version !== null) {
                $version = $version->fresh() ?? throw self::stale();
            }
            if ($version !== null && ($version->withdrawn_at !== null || $version->version === null)) {
                throw self::stale();
            }
            // seither kann eine Angabe dazugekommen sein, die nicht fehlen darf, etwa eine Abteilung (Auflage 2336)
            $problems = $version?->layout === null ? [] : FormLayout::problems($document, $version->layout);
            if ($problems !== []) {
                throw ValidationException::withMessages(['version' => $problems]);
            }
            $template = FormTemplate::query()->create([
                'document' => $document, 'version' => self::next($document), 'released_at' => now(),
                'content' => $version?->content, 'sha256' => $version?->sha256, 'layout' => $version?->layout, 'edition' => $version?->edition, 'adapted' => $version !== null && $version->adapted,
            ]);
            self::prune($document);

            return $template;
        });
    }

    /**
     * Fehlerhafte Fassung zurückziehen (Auflage 2332): Hintergrund und Stellen weg, auch wenn Blätter damit gedruckt sind. Nicht
     * unterschriebene Formulare erhalten danach die geltende Fassung, unterschriebene lassen sich nicht mehr ausgeben. Löscht auch alle Kopien
     * derselben Datei.
     *
     * @return list<FormTemplate> gelöschte Fassungen und Entwürfe
     */
    public function withdraw(FormTemplate $version): array
    {
        return $this->locked($version->document, function () use ($version): array {
            $version = $version->fresh() ?? throw self::stale();
            if ($version->version === null || $version->version === self::current($version->document)?->version) {
                throw ValidationException::withMessages(['version' => 'Die geltende Fassung lässt sich nicht löschen. Lassen Sie zuerst eine andere gelten.']);
            }
            // dieselbe Datei steckt vielleicht auch in wiederhergestellten Fassungen und im Entwurf: überall löschen
            $same = $version->sha256 === null ? collect([$version]) : FormTemplate::query()->where('document', $version->document)->where('sha256', $version->sha256)->get(FormTemplate::COLUMNS);
            if ($same->contains('version', self::current($version->document)?->version)) {
                throw ValidationException::withMessages(['version' => 'Die geltende Fassung enthält dieselbe Datei. Lassen Sie zuerst eine andere gelten.']);
            }
            // von EduKSX, also kein fehlerhafter Upload: Gedruckte und unterschriebene Blätter bleiben abrufbar (Auflage 2357)
            if ($version->edition !== null && self::printed($same) !== []) {
                throw ValidationException::withMessages(['version' => 'Mit diesem Standardformular sind Blätter gedruckt. Es bleibt darum bestehen.']);
            }
            foreach ($same as $copy) {
                if ($copy->version === null || ! self::deleted($copy)) {
                    $copy->version === null ? $copy->delete() : $copy->fill(['content' => null, 'sha256' => null, 'layout' => null, 'withdrawn_at' => now()])->save();
                }
            }

            return array_values($same->all());
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, FormTemplate>  $versions
     * @return list<string> Prüfsummen der Hintergründe, mit denen ein Blatt gedruckt ist
     */
    public static function printed(\Illuminate\Support\Collection $versions): array
    {
        $used = DocumentCode::query()->whereIn('form_template_id', $versions->pluck('id'))->distinct()->pluck('form_template_id')->all();

        return array_values(array_filter($versions->whereIn('id', $used)->pluck('sha256')->all(), is_string(...)));
    }

    /** Ganz löschen, solange kein Blatt darauf verweist. */
    public static function deleted(FormTemplate $version): bool
    {
        if (DocumentCode::query()->where('form_template_id', $version->id)->exists()) {
            return false;
        }
        try {
            DB::transaction(fn () => $version->delete());

            return true;
        } catch (QueryException) {
            // im selben Augenblick damit gedruckt
            return false;
        }
    }

    /**
     * @param  Placement  $placement
     * @param  array{content?: string|null, sha256?: string|null, edition?: int|null, adapted?: bool}  $background
     */
    private function write(string $document, array $placement, ?int $lock, ?string $id, array $background): FormTemplate
    {
        $draft = self::draft($document);
        if ($draft === null) {
            if ($lock !== null) {
                throw self::stale();
            }

            return FormTemplate::query()->create(['document' => $document, 'layout' => $placement] + $background);
        }
        self::assertSeen($draft, $lock ?? -1, $id);
        if ($draft->edition !== null && $draft->layout != $placement) {
            $background += ['adapted' => true];
        }
        $draft->fill(['layout' => $placement] + $background)->save();

        return $draft;
    }

    private static function next(string $document): int
    {
        return (int) FormTemplate::query()->where('document', $document)->max('version') + 1;
    }

    private static function prune(string $document): void
    {
        self::expired($document)->each(self::deleted(...));
    }

    /**
     * Fassungen ausserhalb der letzten {@see KEEP_VERSIONS}, auf die kein Blatt mehr verweist. Auch für den täglichen Lauf (#956): Ein Verweis
     * fällt erst mit dem Dokumentcode weg.
     *
     * @return Collection<int, FormTemplate>
     */
    public static function expired(string $document): Collection
    {
        $kept = FormTemplate::query()->where('document', $document)->whereNotNull('version')->orderByDesc('version')->limit(self::KEEP_VERSIONS)->pluck('id');

        return FormTemplate::query()->where('document', $document)->whereNotNull('version')->whereKeyNot($kept->all())
            ->whereNotIn('id', DocumentCode::query()->whereNotNull('form_template_id')->select('form_template_id'))
            ->get(FormTemplate::COLUMNS);
    }

    /**
     * Ist es der Entwurf, den die Person gesehen hat? Jeder neue Entwurf beginnt mit `lock_version` 0, darum zählt auch seine ID (#940).
     */
    private static function assertSeen(FormTemplate $draft, int $lock, ?string $id): void
    {
        if ($draft->id !== $id) {
            throw self::stale();
        }
        try {
            $draft->assertLockVersion($lock);
        } catch (StaleModel) {
            throw self::stale();
        }
    }

    private static function stale(): ValidationException
    {
        return ValidationException::withMessages(['layout' => self::STALE]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function locked(string $document, Closure $callback): mixed
    {
        return Cache::lock('form-template:'.Organization::id().':'.$document, 30)->block(10, fn (): mixed => DB::transaction($callback));
    }
}
