<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Anschrift der Primarschulgemeinde für Briefe und Funktionsadressen der Schulleitungen für die Kopie (#581, AD45).
| Nur Funktionsangaben, keine Personennamen (Auflage 1590). Additiv und nullable; Adressen der Schulleitungen als
| kommagetrennte Liste in Kleinbuchstaben ohne Leerzeichen (die Anwendung prüft jede Adresse).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->string('postal_name', 120)->nullable();
            $t->string('postal_street', 100)->nullable();
            $t->string('postal_locality', 100)->nullable();
            $t->string('school_head_emails', 1000)->nullable();
        }, [
            'postal_name' => ['sending_municipalities_postal_name_check', '"postal_name" is null or length("postal_name") between 1 and 120'],
            'postal_street' => ['sending_municipalities_postal_street_check', '"postal_street" is null or length("postal_street") between 1 and 100'],
            'postal_locality' => ['sending_municipalities_postal_locality_check', '"postal_locality" is null or length("postal_locality") between 1 and 100'],
            'school_head_emails' => ['sending_municipalities_school_head_emails_check', '"school_head_emails" is null or (length("school_head_emails") <= 1000 and "school_head_emails" = lower("school_head_emails") and "school_head_emails" like \'%@%\' and "school_head_emails" not like \'% %\')'],
        ]);
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn(['postal_name', 'postal_street', 'postal_locality', 'school_head_emails']);
        });
    }
};
