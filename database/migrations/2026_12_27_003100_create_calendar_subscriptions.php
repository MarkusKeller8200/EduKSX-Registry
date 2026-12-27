<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kalenderabo des Terminplans (#667): höchstens eine persönliche Adresse je Konto der Verwaltung Sek, nur als Prüfwert.
| Gelöscht beim Beenden und mit dem Konto.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_subscriptions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('user_id');
            $t->string('token_hash', 64);
            // letzter Tag, an dem die Person mit Leserecht angemeldet war
            $t->date('last_seen_on');
            $t->timestamps();
            $t->unique(['organization_id', 'user_id'], 'calendar_subscriptions_user_unique');
            $t->unique('token_hash', 'calendar_subscriptions_token_unique');
            $t->foreign(['organization_id', 'user_id'], 'calendar_subscriptions_user_fk')
                ->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
        });
        StrictSchema::harden('calendar_subscriptions', []);
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_subscriptions');
    }
};
