<?php

namespace App\Documents;

use App\Models\DocumentTemplateVersion;
use App\Models\LetterTemplate;
use App\Standards\StandardSettings;
use Closure;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dokumentvorlagen speichern (#640, #642): Text der mitgelieferten in den Einstellungen, der eigenen in
 * `letter_templates`; jede gespeicherte Änderung wird eine Fassung. Alles unter einer Sperre für die ganze Installation (die
 * Einstellungen gelten für alle Schulen), damit zwei gleichzeitige Speicherungen weder Fassungen verlieren noch die
 * Höchstzahlen übergehen.
 */
final class TemplateStore
{
    /** So viele Fassungen je Vorlage bleiben, die geltende eingerechnet; ältere fallen beim Speichern weg. */
    public const KEEP_VERSIONS = 10;

    public const MAX_OWN = 50;

    public function __construct(private readonly Settings $settings, private readonly StandardSettings $standards) {}

    /** Kennzeichen des geladenen Texts; weicht es beim Speichern ab, hat inzwischen jemand anderes gespeichert. */
    public static function stamp(string $body): string
    {
        return hash('sha256', $body);
    }

    /**
     * Text speichern.
     *
     * @param  string|null  $stamp  `stamp()` des bearbeiteten Texts; null = ohne Vergleich
     * @return bool ob sich etwas geändert hat
     */
    public function save(string $key, string $body, ?string $stamp, ?string $actorId): bool
    {
        return $this->locked(function () use ($key, $body, $stamp, $actorId): bool {
            $own = LetterTemplate::findByKey($key);
            // eigene Vorlage inzwischen gelöscht
            abort_if($own === null && ! array_key_exists($key, DocumentTemplateCatalog::all()), 404);
            $current = DocumentTemplates::text($key);
            if ($stamp !== null && ! hash_equals(self::stamp($current), $stamp)) {
                throw ValidationException::withMessages(['body' => 'Die Vorlage wurde inzwischen geändert. Kopieren Sie Ihren Text und laden Sie die Seite neu.']);
            }
            if ($body === $current) {
                return false;
            }
            // auch wenn der bisherige Text nicht über diesen Weg entstand (vor #642 oder von einer anderen Schule)
            if ($this->versions($key)->first()?->body !== $current) {
                $this->keep($key, $own, $current);
            }
            if ($own !== null) {
                $own->fill(['body' => $body])->save();
            } else {
                $setting = DocumentTemplates::key($key);
                if ($this->standards->set([$setting => $body], $actorId) !== []) {
                    self::withoutText($setting);
                }
            }
            $this->keep($key, $own, $body);
            $stale = $this->versions($key)->slice(self::KEEP_VERSIONS)->modelKeys();
            DocumentTemplateVersion::query()->whereKey($stale)->delete();

            return true;
        });
    }

    /** Eigene Vorlage anlegen, leer oder mit dem Text einer bestehenden. */
    public function create(string $label, string $recipients, string $body): LetterTemplate
    {
        return $this->locked(function () use ($label, $recipients, $body): LetterTemplate {
            if (LetterTemplate::query()->count() >= self::MAX_OWN) {
                throw ValidationException::withMessages(['label' => 'Mehr als '.self::MAX_OWN.' eigene Vorlagen sind nicht möglich. Löschen Sie zuerst eine.']);
            }
            self::assertFree($label);
            $template = LetterTemplate::query()->create(['label' => $label, 'recipients' => $recipients, 'body' => $body]);
            $this->keep($template->key(), $template, $body);

            return $template;
        });
    }

    public function describe(LetterTemplate $template, string $label, string $recipients): bool
    {
        return $this->locked(function () use ($template, $label, $recipients): bool {
            self::assertFree($label, $template);
            $template->fill(['label' => $label, 'recipients' => $recipients]);
            $changed = $template->isDirty();
            $template->save();

            return $changed;
        });
    }

    /** Löschen samt Fassungen (Fremdschlüssel). */
    public function delete(LetterTemplate $template): void
    {
        $this->locked(fn (): ?bool => $template->delete());
    }

    /**
     * Fassungen, neuste zuerst.
     *
     * @return Collection<int, DocumentTemplateVersion>
     */
    public function versions(string $key): Collection
    {
        return DocumentTemplateVersion::query()->where('template_key', $key)->orderByDesc('id')->get();
    }

    private function keep(string $key, ?LetterTemplate $own, string $body): void
    {
        DocumentTemplateVersion::query()->create(['template_key' => $key, 'letter_template_id' => $own?->id, 'body' => $body]);
    }

    private static function assertFree(string $label, ?LetterTemplate $except = null): void
    {
        $same = fn (string $other): bool => mb_strtolower($other) === mb_strtolower($label);
        $labels = LetterTemplate::query()->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))->pluck('label')->all();
        foreach ([...array_column(DocumentTemplateCatalog::all(), 'label'), ...$labels] as $other) {
            if ($same($other)) {
                throw ValidationException::withMessages(['label' => 'Eine Vorlage mit diesem Namen gibt es schon.']);
            }
        }
    }

    /**
     * Der Dienst der Einstellungen schreibt alten und neuen Text in die Historie. Bei Freitext bleibt dort nur, dass er sich
     * geändert hat (Auflagen 1755, 1757). In derselben Transaktion wie das Speichern aufrufen.
     */
    public static function withoutText(string $setting): void
    {
        $history = DB::table(DataChanges::table());
        $entry = (clone $history)->where('subject_type', 'settings')->where('subject_id', $setting)->orderByDesc('event_id')->value('event_id');
        $history->where('event_id', $entry)->update(['changes' => json_encode(['value' => 'changed'])]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function locked(Closure $callback): mixed
    {
        try {
            return Cache::lock('document-templates', 15)->block(10, function () use ($callback): mixed {
                $this->settings->flush();   // Stand nach der Sperre, nicht der beim Laden der Seite

                return DB::transaction($callback);
            });
        } catch (Throwable $e) {
            $this->settings->flush();
            throw $e;
        }
    }
}
