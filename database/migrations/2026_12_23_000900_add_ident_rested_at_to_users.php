<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Beginn des Ruhens nach dem Bestandsabgleich mit EduKSX-Ident (#432, EduKSX-Architektur #380, GR11): Ab dann zählen die 90 Tage
| für die Prüfung, nicht erst ab der Sperre. Additiv; leer = kein Ruhen vor der Sperre, dann zählt disabled_at.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('ident_rested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_rested_at'));
    }
};
