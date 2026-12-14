<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Terminbestätigung mit ICS (#292, Paket L6, Auflagen 1130, 1131): Stand je Zugang, wann die Bestätigung ausgelöst wurde
| (appointment_mail_at) und für welchen Termin (appointment_mail_for), damit «Bestätigung an alle» nur noch neue oder
| geänderte Termine sendet und die KLP den Stand sieht. Keine Adresse, kein Inhalt der Mail. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('appointment_mail_at')->nullable();
            $t->timestamp('appointment_mail_for')->nullable();
            // HMAC über Zeit und Ort des bestätigten Termins (erkennt auch einen geänderten Ort), ohne Klartext
            $t->string('appointment_mail_key', 64)->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('parent_accesses', function (Blueprint $t): void {
            // nur Stand der Bestätigung (keine Inhalte): Rückbau ohne Abbruch
            $t->dropColumn(['appointment_mail_at', 'appointment_mail_for', 'appointment_mail_key']);
        });
    }
};
