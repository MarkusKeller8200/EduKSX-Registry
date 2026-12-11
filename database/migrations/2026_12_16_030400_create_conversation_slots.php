<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Gesprächsfenster für Eltern (#227, Paket E4, Auflage 748): Die Klassenlehrperson legt Zeitfenster ihrer Klasse an
| (Beginn, Dauer, Ort ≤ 200 Zeichen, nur Schulhaus/Raum) und gibt sie frei; Eltern buchen im Elternzugang ein Fenster.
| Die Buchung legt den Termin des Kindes in conversation_appointments (Z3) an.
|
| - conversation_slots: je Klasse, ohne Bezug zu einem Kind; UNIQUE (Klasse, Beginn). released_at: für Eltern sichtbar.
| - conversation_slot_bookings: Verbindung Fenster ↔ Termin. UNIQUE je Fenster (keine Doppelbuchung, auch bei
|   gleichzeitigen Buchungen) und UNIQUE je Termin (je Kind höchstens eine Buchung). Fremdschlüssel «cascade»: Löscht die
|   KLP den Termin, ist das Fenster wieder frei; gelöscht mit dem Fenster, der Klasse bzw. der Einschulung.
|
| down() bricht ab, sobald Fenster bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_slots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_class_id');
            // Europe/Zurich wie alle Zeitstempel
            $t->timestamp('starts_at');
            $t->integer('duration_minutes');
            $t->string('place', 200)->nullable();
            $t->timestamp('released_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'conversation_slots_org_id_unique');
            $t->unique(['organization_id', 'transition_class_id', 'starts_at'], 'conversation_slots_class_start_unique');
            $t->foreign(['organization_id', 'transition_class_id'], 'conversation_slots_class_fk')
                ->references(['organization_id', 'id'])->on('transition_classes')->cascadeOnDelete();
        });
        StrictSchema::harden('conversation_slots', [
            'conversation_slots_duration_check' => '"duration_minutes" between 5 and 240',
            'conversation_slots_place_check' => '"place" is null or length("place") between 1 and 200',
            'conversation_slots_lock_version_check' => '"lock_version" >= 0',
        ]);

        Schema::create('conversation_slot_bookings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('conversation_slot_id');
            $t->uuid('conversation_appointment_id');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'conversation_slot_bookings_org_id_unique');
            // keine Doppelbuchung: ein Fenster höchstens einmal, ein Termin (Kind) höchstens einmal
            $t->unique(['organization_id', 'conversation_slot_id'], 'conversation_slot_bookings_slot_unique');
            $t->unique(['organization_id', 'conversation_appointment_id'], 'conversation_slot_bookings_appointment_unique');
            $t->foreign(['organization_id', 'conversation_slot_id'], 'conversation_slot_bookings_slot_fk')
                ->references(['organization_id', 'id'])->on('conversation_slots')->cascadeOnDelete();
            $t->foreign(['organization_id', 'conversation_appointment_id'], 'conversation_slot_bookings_appointment_fk')
                ->references(['organization_id', 'id'])->on('conversation_appointments')->cascadeOnDelete();
        });
        StrictSchema::harden('conversation_slot_bookings');
    }

    public function down(): void
    {
        if (Schema::hasTable('conversation_slots') && DB::table('conversation_slots')->exists()) {
            throw new RuntimeException('Es bestehen Gesprächsfenster. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('conversation_slot_bookings');
        Schema::dropIfExists('conversation_slots');
    }
};
