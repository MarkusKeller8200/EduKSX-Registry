<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Notiz zur Klassenlehrperson (#180, Feldliste #159 Teil B, Entscheid Markus 10.12.2026): nur dienstliche Angaben wie
| Stellenteilung oder Erreichbarkeit, höchstens 200 Zeichen (geprüft in der Anwendung, verschlüsselt mit dem
| App-Schlüssel). Sichtbar für die Primar-Verwaltung der Gemeinde und die Verwaltung Sek mit Verwaltungsrecht; nie in
| Mails, Protokollen, Exporten oder der API (Auflage 505). Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_teachers', function (Blueprint $t): void {
            $t->text('note')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_teachers', function (Blueprint $t): void {
            $t->dropColumn('note');
        });
    }
};
