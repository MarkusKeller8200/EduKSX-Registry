<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Gesperrte Konten der Verwaltung Sek löschen (#436, docs/plan/PLAN-436-KONTEN-LOESCHEN-2026-12.md). Additiv:
| - users.ident_held, ident_held_at: von EduKSX-Ident gemeldete und zurückgehaltene Löschung bzw. Sperre. Bisher nur im
|   Sicherheitsprotokoll, dessen Einträge nach 365 Tagen ablaufen;
| - users.deletion_requested_at, deletion_requested_by_id, deletion_reference: offener Antrag auf Löschung eines
|   geschützten Kontos, den eine zweite Person bestätigt;
| - users.protected_at: wann das Konto zuletzt eine geschützte Rolle verlor. Entsperren und erneutes Sperren ändern nichts
|   daran, sonst liesse sich die zweite Person umgehen;
| - role_requests.decider_deleted: Die bestätigende Person ist gelöscht. Der CHECK verlangte sie bisher immer; ein Konto,
|   das einmal bestätigt hat, liess sich darum nicht löschen.
| Keine neuen Personendaten: Konto-ID, Zeitpunkte und Geschäftsnummer.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->string('ident_held', 10)->nullable();
            $t->timestamp('ident_held_at')->nullable();
            $t->timestamp('deletion_requested_at')->nullable();
            $t->uuid('deletion_requested_by_id')->nullable();
            $t->string('deletion_reference', 50)->nullable();
            $t->timestamp('protected_at')->nullable();
            $t->index('deletion_requested_by_id', 'users_deletion_requested_by_index');
        }, [
            'ident_held' => ['users_ident_held_check', '"ident_held" is null or "ident_held" in (\'lock\', \'delete\')'],
            'ident_held_at' => ['users_ident_held_at_check', '("ident_held" is null) = ("ident_held_at" is null)'],
            'deletion_requested_at' => ['users_deletion_locked_check', '"deletion_requested_at" is null or "disabled_at" is not null'],
            'deletion_requested_by_id' => ['users_deletion_requested_by_check', '"deletion_requested_by_id" is null or ("deletion_requested_by_id" <> "id" and "deletion_requested_at" is not null)'],
            'deletion_reference' => ['users_deletion_reference_check', '("deletion_reference" is null) = ("deletion_requested_at" is null)'],
        ], [
            'deletion_requested_by_id' => ['users', 'set null'],
        ]);
        StrictSchema::addColumns('role_requests', function (Blueprint $t): void {
            $t->boolean('decider_deleted')->default(false);
        }, [
            'decider_deleted' => ['role_requests_decider_deleted_check', 'not "decider_deleted" or "decided_by_id" is null'],
        ]);
        StrictSchema::replaceChecks('role_requests', [
            'role_requests_approved_check' => '"status" <> \'approved\' or "decided_by_id" is not null or "decider_deleted"',
        ]);
        // vorsichtig: Bei bestehenden Konten ist die frühere Rolle nicht bekannt, jeder Rollenwechsel zählt
        DB::table('users')->whereNotNull('role_changed_at')->update(['protected_at' => DB::raw('role_changed_at')]);
        $this->takeOverReports();
    }

    /** Offene Meldungen aus dem Sicherheitsprotokoll ans Konto übernehmen; Löschung vor Sperre, erledigte Sperren nicht. */
    private function takeOverReports(): void
    {
        $events = DB::table('security_events')->where('action', 'account.ident_held')->whereNotNull('target_id')->orderBy('id')->get(['target_id', 'details', 'occurred_at']);
        foreach ($events as $event) {
            $details = is_string($event->details) ? json_decode($event->details, true) : null;
            $kind = is_array($details) ? ($details['kind'] ?? null) : null;
            if ($kind !== 'delete' && $kind !== 'lock') {
                continue;
            }
            // seit der Meldung einmal gesperrt: erledigt, auch wenn das Konto heute wieder aktiv ist
            if ($kind === 'lock' && DB::table('security_events')->where('action', 'account.disabled')->where('occurred_at', '>=', $event->occurred_at)
                ->where('details', 'like', '%'.$event->target_id.'%')->exists()) {
                continue;
            }
            $query = DB::table('users')->where('id', $event->target_id);
            $query = $kind === 'lock' ? $query->whereNull('ident_held')->whereNull('disabled_at') : $query->where(fn ($q) => $q->whereNull('ident_held')->orWhere('ident_held', 'lock'));
            $query->update(['ident_held' => $kind, 'ident_held_at' => $event->occurred_at]);
        }
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('ident_held')->orWhereNotNull('deletion_requested_at')->exists()
            || DB::table('role_requests')->where('decider_deleted', true)->exists()) {
            throw new RuntimeException('Es bestehen gemeldete Löschungen, Anträge auf Löschung oder Nachweise gelöschter Konten; Rückgängig machen würde sie verlieren.');
        }
        StrictSchema::replaceChecks('role_requests', ['role_requests_approved_check' => '"status" <> \'approved\' or "decided_by_id" is not null']);
        Schema::table('role_requests', fn (Blueprint $t) => $t->dropColumn('decider_deleted'));
        Schema::table('users', fn (Blueprint $t) => $t->dropIndex('users_deletion_requested_by_index'));
        // zuerst die Spalten, deren CHECK auf eine andere verweist (SQLite)
        foreach (['protected_at', 'deletion_reference', 'deletion_requested_by_id', 'deletion_requested_at', 'ident_held_at', 'ident_held'] as $column) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
