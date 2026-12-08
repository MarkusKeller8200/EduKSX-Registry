<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Prüfstand der Sek-Verwaltung je Formular (#113, Plan P1 Entscheid E4): keine Klartext-Statusspalte (Auflage 12). Der
| Stand wird berechnet: «geprüft» ⇔ abgeschlossen und reviewed_at >= submitted_at; erneutes Abschliessen macht die
| Prüfung damit von selbst ungültig. Prüfende Person als einfacher Fremdschlüssel mit SET NULL (wie Escola-Zuordnung).
| Additiv; die Löschung folgt dem Formular (Auflage 247, #22).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->timestamp('reviewed_at')->nullable();
            $t->uuid('reviewed_by_id')->nullable();
            $t->index('reviewed_by_id', 'transition_forms_reviewed_by_index');
        }, [
            'reviewed_by_id' => ['transition_forms_reviewed_by_check', '"reviewed_by_id" is null or "reviewed_at" is not null'],
        ], [
            'reviewed_by_id' => ['users', 'set null'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropIndex('transition_forms_reviewed_by_index');
        });
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn(['reviewed_by_id', 'reviewed_at']));
    }
};
