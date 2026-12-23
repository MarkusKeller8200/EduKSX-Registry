<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Gesperrte Konten behalten und löschen (#488):
| - users.deletion_learner: Der offene Antrag auf Löschung gilt ohne die Wartezeit nach der Sperre, weil das Konto einer lernenden Person
|   gehört (KONZEPT-ROLLEN GR7). Endet mit dem Antrag;
| - users.ident_kept_reason: Grund aus fester Liste, weshalb die Schule ein Konto nach einer Löschmeldung behielt (KONZEPT-ANMELDUNG VK14 c).
|   Endet mit users.ident_kept_at; bei früher behaltenen Konten leer.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->boolean('deletion_learner')->default(false);
            $t->string('ident_kept_reason', 20)->nullable();
        }, [
            'ident_kept_reason' => ['users_ident_kept_reason_check', '"ident_kept_reason" is null or "ident_kept_reason" in (\'report_wrong\', \'proceeding\', \'legal_retention\')'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('users')->where('deletion_learner', true)->orWhereNotNull('ident_kept_reason')->exists()) {
            throw new RuntimeException('Es bestehen Anträge auf Löschung von Konten lernender Personen oder Gründe zum Behalten; Rückgängig machen würde sie verlieren.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_kept_reason'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('deletion_learner'));
    }
};
