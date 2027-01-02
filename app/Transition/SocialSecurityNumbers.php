<?php

namespace App\Transition;

use App\Approvals\RealDataGate;
use App\Approvals\SchoolApprovals;
use App\Models\SchoolApproval;
use App\Models\TransitionStudent;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictionLifted;
use EduKSX\Core\Access\ProcessingRestrictions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Regel zur AHV-Nummer (#1081, KONZEPT-DATENSCHUTZ-ZH §6b, Auflagen 2748, 2749): die einzige Stelle, die sagt, ob die Registry das Feld führt
 * und ob die Nummer eines Kindes gesperrt ist.
 *
 * Aus (mit echten Daten, solange die Schule AH10 nicht bestätigt hat): kein Import, keine Erfassung, keine Anzeige, keine Datei und keine
 * Lücke. Löschen, Auskunft an die betroffene Person und Löschfrist laufen weiter.
 *
 * Gesperrt: Ausser dem Sekretariat erscheint die Nummer wie nicht erfasst. Vorläufig zählt die eingeschränkte Bearbeitung des Core; die
 * Auskunftssperre nach DB-Standard SV7 fehlt noch.
 */
final class SocialSecurityNumbers
{
    private const MEMO = 'registry.social-security-numbers.enabled';

    private const WITHHELD = 'registry.social-security-numbers.withheld';

    private const FIELD = 'social_security_number';

    public static function register(): void
    {
        SchoolApproval::saved(fn () => app()->forgetInstance(self::MEMO));
        Event::listen([ProcessingRestricted::class, ProcessingRestrictionLifted::class], fn () => app()->forgetInstance(self::WITHHELD));
    }

    public static function enabled(): bool
    {
        if (! RealDataGate::applies()) {
            return true;
        }
        // Listen fragen je Kind: höchstens fünf Sekunden und nie über eine Änderung hinaus
        $app = app();
        if ($app->bound(self::MEMO) && $app->make(self::MEMO)[1] > now()->getTimestamp()) {
            return $app->make(self::MEMO)[0];
        }
        $enabled = SchoolApprovals::valid(SchoolApprovals::SOCIAL_SECURITY_NUMBER) !== null;
        $app->instance(self::MEMO, [$enabled, now()->getTimestamp() + 5]);

        return $enabled;
    }

    public static function withheld(TransitionStudent $student): bool
    {
        return isset(self::withheldIds()[strtolower($student->id)]);
    }

    /** @return array<string, int> gesperrte Kinder; einmal je Anfrage, höchstens fünf Sekunden alt */
    private static function withheldIds(): array
    {
        $app = app();
        if ($app->bound(self::WITHHELD) && $app->make(self::WITHHELD)[1] > now()->getTimestamp()) {
            return $app->make(self::WITHHELD)[0];
        }
        $ids = ProcessingRestrictions::installed() ? array_flip(array_map(fn (mixed $id): string => strtolower((string) $id), self::restrictions()->pluck('record_id')->all())) : [];
        $app->instance(self::WITHHELD, [$ids, now()->getTimestamp() + 5]);

        return $ids;
    }

    private static function restrictions(): QueryBuilder
    {
        return DB::table(ProcessingRestrictions::TABLE)->where('organization_id', Organization::id())->where('resource', RestrictionHold::STUDENTS);
    }

    /** Ausserhalb des Sekretariats: erfasst und nicht gesperrt? Gesperrt und leer sehen gleich aus (Auflage 2754). */
    public static function recorded(TransitionStudent $student): bool
    {
        return self::stored($student) && ! self::withheld($student);
    }

    private static function stored(TransitionStudent $student): bool
    {
        return trim((string) $student->social_security_number) !== '';
    }

    /**
     * Für Klassenlehrperson, Eltern und Schulgemeinde: erfasst oder nachgetragen? Ein Nachtrag zählt auch, wenn die Nummer gesperrt ist;
     * sonst verriete der Stand die Sperre (Auflage 2753).
     */
    public static function answered(TransitionStudent $student): bool
    {
        return self::recorded($student) || ($student->social_security_number_noted_at !== null && self::stored($student));
    }

    /** Wert für Dateien; null bei ausgeschaltetem Feld und bei einer Sperre */
    public static function output(TransitionStudent $student): ?string
    {
        return self::enabled() && self::recorded($student) ? $student->social_security_number : null;
    }

    /**
     * Fehlende Pflichtfelder der Bildungsstatistik, wie sie jemand ausserhalb des Sekretariats sieht.
     *
     * @return list<string>
     */
    public static function missing(TransitionStudent $student): array
    {
        $mask = $student->bista_missing_mask & self::counted();

        return Bista::missing(match (true) {
            ! self::enabled() || ! self::withheld($student) => $mask,
            self::answered($student) => $mask & ~Bista::BITS[self::FIELD],
            default => $mask | Bista::BITS[self::FIELD],
        });
    }

    /** @return list<string> erfasst, aber ungültig (#904); nie bei einer Sperre */
    public static function invalid(TransitionStudent $student): array
    {
        return self::enabled() && ! self::withheld($student) ? Bista::invalid($student) : [];
    }

    /**
     * Kinder mit Lücken in der Bildungsstatistik, gleich gezählt wie {@see missing()}.
     *
     * @param  Builder<TransitionStudent>  $query
     * @return Builder<TransitionStudent>
     */
    public static function incomplete(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $withheld = self::enabled() ? array_keys(self::withheldIds()) : [];
            if ($withheld === []) {
                $q->whereRaw('(bista_missing_mask & ?) <> 0', [self::counted()]);

                return;
            }
            $q->where(fn (Builder $open) => $open->whereNotIn('transition_students.id', $withheld)->whereRaw('(bista_missing_mask & ?) <> 0', [self::counted()]))
                ->orWhere(fn (Builder $closed) => $closed->whereIn('transition_students.id', $withheld)
                    ->where(fn (Builder $gap) => $gap->whereNull('social_security_number_noted_at')->orWhereNull('social_security_number')
                        ->orWhereRaw('(bista_missing_mask & ?) <> 0', [self::counted() & ~Bista::BITS[self::FIELD]])));
        });
    }

    /** Bits der Maske, die zählen */
    public static function counted(): int
    {
        return self::enabled() ? Bista::ALL : Bista::ALL & ~Bista::BITS[self::FIELD];
    }
}
