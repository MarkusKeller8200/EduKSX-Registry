<?php

namespace App\Transition\Legal;

use App\Models\DocumentCode;
use App\Models\LegalBasis;
use App\Models\RoundLegalBasis;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\RoundLock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Rechtsgrundlagen auf den Zuteilungsentscheiden je Einschulung (#832, U156): EduKSX liefert Fassungen als Vorgabe (resources/legal), die
 * Schule kann eigene anlegen. Für eine Einschulung gilt eine Fassung erst mit der Freigabe und ab dem gewählten Tag; ohne Freigabe der
 * mitgelieferte Stand, der auf V8 gedruckt ist. Welche Fassung ein Blatt trägt, hält der Dokumentcode fest (FormsV8). Das Prüfdatum gehört
 * zum Wortlaut und folgt nie dem Tag des Drucks.
 *
 * @phpstan-type Law array{heading: string, paragraphs: list<string>}
 * @phpstan-type Content array{laws: list<Law>, supplement: string, collection: string, vsa_templates: string, form_version: string}
 * @phpstan-type Edition array{number: int, label: string, checked_on: string, content: Content}
 */
final class LegalBases
{
    public const EDUKSX = 'eduksx';

    public const OWN = 'own';

    /** Fassung, die auf den mitgelieferten Formularen V8 steht */
    public const BUNDLED = 1;

    public const STALE = 'Die Rechtsgrundlagen wurden inzwischen geändert. Bitte laden Sie die Seite neu.';

    /** @return list<int> Nummern der Fassungen von EduKSX, neuste zuerst */
    public static function numbers(): array
    {
        $numbers = array_map(fn (string $file): int => (int) basename($file, '.json'), glob(self::folder().'/*.json') ?: []);
        rsort($numbers);

        return $numbers;
    }

    /** @return Edition */
    public static function edition(int $number): array
    {
        $file = self::folder()."/{$number}.json";
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            throw new RuntimeException("Rechtsgrundlagen {$number} fehlen oder sind beschädigt.");
        }

        return ['number' => $number, 'label' => $data['label'], 'checked_on' => $data['checked_on'], 'content' => self::content($data)];
    }

    /**
     * Nur die bekannten Schlüssel, Leerraum bereinigt.
     *
     * @param  array<string, mixed>  $data
     * @return Content
     */
    public static function content(array $data): array
    {
        $line = fn (mixed $text): string => trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return [
            'laws' => array_values(array_map(fn (array $law): array => [
                'heading' => $line($law['heading']),
                'paragraphs' => array_values(array_filter(array_map($line, $law['paragraphs']), fn (string $text): bool => $text !== '')),
            ], $data['laws'])),
            'supplement' => $line($data['supplement'] ?? ''),
            'collection' => $line($data['collection'] ?? ''),
            'vsa_templates' => $line($data['vsa_templates'] ?? ''),
            'form_version' => $line($data['form_version'] ?? ''),
        ];
    }

    /** Freigegebene Fassung an diesem Tag, null = mitgelieferter Stand. */
    public static function current(?TransitionRound $round, ?Carbon $day = null): ?RoundLegalBasis
    {
        if ($round === null) {
            return null;
        }

        return RoundLegalBasis::query()->where('transition_round_id', $round->id)->whereDate('valid_from', '<=', ($day ?? self::today())->toDateString())
            ->orderByDesc('valid_from')->first();
    }

    /**
     * Neuste Fassung von EduKSX, wenn sie für diese Einschulung weder gilt noch geplant ist und jünger ist als alles Freigegebene; sonst null.
     */
    public static function news(TransitionRound $round): ?int
    {
        $latest = self::numbers()[0] ?? self::BUNDLED;
        $releases = RoundLegalBasis::query()->where('transition_round_id', $round->id);
        $checked = (clone $releases)->orderByDesc('checked_on')->first()?->checked_on->toDateString() ?? '';

        return $latest > max(self::BUNDLED, (int) $releases->max('edition')) && self::edition($latest)['checked_on'] > $checked && $round->form_version === TransitionRound::FORMS_V8 && ! $round->isClosed() ? $latest : null;
    }

    /**
     * Fassung für eine Einschulung freigeben. Ab heute oder später; schon gedruckte Blätter behalten ihre Fassung.
     *
     * @param  string  $key  Nummer (eduksx) oder ID (own)
     * @param  int|null  $lock  Stand der eigenen Fassung, den die Person gesehen hat
     */
    public static function release(TransitionRound $round, string $source, string $key, Carbon $validFrom, User $user, ?int $lock = null): RoundLegalBasis
    {
        return DB::transaction(function () use ($round, $source, $key, $validFrom, $user, $lock): RoundLegalBasis {
            $round = TransitionRound::query()->lockForUpdate()->findOrFail($round->id);
            RoundLock::assertWritable($round, 'valid_from');
            RoundLock::assertNotHeld($round, 'valid_from');
            if ($round->form_version !== TransitionRound::FORMS_V8) {
                throw ValidationException::withMessages(['valid_from' => 'Diese Einschulung verwendet das frühere Formular. Es führt keine Rechtsgrundlagen.']);
            }
            if ($validFrom->toDateString() < self::today()->toDateString()) {
                throw ValidationException::withMessages(['valid_from' => 'Der Tag liegt in der Vergangenheit. Wählen Sie heute oder einen späteren Tag.']);
            }
            if (RoundLegalBasis::query()->where('transition_round_id', $round->id)->whereDate('valid_from', $validFrom->toDateString())->exists()) {
                throw ValidationException::withMessages(['valid_from' => 'Für diesen Tag ist schon eine Fassung freigegeben.']);
            }
            if ($source === self::EDUKSX) {
                if (! in_array((int) $key, self::numbers(), true)) {
                    throw ValidationException::withMessages(['key' => self::STALE]);
                }
                $edition = self::edition((int) $key);
                $values = ['edition' => $edition['number'], 'label' => $edition['label'], 'content' => $edition['content'], 'checked_on' => $edition['checked_on']];
            } else {
                $own = LegalBasis::query()->lockForUpdate()->find($key);
                if ($own === null || $own->lock_version !== $lock) {
                    throw ValidationException::withMessages(['key' => self::STALE]);
                }
                $values = ['label' => $own->label, 'content' => $own->content, 'checked_on' => $own->checked_on->toDateString()];
            }

            return RoundLegalBasis::query()->create($values + [
                'transition_round_id' => $round->id, 'source' => $source, 'valid_from' => $validFrom->toDateString(),
                'released_by_id' => $user->id, 'released_at' => now(),
            ]);
        });
    }

    /** Geplant, oder heute freigegeben und noch auf keinem Blatt: So lässt sich ein Irrtum am selben Tag berichtigen. */
    public static function cancellable(RoundLegalBasis $release): bool
    {
        $from = $release->valid_from->toDateString();
        $today = self::today()->toDateString();

        return $from > $today || ($from === $today && ! DocumentCode::query()->where('round_legal_basis_id', $release->id)->exists());
    }

    /** Wer freigegeben hat: Angaben für den Lösch-Job und «Übertrittsdaten löschen»; Wortlaut, Gültigkeit und Zeitpunkt bleiben. */
    public static function hasPersons(TransitionRound $round): bool
    {
        return RoundLegalBasis::query()->where('transition_round_id', $round->id)->whereNotNull('released_by_id')->exists();
    }

    public static function clearPersons(TransitionRound $round): void
    {
        RoundLegalBasis::query()->where('transition_round_id', $round->id)->whereNotNull('released_by_id')->get()
            ->each(fn (RoundLegalBasis $release) => $release->update(['released_by_id' => null]));
    }

    /** Freigabe zurücknehmen, solange nichts darauf beruht; jede andere bleibt nachvollziehbar. */
    public static function cancel(RoundLegalBasis $release): void
    {
        DB::transaction(function () use ($release): void {
            $round = TransitionRound::query()->lockForUpdate()->findOrFail($release->transition_round_id);
            RoundLock::assertWritable($round, 'release');
            RoundLock::assertNotHeld($round, 'release');
            $fresh = RoundLegalBasis::query()->find($release->id);
            if ($fresh === null || ! self::cancellable($fresh)) {
                throw ValidationException::withMessages(['release' => 'Mit dieser Fassung ist schon ein Blatt gedruckt, oder sie gilt seit mehr als einem Tag. Geben Sie stattdessen eine andere frei.']);
            }
            $fresh->delete();
        });
    }

    public static function today(): Carbon
    {
        return Carbon::now('Europe/Zurich')->startOfDay();
    }

    private static function folder(): string
    {
        return (string) config('registry.legal_path', resource_path('legal'));
    }
}
