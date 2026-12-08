<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sek-Formular je Einschulung (KONZEPT-MANDANTEN § 5, Entscheid M6, #124): Kopie der Einstellung «Formular der
| Sekundarschule verwenden» beim Anlegen. Aus = nur ZE1/ZE2 (VSA): ohne Gymnasium/Privatschule, Bemerkungen und PDF des
| Sek-Formulars; Deepsign unterschreibt dann die Zuteilungsentscheide (Entscheid A). Dazu die Kopie der Einstellung
| «Rückseite Sonderpädagogische Massnahmen verwenden» (special_needs_page, Entscheid B), unabhängig vom Formular.
| Bestehende Einschulungen behalten beides (true, Sek Bülach). Eingefroren wie das Sek-Modell (Auflagen 329, 338):
| kein Bearbeiten über die Oberfläche.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->boolean('school_form')->default(true);
            $t->boolean('special_needs_page')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(['school_form', 'special_needs_page']);
        });
    }
};
