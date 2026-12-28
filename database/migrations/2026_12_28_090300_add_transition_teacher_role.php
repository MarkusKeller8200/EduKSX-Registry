<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Konto der abgebenden Klassenlehrperson aus EduKSX-Ident (#510 Paket 6g): erweitert nur die erlaubten Werte von users.role, und den neuen Wert
| gibt es nur ohne eigenes Passwort (ident_only_at). `transition_linked_on`: erster Zugang zu einer Klasse; fehlt er, wird das Konto gleich gelöscht. down() bricht ab, solange solche Konten bestehen.
*/
return new class extends Migration
{
    private const NAME = 'users_role_check';

    /** Stand nach 2026_12_23_000400 */
    private const BEFORE = '"role" in (\'admin\', \'editor\', \'emergency\', \'primary_office\', \'primary_office_admin\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    private const AFTER = self::BEFORE.' or ("role" = \'transition_teacher\' and "ident_only_at" is not null)';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->date('transition_linked_on')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'transition_teacher')->exists()) {
            throw new RuntimeException('Es bestehen Konten abgebender Lehrpersonen; zuerst ihre Zugänge beenden und die Konten löschen.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('transition_linked_on'));
        $this->apply(self::AFTER, self::BEFORE);
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('users', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, $from, $to));

            return;
        }
        DB::statement(sprintf('alter table "users" drop constraint "%s"', self::NAME));
        DB::statement(sprintf('alter table "users" add constraint "%s" check (%s)', self::NAME, $to));
    }
};
