<?php

namespace App\Access;

use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Erasure\ErasureRegister;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Konto löschen (#410, #436, Auflage 1285): gemeinsamer Weg für alle Stellen, damit die Kennung überall verschwindet.
 * Der Nachweis nennt das Konto nur als Ziel; `SecurityLog::forget()` entfernt danach die Kennung, das Pseudonym hält
 * die Kette gültig. Einträge aus AccountLog bleiben lesbar; nur ältere mit der Kennung in den Angaben werden zur
 * leeren Hülle, auch vor Ablauf der Frist. Die Verknüpfung mit Ident entfernt das Modell (User::booted).
 *
 * Zuletzt kommt die Kennung ins Löschregister (Auflage 1343): Nach einer Wiederherstellung löscht {@see reapply()} das
 * Konto erneut. Scheitert das Register, bleibt alles unverändert.
 *
 * Bedingungen, die sich bis zur Sperre ändern können, gehören in `$assert` (#417): Es erhält das gesperrte, neu
 * gelesene Konto und bricht mit einer Ausnahme ab; dann bleibt alles unverändert.
 */
final class AccountDeletion
{
    /** Art des Eintrags im Löschregister. */
    public const REGISTER_KIND = 'account';

    /** Meldung bei eingeschränkter Bearbeitung, ohne den Grund (#506). */
    public const WAITS = 'Das Konto kann zurzeit nicht gelöscht werden.';

    /**
     * @param  array<string, mixed>  $details  Angaben zum Nachweis, ohne Kennung des Kontos
     * @param  (Closure(User): void)|null  $assert  Prüfung nach der Sperre
     * @param  string|null  $reference  Geschäftsnummer
     * @param  (Closure(User): void)|null  $notify  Mitteilung, eingereiht in derselben Transaktion: ohne sie keine Löschung
     * @param  'retention'|'source'  $cause  Grund im Löschregister: Frist abgelaufen oder in Ident gelöscht
     * @return bool false, wenn das Konto inzwischen gelöscht ist oder wegen einer Einschränkung bleibt (#506)
     */
    public static function delete(User $user, string $action, array $details = [], ?Actor $actor = null, ?Closure $assert = null, ?string $reference = null, string $cause = 'retention', ?Closure $notify = null): bool
    {
        return DB::transaction(function () use ($user, $action, $details, $actor, $assert, $reference, $cause, $notify): bool {
            // zuerst das Konto sperren, wie beim Bestätigen: gleiche Reihenfolge Konto, dann Protokoll
            $locked = User::query()->lockForUpdate()->find($user->id);
            if (! $locked instanceof User) {
                return false;
            }
            if ($assert !== null) {
                $assert($locked);
            }
            if (RestrictionHold::pending(RestrictionHold::ACCOUNTS, $locked->id, now())) {
                return false;
            }
            SecurityLog::step($action, ['type' => 'account', 'id' => $user->id], 'ok', $user->organization_id, $details, $reference, $actor);
            self::purge($locked);
            if ($notify !== null) {
                $notify($locked);
            }
            // als letzter Schritt: Die Datei nimmt ein Zurückrollen nicht zurück
            ErasureRegister::record(self::REGISTER_KIND, $user->id, $cause);

            return true;
        });
    }

    /**
     * Nach dem Zurückspielen einer Sicherung: Konten aus dem Löschregister erneut löschen. Kennungen von Ident aus dem
     * Register treffen kein Konto; eine zurückgehaltene Löschung führt dieser Weg also nie aus.
     *
     * @param  list<string>  $ids
     */
    public static function reapply(array $ids): int
    {
        $count = 0;
        foreach (array_filter($ids, Str::isUuid(...)) as $id) {
            $count += DB::transaction(function () use ($id): int {
                $user = User::acrossOrganizations()->lockForUpdate()->find($id);
                if (! $user instanceof User) {
                    return 0;
                }
                // jede Schule für sich: Zugänge und Protokoll gehören zur Schule des Kontos
                Organization::run($user->organization_id, fn () => self::purge($user));

                return 1;
            });
        }

        return $count;
    }

    private static function purge(User $user): void
    {
        app(AccountAdministration::class)->endSessions($user);
        // bestätigte Rollenanträge anderer bleiben als Nachweis, ohne die Kennung (CHECK role_requests_approved_check)
        DB::table('role_requests')->where('decided_by_id', $user->id)->where('target_user_id', '!=', $user->id)
            ->update(['decided_by_id' => null, 'decider_deleted' => true]);
        // Spalten ohne Fremdschlüssel
        DB::table('import_runs')->where('started_by_id', $user->id)->update(['started_by_id' => null]);
        DB::table('settings')->where('updated_by_id', $user->id)->update(['updated_by_id' => null]);
        // verantwortliche Person einer Einschulung (#571): Funktion und Telefon gehören zu ihr
        foreach (['administration', 'technology'] as $role) {
            $rounds = DB::table('transition_rounds')->where($role.'_contact_id', $user->id);
            // auch der Prüfwert über Name, E-Mail, Funktion und Telefon bleibt nicht stehen
            DB::table('transition_planning_confirmations')->where('point', $role.'_contact')
                ->whereIn('transition_round_id', (clone $rounds)->select('id'))->update(['fingerprint' => str_repeat('0', 64)]);
            $rounds->update([$role.'_contact_id' => null, $role.'_contact_function' => null, $role.'_contact_phone' => null]);
        }
        foreach (['created_by_id', 'updated_by_id'] as $column) {
            DB::table('mail_connections')->where($column, $user->id)->update([$column => null]);
        }
        AccountLog::forget($user->id);
        DataChanges::forget($user->id);
        self::forgetInHistory($user->id);
        SecurityLog::forget($user->id);
        $user->delete();
    }

    /** Kennung in der Historie anderer Datensätze entfernen, z. B. `decided_by_id` eines Rollenantrags (#436, Auflage 1342). */
    private static function forgetInHistory(string $id): void
    {
        $table = DataChanges::table();
        $rows = DB::table($table)->whereRaw('cast(changes as text) like ?', ['%'.$id.'%'])
            ->where(fn (Builder $q) => $q->where('subject_type', '!=', 'users')->orWhere('subject_id', '!=', $id))->get(['id', 'changes']);
        foreach ($rows as $row) {
            $changes = json_decode((string) $row->changes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($changes)) {
                continue;
            }
            array_walk_recursive($changes, function (mixed &$value) use ($id): void {
                if (is_string($value) && strcasecmp($value, $id) === 0) {
                    $value = null;
                }
            });
            DB::table($table)->where('id', $row->id)->update(['changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
    }
}
