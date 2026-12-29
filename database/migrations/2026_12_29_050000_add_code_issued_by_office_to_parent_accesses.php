<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Brief mit Code durch die Verwaltung (#916): parent_accesses.code_issued_by_office_at nennt, wann die Verwaltung den geltenden
| Code gedruckt hat. So gibt die Klassenlehrperson keinen früheren, ungültigen Brief ab. Leer, sobald sie selbst einen neuen druckt.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('code_issued_by_office_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn('code_issued_by_office_at'));
    }
};
