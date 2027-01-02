<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Angaben zum Betriebsvertrag (#1061, AD122, Auflagen 2660–2665): je Schule höchstens ein Datensatz, Inhalt verschlüsselt (Firma,
| Beauftragte, Fristen, Beträge). Unterzeichnende und Kontakte je Aufgabe als eigene Zeilen, damit sie in der Auskunft stehen
| und nach dem Vertragsende gelöscht werden; Name und Telefon verschlüsselt. Additiv.
|
| down() bricht ab, sobald Angaben erfasst sind.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operating_contracts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('providers', 10)->default('school');
            $t->text('details')->nullable();
            $t->date('ends_on')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique('organization_id', 'operating_contracts_organization_unique');
        });
        StrictSchema::harden('operating_contracts', [
            'operating_contracts_providers_check' => '"providers" in (\'school\', \'company\')',
        ]);

        Schema::create('operating_contract_people', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('task', 20);
            $t->text('name');
            $t->text('phone')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'task'], 'operating_contract_people_task_unique');
        });
        StrictSchema::harden('operating_contract_people', [
            'operating_contract_people_task_check' => '"task" in (\'president\', \'office_head\', \'office_deputy\', \'company\', \'company_deputy\')',
        ]);
    }

    public function down(): void
    {
        foreach (['operating_contract_people', 'operating_contracts'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Es sind Angaben zum Betriebsvertrag erfasst. Rückgängig machen würde sie löschen – abgebrochen.');
            }
        }
        Schema::dropIfExists('operating_contract_people');
        Schema::dropIfExists('operating_contracts');
    }
};
