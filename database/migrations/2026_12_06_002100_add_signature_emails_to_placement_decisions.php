<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| ZE2 über Deepsign (#16, Entscheid E3 vom 2026-12-06): Lehrperson(en) Sekundarschule und Schulleitung Primarschule
| unterschreiben auch digital. Ihre E-Mail-Adressen erfasst die Klassenlehrperson im ZE2-Teil; verschlüsselt mit dem
| App-Schlüssel (kein CHECK auf verschlüsselten Spalten, geprüft in der Validierung). Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->text('school_head_email')->nullable();
            $t->text('secondary_teacher_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn(['school_head_email', 'secondary_teacher_email']);
        });
    }
};
