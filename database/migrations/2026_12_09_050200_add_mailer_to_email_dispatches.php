<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versandweg im Versandprotokoll (#107): Name des Mailers, über den die Mail ging – `smtp`, `log` usw. aus MAIL_* oder
 * `eduksx-<id>` für eine Verbindung des E-Mail-Versands (eduksx/core). Kein Host, keine Adresse, keine Zugangsdaten;
 * die Systemseite zeigt bei Verbindungen deren Bezeichnung. Leer bei älteren Einträgen und vor dem Versand.
 */
return new class extends Migration
{
    public function up(): void
    {
        // STRICT-Tabelle unter SQLite: Spalten über StrictSchema ergänzen (additiv)
        StrictSchema::addColumns('email_dispatches', function (Blueprint $t): void {
            $t->string('mailer', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('email_dispatches', function (Blueprint $t) {
            $t->dropColumn('mailer');
        });
    }
};
