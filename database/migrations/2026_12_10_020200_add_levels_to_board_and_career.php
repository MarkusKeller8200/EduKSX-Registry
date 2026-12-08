<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Mandanten T2 Teil 2 (KONZEPT-MANDANTEN § 5, #124): Anforderungsstufen je Niveaufach beim Rekurs und in der
| Schullaufbahn. Der Entscheid der Schulpflege nutzt die bestehende Spalte placement_decisions.levels der Zeile mit
| stage = 3. Beide neuen Spalten sind verschlüsselte Listen wie appeal_division bzw. career_events.division (B6), daher
| ohne CHECK; Prüfung im Code gegen das Sek-Modell der Einschulung (App\Transition\SchoolModel).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->text('appeal_levels')->nullable();
        });
        StrictSchema::addColumns('career_events', function (Blueprint $t): void {
            $t->text('levels')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('career_events', function (Blueprint $t): void {
            $t->dropColumn('levels');
        });
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('appeal_levels');
        });
    }
};
