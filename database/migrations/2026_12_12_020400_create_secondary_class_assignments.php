<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einteilung eines Kindes in Sek-Schulhaus und Sek-Klasse (#31, K2, Entscheide F4–F6, F8). Eigene Tabelle statt Spalten
| an transition_students (keine Kollision mit Paket H, #180); höchstens eine Zeile je Kind.
|
| - Kind: (organization_id, transition_round_id, transition_student_id) → transition_students «cascade» (gelöscht mit
|   dem Kind bzw. der Einschulung; «nicht eintretend» löscht die Einteilung im Code, Auflage 535)
| - Schulhaus Pflicht, Klasse optional (F5: erst Schulhaus, Klasse später). Die Klasse prüft zwei Fremdschlüssel:
|   gleiche Einschulung (organization_id, transition_round_id, secondary_class_id) und gleiches Schulhaus
|   (organization_id, secondary_school_house_id, secondary_class_id). Alle «no action» (nicht RESTRICT): Beim Löschen der
|   Einschulung entfernt die Kaskade Kinder, Klassen und Einteilungen in derselben Anweisung.
| - Die beiden Klassen-Fremdschlüssel sind unter PostgreSQL DEFERRABLE INITIALLY DEFERRED (geprüft beim Commit): Die
|   Kaskade Einschulung → Sek-Klasse und Einschulung → (Primarklasse →) Kind → Einteilung läuft über verschiedene
|   Trigger; ohne Aufschub hinge das Gelingen von deren Reihenfolge ab. SQLite prüft ohnehin am Ende der Anweisung und
|   kennt die Angabe hier nicht (Grammatik lässt sie weg). Eine Klasse mit Kindern lässt sich trotzdem nicht löschen:
|   Die Anweisung gelingt, der Commit scheitert (der Code prüft vorher und meldet die Anzahl).
| - division_at_assignment: massgebende Abteilung beim Einteilen, verschlüsselt (besonders schützenswert), nur für den
|   Hinweis «Abteilung geändert seit Einteilung» (K2.9)
| - assigned_at/assigned_by_id: letzte Änderung; Person als einfacher Verweis mit SET NULL (zusammengesetzt würde
|   «set null» auch organization_id leeren)
| - changed_after_completion_at: Umteilung nach dem Abschlussvermerk (F8)
|
| down() bricht ab, sobald Einteilungen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_class_assignments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->uuid('secondary_school_house_id');
            $t->uuid('secondary_class_id')->nullable();
            // verschlüsselt (A/B/C)
            $t->text('division_at_assignment')->nullable();
            $t->timestamp('assigned_at');
            $t->uuid('assigned_by_id')->nullable();
            $t->timestamp('changed_after_completion_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'secondary_class_assignments_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'secondary_class_assignments_student_unique');
            // je Fremdschlüssel ein Index mit genau seinen Spalten (DB-Standard E5); der Index (Schulhaus, Klasse) deckt
            // auch den Fremdschlüssel auf das Schulhaus ab
            $t->index(['organization_id', 'transition_round_id', 'transition_student_id'], 'secondary_class_assignments_student_index');
            $t->index(['organization_id', 'transition_round_id', 'secondary_class_id'], 'secondary_class_assignments_class_round_index');
            $t->index(['organization_id', 'secondary_school_house_id', 'secondary_class_id'], 'secondary_class_assignments_class_house_index');
            $t->index('assigned_by_id', 'secondary_class_assignments_assigned_by_index');
            $t->foreign(['organization_id', 'transition_round_id', 'transition_student_id'], 'secondary_class_assignments_student_fk')
                ->references(['organization_id', 'transition_round_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'secondary_class_assignments_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->noActionOnDelete();
            $t->foreign(['organization_id', 'transition_round_id', 'secondary_class_id'], 'secondary_class_assignments_class_round_fk')
                ->references(['organization_id', 'transition_round_id', 'id'])->on('secondary_classes')->noActionOnDelete()
                ->deferrable()->initiallyImmediate(false);
            $t->foreign(['organization_id', 'secondary_school_house_id', 'secondary_class_id'], 'secondary_class_assignments_class_house_fk')
                ->references(['organization_id', 'secondary_school_house_id', 'id'])->on('secondary_classes')->noActionOnDelete()
                ->deferrable()->initiallyImmediate(false);
            $t->foreign('assigned_by_id', 'secondary_class_assignments_assigned_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('secondary_class_assignments', [
            'secondary_class_assignments_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('secondary_class_assignments') && DB::table('secondary_class_assignments')->exists()) {
            throw new RuntimeException('Es bestehen Klasseneinteilungen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('secondary_class_assignments');
    }
};
