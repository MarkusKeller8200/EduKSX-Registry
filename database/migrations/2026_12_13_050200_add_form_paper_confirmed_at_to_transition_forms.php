<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| «Papier liegt vor» für das Formular (Entscheid Markus 11.12.2026 zu Z5 aus #189): Zeitpunkt, an dem die Verwaltung
| bestätigt, dass das von den Eltern unterschriebene Formular auf Papier vorliegt. Gegenstück zu
| paper_signature_confirmed_at (Rückseite); ZE1 und ZE2 nutzen das bestehende placement_decisions.signed_form_received_on.
| Nur der Zeitpunkt, kein Scan (Auflage 618). Beim Wiederöffnen geleert. Additiv, PostgreSQL und SQLite.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->timestamp('form_paper_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('form_paper_confirmed_at');
        });
    }
};
