<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Gelieferter Stand für die Listen der Primarschulgemeinde (#1031, DB-Standard RS12 b): je Lieferung und Kind höchstens ein Eintrag.
| payload: verschlüsselt (App-Schlüssel), ohne AHV-Nummer, Herkunft, Sprache und besondere Angaben; diese stehen getrennt verschlüsselt in
| protected_payload, damit der normale Abruf sie nie lädt. Keine Übernahme bestehender Kinder:
| Der Stand in der Registry kann Änderungen der Sekundarschule enthalten. down() löscht nur diese Kopie.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivered_students', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('municipality_delivery_id');
            $t->uuid('transition_student_id');
            $t->text('payload');
            $t->text('protected_payload')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'delivered_students_org_id_unique');
            $t->unique(['organization_id', 'municipality_delivery_id', 'transition_student_id'], 'delivered_students_student_unique');
            $t->index(['organization_id', 'transition_student_id'], 'delivered_students_student_index');
            $t->foreign(['organization_id', 'municipality_delivery_id'], 'delivered_students_delivery_fk')
                ->references(['organization_id', 'id'])->on('municipality_deliveries')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'delivered_students_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('delivered_students');
    }

    public function down(): void
    {
        Schema::dropIfExists('delivered_students');
    }
};
