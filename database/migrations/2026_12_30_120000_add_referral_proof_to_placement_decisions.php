<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Nachweis der Aktenüberweisung an die Schulpflege (#829, U155), nur bei Stufe 3: wer sie veranlasst hat (feste Auswahl, kein Name) und
| wann sie in der Registry erfasst wurde. Additiv und nullable: Überweisungen von früher bleiben ohne diese Angaben gültig. Dass es
| ohne Datum der Überweisung keine der beiden gibt, prüft BoardDecisionService.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->string('referral_responsible', 20)->nullable();
            $t->timestamp('referral_recorded_at')->nullable();
        }, [
            'referral_responsible' => ['placement_decisions_referral_responsible_check', '"referral_responsible" is null or ("stage" = 3 and "referral_responsible" in (\'primary_head\', \'on_behalf\'))'],
            'referral_recorded_at' => ['placement_decisions_referral_recorded_check', '"referral_recorded_at" is null or "stage" = 3'],
        ]);
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn(['referral_responsible', 'referral_recorded_at']);
        });
    }
};
