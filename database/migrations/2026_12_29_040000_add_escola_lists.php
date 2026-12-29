<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Klassenlisten aus der Escola der Primarschule laden (#896): Kürzel der Escola je Schulgemeinde (die Adresse dazu steht
| nur in EduKSX-Connectors) und Herkunft des Importlaufs (Datei oder Escola). Additiv; leeres Kürzel = kein Laden aus Escola.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->string('escola_key', 40)->nullable();
        }, [
            'escola_key' => ['sending_municipalities_escola_key_check', '"escola_key" is null or (length("escola_key") between 2 and 40 and "escola_key" = lower("escola_key") and "escola_key" not like \'% %\' and "escola_key" not like \'%/%\' and "escola_key" not like \'%.%\')'],
        ]);
        StrictSchema::addColumns('import_runs', function (Blueprint $t): void {
            $t->string('source', 10)->default('file');
        }, [
            'source' => ['import_runs_source_check', '"source" in (\'file\', \'escola\')'],
        ]);
    }

    public function down(): void
    {
        Schema::table('import_runs', function (Blueprint $t): void {
            $t->dropColumn('source');
        });
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('escola_key');
        });
    }
};
