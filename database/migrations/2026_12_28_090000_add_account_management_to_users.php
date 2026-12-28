<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Sperren und zweiter Faktor über den Core (#532, KONZEPT-ANMELDUNG ZF6, ZF9, PP6):
| - users.password_set_by_other_at: Passwort über einen Link per Mail oder von einer anderen Person gesetzt. 7 Tage lang geht das
|   Zurücksetzen des zweiten Faktors dann nur mit Code. Bei bestehenden Konten unbekannt, darum der Zeitpunkt der Migration;
| - users.lock_cause: Grund einer Sperre der Schule aus fester Liste (AccountManagement::LOCK_REASONS); unrecorded = vor dieser Migration gesperrt;
| - users.ident_locked_at: Sperre nach ident.user.disabled, neben einer Sperre der Schule. Sie hebt nie jemand von Hand auf;
| - users.locked_by_id: wer ein geschütztes Konto nach einem Sicherheitsvorfall gesperrt hat, damit eine andere Person entsperrt.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('password_set_by_other_at')->nullable();
            $t->string('lock_cause', 40)->nullable();
            $t->uuid('locked_by_id')->nullable();
            $t->timestamp('ident_locked_at')->nullable();
            $t->index('locked_by_id', 'users_locked_by_index');
        }, [
            'lock_cause' => ['users_lock_cause_check', '"lock_cause" is null or ("disabled_at" is not null and "lock_cause" in (\'left\', \'unused\', \'requested\', \'suspected_misuse\', \'unrecorded\'))'],
            'locked_by_id' => ['users_locked_by_check', '"locked_by_id" is null or ("locked_by_id" <> "id" and "disabled_at" is not null)'],
            'ident_locked_at' => ['users_ident_locked_check', '"ident_locked_at" is null or "disabled_at" is not null'],
        ], [
            'locked_by_id' => ['users', 'set null'],
        ]);
        DB::table('users')->whereNull('ident_only_at')->whereNull('emergency_no')->update(['password_set_by_other_at' => now()->toDateTimeString()]);
        self::existingLocks();
    }

    /** Wer hat schon gesperrte Konten gesperrt, die Schule oder EduKSX-Ident? Nach dem letzten Eintrag im Protokoll; ohne Eintrag bleibt es offen.
     * Ohne Verknüpfung kommt keine Anmeldung über Ident mehr, auch nach «Behalten» einer Löschmeldung: Dann entscheidet die Schule. */
    private static function existingLocks(): void
    {
        if (! Schema::hasTable('security_events')) {
            return;
        }
        foreach (DB::table('users')->whereNotNull('disabled_at')->whereNull('lock_reason')->get(['id', 'disabled_at']) as $user) {
            $details = DB::table('security_events')->where('action', 'account.disabled')
                ->where(fn (Builder $q) => $q->where('erasable_value', strtolower($user->id))->orWhere('details', 'like', '%'.$user->id.'%'))->orderByDesc('id')->value('details');
            if ($details === null) {
                continue;
            }
            $via = ((array) json_decode((string) $details, true))['via'] ?? null;
            DB::table('users')->where('id', $user->id)->update($via === 'ident' && DB::table('identity_links')->where('account_id', $user->id)->exists() ? ['ident_locked_at' => $user->disabled_at] : ['lock_cause' => 'unrecorded']);
        }
    }

    public function down(): void
    {
        if (DB::table('users')->where('lock_cause', '!=', 'unrecorded')->orWhereNotNull('locked_by_id')->orWhereNotNull('ident_locked_at')->exists()) {
            throw new RuntimeException('Es bestehen Gründe von Sperren oder Sperren aus EduKSX-Ident; Rückgängig machen würde sie verlieren.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropIndex('users_locked_by_index'));
        // zuerst die Spalten, deren CHECK auf eine andere verweist (SQLite)
        foreach (['ident_locked_at', 'locked_by_id', 'lock_cause', 'password_set_by_other_at'] as $column) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
