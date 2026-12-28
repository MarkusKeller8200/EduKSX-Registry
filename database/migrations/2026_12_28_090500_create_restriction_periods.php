<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fristenlauf bei eingeschränkter Bearbeitung (#506, DB-Standard B13 EB6): Beginn und Ende je Einschränkung. Der Core löscht seine Zeile beim
| Aufheben; ohne das Ende liesse sich die Nachfrist nicht berechnen. Ohne Geschäftsnummer, Grund und Konto. record_id ohne Fremdschlüssel,
| weil er je nach resource auf eine andere Tabelle zeigt (App\Retention\RestrictionHold räumt auf).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restriction_periods', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('restriction_id');
            $t->string('resource', 30);
            $t->uuid('record_id');
            $t->timestamp('restricted_at');
            $t->timestamp('lifted_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'restriction_id'], 'restriction_periods_restriction_unique');
            $t->index(['organization_id', 'resource', 'record_id'], 'restriction_periods_record_index');
        });
        StrictSchema::harden('restriction_periods', [
            'restriction_periods_resource_check' => '"resource" in (\'transition_students\', \'learners\', \'users\')',
            'restriction_periods_lifted_check' => '"lifted_at" is null or "lifted_at" >= "restricted_at"',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('restriction_periods');
    }
};
