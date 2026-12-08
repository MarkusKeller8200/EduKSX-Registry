<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sek-Modell je Einschulung (KONZEPT-MANDANTEN § 5, Entscheid M4, #124): Kopie der Vorgabe der Schule beim Anlegen –
| geführte Abteilungen (A,B,C oder A,B), Niveaufächer (Teilmenge von Mathematik, Deutsch, Französisch, Englisch in der
| Reihenfolge der VSA-Formulare) und Stufen (I,II,III oder I,II). Bestehende Einschulungen: A,B,C ohne Niveaus (U9).
| Stufen je Zuteilungsentscheid als verschlüsselte Liste in placement_decisions.levels (wie die Abteilung, B6), daher
| ohne CHECK; Prüfung im Code gegen das Modell der Einschulung.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->string('divisions', 5)->default('A,B,C');
            $t->string('level_subjects', 40)->default('');
            $t->string('levels', 8)->default('I,II,III');
        }, [
            'divisions' => ['transition_rounds_divisions_check', '"divisions" in (\'A,B,C\', \'A,B\')'],
            'level_subjects' => ['transition_rounds_level_subjects_check', '"level_subjects" in (\'\', \'mathematics\', \'german\', \'french\', \'english\', \'mathematics,german\', \'mathematics,french\', \'mathematics,english\', \'german,french\', \'german,english\', \'french,english\', \'mathematics,german,french\', \'mathematics,german,english\', \'mathematics,french,english\', \'german,french,english\', \'mathematics,german,french,english\')'],
            'levels' => ['transition_rounds_levels_check', '"levels" in (\'I,II,III\', \'I,II\')'],
        ]);
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->text('levels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('levels');
        });
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(['divisions', 'level_subjects', 'levels']);
        });
    }
};
