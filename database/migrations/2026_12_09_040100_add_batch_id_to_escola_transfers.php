<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sammellauf je Einschulung (#116, Plan P4, Auflagen 271–273): Kennung des Laufs je Eintrag im Protokoll
| escola_transfers, damit sich alle Versuche eines Laufs finden lassen. Ohne Personenbezug (UUID), leer bei der
| Übertragung über die Seite eines Kindes. Index je Organisation und Lauf. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('escola_transfers', function (Blueprint $t): void {
            $t->uuid('batch_id')->nullable();
            $t->index(['organization_id', 'batch_id'], 'escola_transfers_batch_index');
        });
    }

    public function down(): void
    {
        Schema::table('escola_transfers', function (Blueprint $t): void {
            $t->dropIndex('escola_transfers_batch_index');
        });
        Schema::table('escola_transfers', fn (Blueprint $t) => $t->dropColumn('batch_id'));
    }
};
