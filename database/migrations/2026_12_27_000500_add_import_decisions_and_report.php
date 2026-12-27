<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Importassistent (#626, #627): Entscheid und korrigierte Felder je Zeile im Zwischenstand (höchstens 24 Stunden, Auflage
| 22) und das Importprotokoll am Lauf. Beides ohne Werte aus der Liste. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('import_rows', function (Blueprint $t): void {
            $t->string('resolution', 20)->nullable();
            $t->json('corrected_fields')->nullable();
        }, []);
        StrictSchema::addColumns('import_runs', function (Blueprint $t): void {
            $t->json('report')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('import_rows', function (Blueprint $t): void {
            $t->dropColumn(['resolution', 'corrected_fields']);
        });
        Schema::table('import_runs', function (Blueprint $t): void {
            $t->dropColumn('report');
        });
    }
};
