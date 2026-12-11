<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Elternzugang (#224, Abschlussprüfung DB3): UNIQUE (organization_id, transition_student_id, id) auf parent_accesses als
| Ziel für zusammengesetzte Fremdschlüssel (Kind und Zugang passen zusammen).
|
| Die Fremdschlüssel selbst folgen nicht: In SQLite verlangt ein neuer Fremdschlüssel auf einer bestehenden Tabelle
| (parent_preliminary_responses, parent_report_items) einen Neubau der Tabelle. Stattdessen setzen
| ParentPreinformation::save und ParentReports::create Kind und Einschulung immer aus dem Zugang selbst; ein Zugang
| eines anderen Kindes kann so nicht eingetragen werden (Kommentar in den Migrationen 030300 und 030500).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent_accesses', function (Blueprint $t): void {
            $t->unique(['organization_id', 'transition_student_id', 'id'], 'parent_accesses_student_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('parent_accesses', function (Blueprint $t): void {
            $t->dropUnique('parent_accesses_student_id_unique');
        });
    }
};
