<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Zusatzrolle «Auskunft» (#23, Entscheid U60, Datenschutz-Auflage 949): eigene Rolle `subject_access` mit dem Recht
| subject_access.export, nicht Teil von admin. Ein Konto hat genau eine Hauptrolle (users.role); die Auskunft wird je
| Person zusätzlich zugewiesen (Befehl registry:auskunft-rolle mit Auftragsreferenz) und gilt nur zusammen mit einer
| Rolle der Verwaltung Sek. Nur der Zeitpunkt der Zuweisung, keine Referenz (die steht im Sicherheitsprotokoll). Keine
| automatische Zuweisung an bestehende Konten. Wird bei jedem Wechsel der Hauptrolle geleert (User::booted).
*/
return new class extends Migration
{
    public function up(): void
    {
        // additiv über StrictSchema (SQLite STRICT); keine CHECK-Regel nötig
        StrictSchema::addColumns('users', function (Blueprint $table): void {
            $table->timestamp('subject_access_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('subject_access_at');
        });
    }
};
