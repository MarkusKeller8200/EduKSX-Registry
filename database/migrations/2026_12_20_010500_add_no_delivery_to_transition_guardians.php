<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Vermerk «keine Zustellung» je erziehungsberechtigte Person (#327, U70, Auflagen 1235, 1236): Diese Person erhält keine
| Mitteilungen der Registry (Deepsign, Elternzugang, Zuteilungsentscheid). Bewusst ohne Grund (Auflage 1235: ein Grund
| wie Sorgerecht oder Kontaktverbot kann besonders schützenswert sein und ist für die Funktion nicht nötig). Wer und
| wann steht in der Historie (Klasse S, ohne Wert) und im Sicherheitsprotokoll. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->timestamp('no_delivery_at')->nullable();
        }, []);
    }

    public function down(): void
    {
        // gesetzte Vermerke nicht still löschen: sonst erhielten gesperrte Personen wieder Mails (Review)
        if (Schema::hasColumn('transition_guardians', 'no_delivery_at') && DB::table('transition_guardians')->whereNotNull('no_delivery_at')->exists()) {
            throw new RuntimeException('Es bestehen Vermerke «keine Zustellung». Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('transition_guardians', function (Blueprint $t): void {
            $t->dropColumn('no_delivery_at');
        });
    }
};
