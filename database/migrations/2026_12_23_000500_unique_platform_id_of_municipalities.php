<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Plattform-ID einer Gemeinde je Schule höchstens einmal (#433, Auflage 1404): Mit Rollen aus EduKSX-Ident bestimmt sie, für
| welche Gemeinde eine Funktion gilt. Gemeinden ohne Plattform-ID bleiben beliebig viele. Bestehen Doppel, bricht die
| Migration ab, ohne etwas zu ändern; welche der Angaben stimmt, weiss nur die Schule.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('sending_municipalities')->whereNotNull('platform_id')->groupBy('organization_id', 'platform_id')->havingRaw('count(*) > 1')->select('platform_id')->exists()) {
            throw new RuntimeException('Mehrere Gemeinden tragen dieselbe Plattform-ID. Bitte zuerst unter «Schulen erfassen» berichtigen, dann die Migration wiederholen.');
        }
        Schema::table('sending_municipalities', fn (Blueprint $t) => $t->unique(['organization_id', 'platform_id'], 'sending_municipalities_platform_unique'));
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', fn (Blueprint $t) => $t->dropUnique('sending_municipalities_platform_unique'));
    }
};
