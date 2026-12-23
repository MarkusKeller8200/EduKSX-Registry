<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Letzte Meldung aus EduKSX-Ident, dass die Zugehörigkeit endete (#432, Auflage 1462, EduKSX-Core #502): Der Bestandsabgleich weckt
| ein gesperrtes Konto nur, wenn seine Auskunft neuer ist. Additiv; leer = vor dieser Migration gesperrt, dann zählt disabled_at.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('ident_ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_ended_at'));
    }
};
