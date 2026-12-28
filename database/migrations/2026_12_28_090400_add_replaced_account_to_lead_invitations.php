<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Leitung einer abgebenden Schulgemeinde über EduKSX-Ident (#510 Paket 6h, Auflage 1545):
| - transition_lead_invitations.replaces_user_id nennt während der Übergabe an EduKSX-Ident das bisherige Konto dieser Person in der Registry.
|   Mit der Übernahme sperrt es die Registry, damit nie beide zugleich gelten. Die Einladung und damit die Angabe bestehen höchstens 14 Tage.
| - users_ident_only_check: Auch ein Konto einer Primarschulgemeinde darf ohne eigenes Passwort bestehen, bisher nur eines der Verwaltung Sek.
| Additiv und erweiternd, ohne Datenübernahme.
*/
return new class extends Migration
{
    private const NAME = 'users_ident_only_check';

    /** Stand nach 2026_12_23_000800 */
    private const BEFORE = '"emergency_no" is null and "sending_municipality_id" is null and not "is_test_persona"';

    private const AFTER = '"emergency_no" is null and not "is_test_persona"';

    private const RULE = '"ident_only_at" is null or ("two_factor_secret" is null and "two_factor_confirmed_at" is null and "two_factor_recovery_codes" is null and "two_factor_last_step" is null and %s)';

    public function up(): void
    {
        StrictSchema::addColumns('transition_lead_invitations', function (Blueprint $t): void {
            $t->uuid('replaces_user_id')->nullable();
            $t->index('replaces_user_id', 'transition_lead_invitations_replaces_index');
        }, [
            'replaces_user_id' => ['transition_lead_invitations_replaces_check', '"replaces_user_id" is null or "state" = \'handed_over\''],
        ], [
            'replaces_user_id' => ['users', 'set null'],
        ]);
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('ident_only_at')->whereNotNull('sending_municipality_id')->exists()) {
            throw new RuntimeException('Es bestehen Konten von Leitungen aus EduKSX-Ident; zuerst ihre Zugänge beenden und die Konten löschen.');
        }
        $this->apply(self::AFTER, self::BEFORE);
        Schema::table('transition_lead_invitations', fn (Blueprint $t) => $t->dropIndex('transition_lead_invitations_replaces_index'));
        Schema::table('transition_lead_invitations', fn (Blueprint $t) => $t->dropColumn('replaces_user_id'));
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('users', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, $from, $to));

            return;
        }
        DB::statement(sprintf('alter table "users" drop constraint "%s"', self::NAME));
        DB::statement(sprintf('alter table "users" add constraint "%s" check (%s)', self::NAME, sprintf(self::RULE, $to)));
    }
};
