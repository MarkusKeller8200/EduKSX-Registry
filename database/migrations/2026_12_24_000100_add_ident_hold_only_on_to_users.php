<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Konto nur noch für den Halt (#508, KONZEPT-ROLLEN GR11, EduKSX-Architektur #422 Punkt 2):
| - users.ident_hold_only_on: seit wann die Person über Ident nur noch mit einer Funktion für den Halt angemeldet ist (Anmeldung oder Wegfall
|   der anderen Funktionen in der Sitzung). Leer nach einer solchen, nach dem Sperren und Entsperren und nach dem Ende der Zuordnung.
| Additiv: Ein früherer Code kennt die Spalte nicht und lässt sie stehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->date('ident_hold_only_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_hold_only_on'));
    }
};
