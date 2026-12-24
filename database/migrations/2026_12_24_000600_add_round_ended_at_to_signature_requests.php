<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Digitale Unterschrift endet mit dem Übertritt (#513, Auflage 1519):
| - signature_requests.round_ended_at: Zeitpunkt, zu dem der Auftrag mit dem Ende des Übertritts zurückgezogen wurde (nicht von Hand). Nur
|   solche Aufträge werden wieder aufgenommen, wenn das Dokument beim Dienst schon fertig unterschrieben ist.
| Früher nach zehn Versuchen aufgegebene Aufträge, deren Dokument noch beim Dienst liegt, nimmt der Abgleich wieder auf (Auflage 1528).
| Additiv: Ein früherer Code kennt die Spalte nicht und lässt sie stehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('signature_requests', function (Blueprint $t): void {
            $t->timestamp('round_ended_at')->nullable();
        });
        DB::table('signature_requests')->whereNull('next_poll_at')->whereNull('remote_deleted_at')->whereNotNull('provider_document_id')
            ->whereNotIn('status', ['prepared', 'sending', 'sent', 'partially_signed'])->update(['next_poll_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('signature_requests', fn (Blueprint $t) => $t->dropColumn('round_ended_at'));
    }
};
