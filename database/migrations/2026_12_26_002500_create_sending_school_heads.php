<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anschrift je Schulhaus und Schulleitungen der Primarschule je Einschulung (#596, AD48, Auflagen 1590, 1595).
|
| - sending_schools: Strasse, PLZ und Ort, freiwillig, keine Personennamen
| - sending_school_heads: Vorname, Name und dienstliche E-Mail, nur als Kontakt für Einladungen zu Gesprächen; mehrere je
|   Schulhaus, je Einschulung neu. Eine Adresse je Einschulung und Schulhaus nur einmal
| - Einschulung «cascade» (gelöscht mit der Einschulung); Schulhaus ohne Kaskade: ein Schulhaus mit Schulleitungen lässt
|   sich nicht löschen
|
| down() bricht ab, sobald Schulleitungen erfasst sind; erfasste Anschriften der Schulhäuser gehen verloren.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_schools', function (Blueprint $t): void {
            $t->string('postal_street', 100)->nullable();
            $t->string('postal_locality', 100)->nullable();
        }, [
            'postal_street' => ['sending_schools_postal_street_check', '"postal_street" is null or length("postal_street") between 1 and 100'],
            'postal_locality' => ['sending_schools_postal_locality_check', '"postal_locality" is null or length("postal_locality") between 1 and 100'],
        ]);

        Schema::create('sending_school_heads', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_school_id');
            $t->string('given_name', 100);
            $t->string('family_name', 100);
            $t->string('email', 254);
            $t->string('email_normalized', 254);
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'transition_round_id', 'sending_school_id', 'email_normalized'], 'sending_school_heads_unique');
            $t->index(['organization_id', 'sending_school_id'], 'sending_school_heads_school_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'sending_school_heads_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_school_id'], 'sending_school_heads_school_fk')
                ->references(['organization_id', 'id'])->on('sending_schools');
        });
        StrictSchema::harden('sending_school_heads', [
            'sending_school_heads_given_name_check' => 'length("given_name") between 1 and 100',
            'sending_school_heads_family_name_check' => 'length("family_name") between 1 and 100',
            'sending_school_heads_email_check' => 'length("email") between 3 and 254',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('sending_school_heads') && DB::table('sending_school_heads')->exists()) {
            throw new RuntimeException('Es sind Schulleitungen erfasst. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('sending_school_heads');
        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->dropColumn(['postal_street', 'postal_locality']);
        });
    }
};
