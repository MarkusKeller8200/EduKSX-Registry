<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Zeitpunkt, an dem Registry die Vereinbarung zuletzt an die Primarschulgemeinde gesendet hat (#585, AD46). Additiv und
| nullable; ohne Personenbezug.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->timestamp('agreement_sent_at')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('agreement_sent_at');
        });
    }
};
