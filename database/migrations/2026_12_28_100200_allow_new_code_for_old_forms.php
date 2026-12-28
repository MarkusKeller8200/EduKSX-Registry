<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Neu gedruckte Formulare (#556, Auflage 2159): Ein Stand darf zwei Codes haben, einen alten mit Vermerk «AHV-Nummer möglich» und einen
| neuen ohne. Darum zählt der Vermerk in der Eindeutigkeit mit. Keine Daten geändert; ein früherer Stand der Anwendung arbeitet weiter.
|
| down() bricht ab, sobald ein Stand zwei Codes hat.
*/
return new class extends Migration
{
    private const STATE = ['organization_id', 'transition_student_id', 'document', 'state_hash'];

    public function up(): void
    {
        Schema::table('document_codes', function (Blueprint $t): void {
            $t->unique([...self::STATE, 'may_show_social_security_number'], 'document_codes_print_unique');
            $t->dropUnique('document_codes_state_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('document_codes')->select(self::STATE)->groupBy(self::STATE)->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Einzelne Formulare haben zwei gültige Dokumentcodes. Rückgängig machen würde gedruckte Blätter ungültig machen – abgebrochen.');
        }
        Schema::table('document_codes', function (Blueprint $t): void {
            $t->unique(self::STATE, 'document_codes_state_unique');
            $t->dropUnique('document_codes_print_unique');
        });
    }
};
