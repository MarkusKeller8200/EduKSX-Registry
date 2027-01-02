<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Freigaben zu den Listen der Primarschulgemeinde im Rollenmodell (#1031, Core E133): Funktion, von der sie ausgeht, dazu eigene Grundzuweisung und Zusatzrolle. */
return new class extends Migration
{
    private const COLUMNS = ['main_assignment_id', 'base_assignment_id', 'assignment_id'];

    public function up(): void
    {
        StrictSchema::addColumns('delivery_review_grants', function (Blueprint $t): void {
            foreach (self::COLUMNS as $column) {
                $t->uuid($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (DB::table('delivery_review_grants')->whereNotNull('assignment_id')->exists()) {
            throw new RuntimeException('Es gibt Freigaben mit einer Zusatzrolle. Diese zuerst beenden und löschen.');
        }
        Schema::table('delivery_review_grants', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
    }
};
