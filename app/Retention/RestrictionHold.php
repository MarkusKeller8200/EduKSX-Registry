<?php

namespace App\Retention;

use App\Models\Learner;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictionLifted;
use EduKSX\Core\Access\ProcessingRestrictions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Löschsperre bei eingeschränkter Bearbeitung (#506, DB-Standard B13 EB6, DB-E38), bis der Core den Baustein hat (Core #523):
 *
 * - Solange die Einschränkung gilt, wird nicht gelöscht. Die Frist läuft weiter.
 * - War die Frist beim Ende schon abgelaufen, folgt einmal eine Nachfrist von {@see GRACE_DAYS} Tagen. Eine erneute Einschränkung
 *   beginnt sie nicht neu: Der Rest ruht und läuft danach ab. War die Frist noch nicht abgelaufen, gilt sie unverändert.
 *
 * Ob eine Einschränkung gilt, sagt nur der Core. `restriction_periods` hält Beginn und Ende fest, weil der Core seine Zeile beim Aufheben
 * löscht. Fehlt das Ereignis zum Ende, bleibt der Datensatz gehalten, bis {@see reconcile()} das Ende nachträgt. Heute setzt niemand
 * Einschränkungen: Ohne die Tabelle des Core und ohne Zeilen hält diese Klasse nichts.
 */
final class RestrictionHold
{
    public const STUDENTS = 'transition_students';

    public const LEARNERS = 'learners';

    public const ACCOUNTS = 'users';

    /** Ressource beim Core, zugleich Tabelle der Registry. */
    public const RESOURCES = [self::STUDENTS, self::LEARNERS, self::ACCOUNTS];

    /** Fest nach EB6 c, nicht verlängerbar. */
    public const GRACE_DAYS = 30;

    private const TABLE = 'restriction_periods';

    public static function register(): void
    {
        Event::listen(fn (ProcessingRestricted $event) => self::started($event->organizationId, $event->restrictionId, $event->resource, $event->recordId));
        Event::listen(fn (ProcessingRestrictionLifted $event) => self::ended($event->organizationId, $event->restrictionId, $event->resource, $event->recordId));
        TransitionStudent::deleted(fn (TransitionStudent $student) => self::forget(self::STUDENTS, $student->id, $student->organization_id));
        Learner::deleted(fn (Learner $learner) => self::forget(self::LEARNERS, $learner->id, $learner->organization_id));
        User::deleted(fn (User $user) => self::forget(self::ACCOUNTS, $user->id, $user->organization_id));
    }

    /**
     * Wartet die Löschung? In der Transaktion der Löschung aufrufen.
     *
     * @param  CarbonInterface|null  $due  Ende der Löschfrist; null, wenn nicht bekannt: gilt als vor der Einschränkung abgelaufen
     */
    public static function pending(string $resource, string $recordId, CarbonInterface $asOf, ?CarbonInterface $due = null): bool
    {
        return ProcessingRestrictions::isRestricted(Organization::id(), $resource, strtolower($recordId))
            || self::waits(self::periods($resource)->where('record_id', strtolower($recordId))->get(['restricted_at', 'lifted_at']), $asOf, $due);
    }

    /**
     * Alle gehaltenen Datensätze der Schule, für Listen und Vorschau.
     *
     * @return array<string, true>
     */
    public static function held(string $resource, CarbonInterface $asOf, ?CarbonInterface $due = null): array
    {
        $ids = self::restricted($resource)->pluck('record_id')->all();
        foreach (self::periods($resource)->get(['record_id', 'restricted_at', 'lifted_at'])->groupBy('record_id') as $id => $periods) {
            if (self::waits($periods, $asOf, $due)) {
                $ids[] = (string) $id;
            }
        }

        return array_fill_keys(array_map(fn (mixed $id): string => strtolower((string) $id), $ids), true);
    }

    /**
     * Datensätze, die je eingeschränkt waren: Löschen in einem Zug darf sie nicht mitnehmen, sondern prüft sie einzeln.
     *
     * @return array<string, string> ID → ID
     */
    public static function tracked(string $resource): array
    {
        $ids = array_map(fn (mixed $id): string => strtolower((string) $id),
            [...self::restricted($resource)->pluck('record_id')->all(), ...self::periods($resource)->distinct()->pluck('record_id')->all()]);

        return array_combine($ids, $ids);
    }

    /** @return list<array{from: CarbonImmutable, to: CarbonImmutable|null}> für die Auskunft */
    public static function periodsOf(string $resource, string $recordId): array
    {
        return array_values(self::periods($resource)->where('record_id', $recordId)->orderBy('restricted_at')->get(['restricted_at', 'lifted_at'])
            ->map(fn (object $p): array => ['from' => CarbonImmutable::parse((string) $p->restricted_at, 'UTC'), 'to' => $p->lifted_at === null ? null : CarbonImmutable::parse((string) $p->lifted_at, 'UTC')])->all());
    }

    /** Verpasste Ereignisse nachtragen und Zeilen entfernen, die keine Nachfrist mehr braucht (täglich vor dem Lösch-Job). */
    public static function reconcile(): void
    {
        $now = CarbonImmutable::now('UTC');
        $installed = ProcessingRestrictions::installed();
        foreach (self::RESOURCES as $resource) {
            $active = self::restricted($resource)->get(['id', 'record_id', 'created_at']);
            foreach ($active as $row) {
                self::started(Organization::id(), (string) $row->id, $resource, (string) $row->record_id, CarbonImmutable::parse((string) $row->created_at, 'UTC'));
            }
            // fehlt die Tabelle des Core, ist unbekannt, ob die Einschränkung noch gilt: dann bleibt die Zeile offen und hält
            if ($installed) {
                self::periods($resource)->whereNull('lifted_at')->whereNotIn('restriction_id', DB::table(ProcessingRestrictions::TABLE)->select('id'))->update(['lifted_at' => $now->toDateTimeString(), 'updated_at' => $now->toDateTimeString()]);
            }
            foreach (self::periods($resource)->whereNotIn('record_id', DB::table($resource)->select('id'))->distinct()->pluck('record_id') as $id) {
                self::forget($resource, (string) $id);
            }
            if ($resource === self::STUDENTS) {
                continue;   // bis das Kind gelöscht ist, höchstens drei Monate nach dem Stichtag: Eine verbrauchte Nachfrist beginnt nicht neu
            }
            foreach (self::periods($resource)->get(['record_id', 'restricted_at', 'lifted_at'])->groupBy('record_id') as $id => $periods) {
                // 30 Tage nach dem letzten Ende wirkt keine Nachfrist mehr, wann auch immer die Frist ablief. Sonst bliebe bei Konten und
                // Schullaufbahn über Jahre stehen, dass jemand eingeschränkt war
                if ($periods->every(fn (object $p): bool => $p->lifted_at !== null && CarbonImmutable::parse((string) $p->lifted_at, 'UTC')->addDays(self::GRACE_DAYS)->lte($now))) {
                    self::periods($resource)->where('record_id', (string) $id)->delete();
                }
            }
        }
    }

    /** Der Datensatz ist gelöscht: Zeiten entfernen, der Core vergisst die Einschränkung und leert den Bezug im Protokoll. */
    public static function forget(string $resource, string $recordId, ?string $organizationId = null): void
    {
        $organizationId ??= Organization::id();
        $periods = DB::table(self::TABLE)->where('organization_id', $organizationId)->where('resource', $resource)->where('record_id', $recordId)->delete();
        if ($periods > 0 || ProcessingRestrictions::isRestricted($organizationId, $resource, strtolower($recordId))) {
            ProcessingRestrictions::forgetRecord($organizationId, $resource, strtolower($recordId));
        }
    }

    private static function started(string $organizationId, string $restrictionId, string $resource, string $recordId, ?CarbonImmutable $at = null): void
    {
        if (! in_array($resource, self::RESOURCES, true) || ! Str::isUuid($recordId)) {
            return;
        }
        $now = CarbonImmutable::now('UTC')->toDateTimeString();
        DB::table(self::TABLE)->insertOrIgnore(['id' => (string) Str::uuid7(), 'organization_id' => strtolower($organizationId), 'restriction_id' => strtolower($restrictionId),
            'resource' => $resource, 'record_id' => strtolower($recordId), 'restricted_at' => $at?->toDateTimeString() ?? $now, 'lifted_at' => null, 'created_at' => $now, 'updated_at' => $now]);
    }

    private static function ended(string $organizationId, string $restrictionId, string $resource, string $recordId): void
    {
        self::started($organizationId, $restrictionId, $resource, $recordId);   // falls der Beginn fehlt
        $now = CarbonImmutable::now('UTC')->toDateTimeString();
        DB::table(self::TABLE)->where('organization_id', strtolower($organizationId))->where('restriction_id', strtolower($restrictionId))
            ->update(['lifted_at' => $now, 'updated_at' => $now]);
    }

    /** @param  Collection<int, covariant object>  $periods */
    private static function waits(Collection $periods, CarbonInterface $asOf, ?CarbonInterface $due): bool
    {
        $times = [];
        foreach ($periods as $period) {
            ['restricted_at' => $from, 'lifted_at' => $to] = (array) $period;
            if ($to === null) {
                return true;
            }
            $to = CarbonImmutable::parse((string) $to, 'UTC');
            if ($due === null || $to->gte($due)) {
                $times[] = [CarbonImmutable::parse((string) $from, 'UTC')->getTimestamp(), $to->getTimestamp()];
            }
        }
        if ($times === []) {
            return false;
        }
        // frei verstrichene Zeit seit dem ersten Ende nach Fristablauf; während einer erneuten Einschränkung ruht die Nachfrist
        sort($times);
        $free = $asOf->getTimestamp() - $times[0][1];
        foreach (array_slice($times, 1) as [$from, $to]) {
            $free -= $to - $from;
        }

        return $free < self::GRACE_DAYS * 86400;
    }

    private static function periods(string $resource): Builder
    {
        return DB::table(self::TABLE)->where('organization_id', Organization::id())->where('resource', $resource);
    }

    /** Geltende Einschränkungen beim Core; ohne dessen Tabelle keine. */
    private static function restricted(string $resource): Builder
    {
        // eine leere Abfrage auf die eigene Tabelle, solange die des Core fehlt
        return ProcessingRestrictions::installed()
            ? DB::table(ProcessingRestrictions::TABLE)->where('organization_id', Organization::id())->where('resource', $resource)
            : DB::table(self::TABLE)->whereRaw('1 = 0');
    }
}
