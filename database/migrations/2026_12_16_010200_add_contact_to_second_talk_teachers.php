<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Telefon und Erreichbarkeit der Lehrpersonen für Zweitgespräche (#222, Kontrollpunkt 1.4, Auflagen 704–707): optional,
| dienstlich. phone verschlüsselt (Länge prüft die App, höchstens 40 Zeichen); availability Freitext höchstens 200
| Zeichen (z. B. «Mo und Do ab 15 Uhr»), Hinweis in der Oberfläche: keine Gründe für Abwesenheiten, keine privaten
| Angaben (Auflage 705). Additiv; down() bricht ab, sobald Angaben bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('second_talk_teachers', function (Blueprint $t): void {
            // verschlüsselt
            $t->text('phone')->nullable();
            $t->string('availability', 200)->nullable();
        }, ['availability' => ['second_talk_teachers_availability_check', '"availability" is null or length("availability") between 1 and 200']]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('second_talk_teachers', 'phone')
            && DB::table('second_talk_teachers')->where(function (Builder $q): void {
                $q->whereNotNull('phone')->orWhereNotNull('availability');
            })->exists()) {
            throw new RuntimeException('Es bestehen Telefonnummern oder Angaben zur Erreichbarkeit. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('second_talk_teachers', function (Blueprint $t): void {
            $t->dropColumn(['phone', 'availability']);
        });
    }
};
