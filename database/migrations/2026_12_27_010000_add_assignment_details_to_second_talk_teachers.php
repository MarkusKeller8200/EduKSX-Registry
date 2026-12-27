<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Angaben für die Zuteilung der Lehrpersonen für Zweitgespräche (#702, Auflage 1912), alle freiwillig und dienstlich:
| Sek-Schulhaus, unterrichtete Abteilungen («A,B») und «übernimmt nach den Sommerferien eine 1. Klasse». Additiv; down()
| bricht ab, sobald Angaben bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('second_talk_teachers', function (Blueprint $t): void {
            $t->uuid('secondary_school_house_id')->nullable();
            $t->string('divisions', 10)->nullable();
            $t->boolean('takes_first_class')->default(false);
            $t->index('secondary_school_house_id', 'second_talk_teachers_house_index');
        }, [
            'divisions' => ['second_talk_teachers_divisions_check', '"divisions" is null or "divisions" in (\'A\', \'B\', \'C\', \'A,B\', \'A,C\', \'B,C\', \'A,B,C\')'],
        ], [
            'secondary_school_house_id' => ['secondary_school_houses', 'set null'],
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('second_talk_teachers', 'divisions')
            && DB::table('second_talk_teachers')->where(function (Builder $q): void {
                $q->whereNotNull('secondary_school_house_id')->orWhereNotNull('divisions')->orWhere('takes_first_class', true);
            })->exists()) {
            throw new RuntimeException('Es bestehen Angaben zu Schulhaus, Abteilungen oder 1. Klasse. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('second_talk_teachers', fn (Blueprint $t) => $t->dropIndex('second_talk_teachers_house_index'));
        Schema::table('second_talk_teachers', fn (Blueprint $t) => $t->dropColumn(['secondary_school_house_id', 'divisions', 'takes_first_class']));
    }
};
