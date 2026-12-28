<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Festgehaltene Statistik (#616, Auflage 2163): wie die laufende Statistik das Total einer Abteilung bzw. Stufe zuletzt zeigte. Zeigte
| die festgehaltene eine dort verborgene Zahl, ergäben beide zusammen kleine Zahlen. null: unbekannt (früher festgehalten).
|
| Additiv, keine Daten geändert.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_statistics', function (Blueprint $t): void {
            $t->string('published_as', 10)->nullable();
        }, [
            'published_as' => ['transition_statistics_published_check', '"published_as" is null or "published_as" in (\'shown\', \'small\', \'secondary\')'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_statistics', fn (Blueprint $t) => $t->dropColumn('published_as'));
    }
};
