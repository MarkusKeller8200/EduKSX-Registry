<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Farbe je Schulhaus der Sekundarschule (#709): Schlüssel aus einer festen Auswahl (SecondarySchoolHouse::COLORS), keine
| Personendaten. Bestehende Schulhäuser erhalten der Reihe nach je Organisation eine Farbe, damit benachbarte verschieden sind.
| Additiv und nullable: Ein früherer Stand der Anwendung legt Schulhäuser ohne Farbe an.
*/
return new class extends Migration
{
    private const COLORS = ['teal', 'violet', 'amber', 'blue', 'rose'];

    public function up(): void
    {
        StrictSchema::addColumns('secondary_school_houses', function (Blueprint $t): void {
            $t->string('color', 10)->nullable();
        }, [
            'color' => ['secondary_school_houses_color_check', "\"color\" is null or \"color\" in ('teal', 'violet', 'amber', 'blue', 'rose')"],
        ]);

        $next = [];
        foreach (DB::table('secondary_school_houses')->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'organization_id']) as $house) {
            $index = $next[$house->organization_id] ?? 0;
            DB::table('secondary_school_houses')->where('id', $house->id)->update(['color' => self::COLORS[$index % count(self::COLORS)]]);
            $next[$house->organization_id] = $index + 1;
        }
    }

    public function down(): void
    {
        Schema::table('secondary_school_houses', function (Blueprint $t): void {
            $t->dropColumn('color');
        });
    }
};
