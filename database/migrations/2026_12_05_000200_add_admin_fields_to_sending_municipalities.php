<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Administration › Organisationen (#44, KONZEPT-ADMIN AD14, AD15, Auflage 97): Kreisgemeinden (Primarschulgemeinden)
| mit Funktionsadresse (keine Personennamen), Vereinbarung nur ja/nein, Datum und Ablageort (kein Upload),
| Archivierung und Reihenfolge. Additiv über StrictSchema::addColumns. CHECK: ohne Vereinbarung sind Datum und
| Ablageort leer; has_agreement nur 0/1 (SQLite; PostgreSQL boolean).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->string('contact_email', 254)->nullable();
            $t->string('contact_phone', 40)->nullable();
            $t->boolean('has_agreement')->default(false);
            $t->date('agreement_signed_on')->nullable();
            $t->string('agreement_location', 200)->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->integer('sort_order')->default(0);
        }, [
            'contact_email' => ['sending_municipalities_contact_email_check', '"contact_email" is null or length("contact_email") between 3 and 254'],
            'contact_phone' => ['sending_municipalities_contact_phone_check', '"contact_phone" is null or length("contact_phone") between 3 and 40'],
            'has_agreement' => ['sending_municipalities_has_agreement_check', '"has_agreement" in (false, true)'],
            // ohne Vereinbarung weder Datum noch Ablageort (gleiche Schreibweise in SQLite und PostgreSQL)
            'agreement_location' => ['sending_municipalities_agreement_location_check', '("agreement_location" is null or length("agreement_location") <= 200) and ("has_agreement" or ("agreement_signed_on" is null and "agreement_location" is null))'],
            'sort_order' => ['sending_municipalities_sort_order_check', '"sort_order" between 0 and 9999'],
        ]);
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn(['contact_email', 'contact_phone', 'has_agreement', 'agreement_signed_on', 'agreement_location', 'archived_at', 'sort_order']);
        });
    }
};
