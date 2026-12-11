<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Meldungen der Eltern (#225, Paket E2, Abschlussprüfung DB2): höchstens eine offene Meldung
|
| - je Person (Zugang), Ziel und Feld für Kind und eigene Angaben (target student, guardian): eine neue Meldung ersetzt
|   die offene; ein Doppelklick ergibt keine zweite Zeile;
| - je Kind und Feld für die zweite erziehungsberechtigte Person (target second_guardian): melden beide Personen
|   gleichzeitig, gilt die erste.
|
| Teilweise Indizes (where status = 'open'): gleiche Schreibweise in SQLite und PostgreSQL (wie role_requests_pending_unique).
| Die Verletzung fängt ParentReports ausserhalb der Transaktion ab (kein 500). parent_access_id null (Zugang gelöscht)
| zählt nicht als gleich.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('create unique index "parent_report_items_open_unique" on "parent_report_items" ("organization_id", "parent_access_id", "target", "field") where "status" = \'open\' and "target" <> \'second_guardian\'');
        DB::statement('create unique index "parent_report_items_open_second_unique" on "parent_report_items" ("organization_id", "transition_student_id", "field") where "status" = \'open\' and "target" = \'second_guardian\'');
    }

    public function down(): void
    {
        if (! Schema::hasTable('parent_report_items')) {
            return;
        }
        DB::statement('drop index if exists "parent_report_items_open_second_unique"');
        DB::statement('drop index if exists "parent_report_items_open_unique"');
    }
};
