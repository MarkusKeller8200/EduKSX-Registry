<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Mail-Signatur der Schulverwaltung Primar je Gemeinde (#315, Entscheid Markus 14.12.2026): Mails zu einer Schulgemeinde
| (an Klassenlehrpersonen und Eltern) tragen diese Signatur, leer = Signatur der Schulverwaltung Sek. Nur Funktionsangaben
| (Stelle, Adresse, Telefon, Funktionsadresse), gepflegt von der Schulverwaltung Primar. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->text('mail_signature')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('mail_signature');
        });
    }
};
