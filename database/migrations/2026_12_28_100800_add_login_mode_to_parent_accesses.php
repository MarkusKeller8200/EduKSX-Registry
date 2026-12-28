<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anmeldung im Elternzugang ohne Brief (#745, U113): je Zugang «letter» (Vorgabe, wie bisher) oder «mail» (Einmalcode auf
| Anforderung). «mail» gibt es nur mit dem Zeitpunkt, zu dem die Klassenlehrperson die Angaben der Person bestätigt hat, und nie
| zusammen mit einem Code vom Brief. login_mode_reset_at: wann die Verwaltung zuletzt auf Brief zurückgestellt hat.
|
| down() bricht ab, solange jemand ohne Brief angemeldet wird: Der Zugang wäre danach stillschweigend unbrauchbar.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('login_mode_confirmed_at')->nullable();
            $t->timestamp('login_mode_reset_at')->nullable();
        });
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->string('login_mode', 10)->default('letter');
        }, [
            'login_mode' => ['parent_accesses_login_mode_check', "login_mode = 'letter' OR (login_mode = 'mail' AND login_mode_confirmed_at IS NOT NULL AND code_hash IS NULL)"],
        ]);
    }

    public function down(): void
    {
        if (DB::table('parent_accesses')->where('login_mode', 'mail')->exists()) {
            throw new RuntimeException('Es gibt Elternzugänge ohne Brief; zuerst auf Brief umstellen.');
        }
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn('login_mode'));
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn(['login_mode_confirmed_at', 'login_mode_reset_at']));
    }
};
