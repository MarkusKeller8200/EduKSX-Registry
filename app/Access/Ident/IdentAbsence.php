<?php

namespace App\Access\Ident;

use App\Access\AccountErasure;
use App\Models\User;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Events\IdentReconciliation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bestandsabgleich mit EduKSX-Ident (#431, KONZEPT-BESTANDSABGLEICH BA6): Der Core merkt an, welche Konten Ident nicht mehr
 * kennt («unknown») oder dieser Schule bzw. der Registry nicht mehr zuweist. Der Vermerk hält den Zugang an, ohne das Konto
 * zu sperren: Er verschwindet von selbst, sobald Ident die Person wieder nennt, und hebt nie eine andere Sperre auf.
 *
 * Nach der Bestätigung (frühestens 24 Stunden später) wird daraus eine Sperre. Gelöscht wird nie von selbst; darüber
 * entscheidet die Schule wie bei einer Meldung aus Ident (#436).
 */
final class IdentAbsence
{
    public const UNKNOWN = 'unknown';

    public const UNASSIGNED = 'unassigned';

    /** Ruht der Zugang dieses Kontos, auch mit Passwort? */
    public static function pauses(User $user): bool
    {
        return IdentReconciliation::isSuspended($user->id, self::counts($user) ? Organization::id() : null);
    }

    /**
     * Fragt der Abgleich nach diesem Konto, und zählen Austritt und fehlende Zuweisung? Erst, wenn Ident die Schule führt. Konten der Primar-Verwaltung gehören in Ident
     * zu einer Partner-Organisation; sie folgen mit EduKSX-Ident #37.
     */
    public static function counts(User $user): bool
    {
        return ! $user->isPrimaryOffice() && ! $user->isTransitionTeacher() && IdentRoles::leads();
    }

    /** Seit wann ruht das Konto? Ein Neubeginn der Bestätigung (`first_seen_at`) verschiebt den Beginn nicht. */
    public static function since(User $user): ?Carbon
    {
        if (! IdentReconciliation::installed()) {
            return null;
        }
        $scopes = [IdentReconciliation::ACCOUNT_SCOPE, ...(self::counts($user) ? [Organization::id()] : [])];
        $since = DB::table(IdentReconciliation::MARKS)->where('account_id', $user->id)->whereIn('organization_id', $scopes)->min('created_at');

        return is_string($since) ? Carbon::parse($since, 'UTC')->setTimezone(config('app.timezone')) : null;
    }

    /** Konten, die seit über 90 Tagen ruhen, ohne gesperrt zu sein, z. B. weil die Notbremse hält (GR11, Auflage 1461). */
    public static function overdue(): int
    {
        $open = array_keys(self::open());

        return $open === [] ? 0 : User::query()->whereKey($open)->get()
            ->filter(fn (User $user): bool => self::since($user)?->addDays(AccountErasure::REVIEW_DAYS)->isPast() ?? false)->count();
    }

    /** @return array<string, 'unknown'|'unassigned'> ruhende, nicht gesperrte Konten: Konto-ID → Grund */
    public static function open(): array
    {
        if (! IdentReconciliation::installed()) {
            return [];
        }
        $marks = DB::table(IdentReconciliation::MARKS)->whereIn('organization_id', [IdentReconciliation::ACCOUNT_SCOPE, Organization::id()])->get(['account_id', 'organization_id']);
        $users = User::query()->whereKey($marks->pluck('account_id')->unique()->all())->whereNull('disabled_at')->get()->keyBy('id');
        $open = [];
        foreach ($marks as $mark) {
            $id = (string) $mark->account_id;
            $user = $users->get($id);
            if (! $user instanceof User) {
                continue;
            }
            if ($mark->organization_id === IdentReconciliation::ACCOUNT_SCOPE) {
                $open[$id] = self::UNKNOWN;
            } elseif (self::counts($user)) {
                $open[$id] ??= self::UNASSIGNED;
            }
        }

        return $open;
    }

    /**
     * Bestätigte «unknown» als gemeldete Löschung festhalten: sperren und der Schule vorlegen. Bestätigt heisst: Vermerk
     * mindestens 24 Stunden alt, ein erfolgreicher Lauf danach, und die Notbremse hält nichts zurück.
     *
     * @return int Anzahl neu gemeldeter Konten
     */
    public static function reportDeleted(): int
    {
        $last = IdentReconciliation::enabled() && IdentReconciliation::installed() ? IdentReconciliation::lastSuccess() : null;
        if ($last === null || IdentReconciliation::holds() !== []) {
            return 0;
        }
        $confirmed = fn (): Builder => DB::table(IdentReconciliation::MARKS)->where('status', self::UNKNOWN)->where('organization_id', IdentReconciliation::ACCOUNT_SCOPE)
            ->where('first_seen_at', '<=', CarbonImmutable::instance($last)->subSeconds(IdentReconciliation::CONFIRM_AFTER));
        $reported = 0;
        foreach ($confirmed()->pluck('account_id') as $id) {
            // Vermerk erneut prüfen: Ein Lauf kann ihn inzwischen aufgehoben haben
            $reported += (int) DB::transaction(function () use ($confirmed, $id): bool {
                $open = $confirmed()->where('account_id', $id)->lockForUpdate()->exists()
                    && User::query()->whereKey((string) $id)->where(fn ($query) => $query->whereNull('ident_held')->orWhere('ident_held', '!=', IdentHeld::DELETE))->exists();
                if ($open) {
                    IdentHeld::report((string) $id, IdentHeld::DELETE);
                }

                return $open;
            });
        }

        return $reported;
    }

    /**
     * Konten mit offenem «unknown».
     *
     * @param  list<string>  $accountIds
     * @return list<string>
     */
    public static function unknown(array $accountIds): array
    {
        return array_values(DB::table(IdentReconciliation::MARKS)->where('organization_id', IdentReconciliation::ACCOUNT_SCOPE)->whereIn('account_id', $accountIds)
            ->pluck('account_id')->map(fn (mixed $id): string => (string) $id)->all());
    }
}
