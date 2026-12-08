<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Prüfquittung «Klassen und Klassenlehrpersonen geprüft» je Einschulung und Primarschulgemeinde (#112, Plan P1 E5).
| Höchstens eine Zeile je (Organisation, Einschulung, Gemeinde); zurücknehmen = Zeile löschen (Sicherheitsprotokoll).
| «veraltet» wird berechnet (Import oder Adressänderung nach reviewed_at, anderer Klassenbestand), nicht gespeichert;
| dafür hält `classes_signature` den Klassenbestand der Gemeinde beim Quittieren fest (SHA-256 über Klassen-IDs,
| Klassennamen, Schulhaus und zugeordnete Lehrpersonen-IDs; erkennt auch umbenannte oder gelöschte Klassen und
| geänderte Zuordnungen). Zusammengesetzte
| Fremdschlüssel (Mandantentrennung), gelöscht mit der Einschulung bzw. Gemeinde (Auflage 247, #22). Prüfende Person
| als einfacher Fremdschlüssel mit SET NULL.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_municipality_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_municipality_id');
            $t->timestamp('reviewed_at');
            $t->uuid('reviewed_by_id')->nullable();
            $t->string('classes_signature', 64);
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'transition_round_id', 'sending_municipality_id'], 'transition_municipality_reviews_unique');
            $t->index(['organization_id', 'sending_municipality_id'], 'transition_municipality_reviews_municipality_index');
            $t->index('reviewed_by_id', 'transition_municipality_reviews_reviewed_by_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_municipality_reviews_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_municipality_id'], 'transition_municipality_reviews_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities')->cascadeOnDelete();
            $t->foreign('reviewed_by_id', 'transition_municipality_reviews_reviewed_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('transition_municipality_reviews', [
            'transition_municipality_reviews_signature_check' => 'length("classes_signature") = 64',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('transition_municipality_reviews');
    }
};
