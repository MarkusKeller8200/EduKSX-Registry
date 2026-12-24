<?php

use App\Support\SchoolYear;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Ende des Zugangs zum Übertritt (#510, KONZEPT-IDENT UT8, Auflage 1506):
| - transition_rounds.access_ends_on: Beginn des Sek-Schuljahres, festgehalten beim Eröffnen. Ein später geänderter Stichtag des Schuljahres
|   kann den Zugang nur verkürzen. Leer bei «Vorbereitet».
| Bestehende offene und abgeschlossene Einschulungen erhalten den heute eingestellten Stichtag. Additiv: Früherer Code kennt die Spalte nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->date('access_ends_on')->nullable();
        });
        $rounds = DB::table('transition_rounds')->where('status', '<>', 'draft')->get(['id', 'school_year_start']);
        if ($rounds->isEmpty()) {
            return;
        }
        ['month' => $month, 'day' => $day] = SchoolYear::cutoff();
        foreach ($rounds as $round) {
            DB::table('transition_rounds')->where('id', $round->id)
                ->update(['access_ends_on' => sprintf('%04d-%02d-%02d', $round->school_year_start, $month, $day)]);
        }
    }

    public function down(): void
    {
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('access_ends_on'));
    }
};
