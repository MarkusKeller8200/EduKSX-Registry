<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lieferung abschliessen, Zähler und Abgleich (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 6):
| - municipality_deliveries.completed_at/completed_by_id: Primar-Verwaltung schliesst die Lieferung ab, sobald kein
|   eintretendes Kind BISTA-Lücken hat (Entscheide 1 und 2). Ein neuer Import setzt den Abschluss zurück (Entscheid 3).
|   Person als einfacher Verweis mit SET NULL wie delivered_by_id; abgeschlossen nur, was geliefert ist.
| - import_runs.bista_incomplete_count, unassigned_count: Zähler je übernommener Liste (nur Zahlen)
| - import_rows.matches: Ergebnis des Abgleichs je Zeile für Schulhaus, Klasse und KLP – nur Art (bestehend, neu,
|   ähnlich, mehrdeutig, keine) und IDs, nie Namen oder Werte (Zwischenstand, mit der Zeile gelöscht, Auflage 22)
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('municipality_deliveries', function (Blueprint $t): void {
            $t->timestamp('completed_at')->nullable();
            $t->uuid('completed_by_id')->nullable();
            $t->index('completed_by_id', 'municipality_deliveries_completed_by_index');
        }, [
            'completed_at' => ['municipality_deliveries_completed_check', '"completed_at" is null or "delivered_at" is not null'],
            'completed_by_id' => ['municipality_deliveries_completed_by_check', '"completed_by_id" is null or "completed_at" is not null'],
        ], [
            'completed_by_id' => ['users', 'set null'],
        ]);

        StrictSchema::addColumns('import_runs', function (Blueprint $t): void {
            $t->integer('bista_incomplete_count')->default(0);
            $t->integer('unassigned_count')->default(0);
        }, [
            'bista_incomplete_count' => ['import_runs_bista_incomplete_check', '"bista_incomplete_count" >= 0'],
            'unassigned_count' => ['import_runs_unassigned_check', '"unassigned_count" >= 0'],
        ]);

        StrictSchema::addColumns('import_rows', function (Blueprint $t): void {
            $t->text('matches')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_rows', function (Blueprint $t): void {
            $t->dropColumn('matches');
        });
        Schema::table('import_runs', function (Blueprint $t): void {
            $t->dropColumn(['bista_incomplete_count', 'unassigned_count']);
        });
        Schema::table('municipality_deliveries', function (Blueprint $t): void {
            $t->dropIndex('municipality_deliveries_completed_by_index');
        });
        // einzeln und in dieser Reihenfolge: der CHECK von completed_by_id nennt completed_at
        Schema::table('municipality_deliveries', fn (Blueprint $t) => $t->dropColumn('completed_by_id'));
        Schema::table('municipality_deliveries', fn (Blueprint $t) => $t->dropColumn('completed_at'));
    }
};
