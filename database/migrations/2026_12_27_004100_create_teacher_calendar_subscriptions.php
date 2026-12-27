<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kalenderabo der Klassenlehrpersonen (#677): höchstens eine persönliche Adresse je Zugang zu einer Klasse, nur als Prüfwert.
| Gebunden an den Zugang (access_links): gelöscht beim Beenden, beim Widerruf und mit dem Zugangslink.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_calendar_subscriptions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('access_link_id');
            $t->string('token_hash', 64);
            $t->timestamps();
            $t->unique(['organization_id', 'access_link_id'], 'teacher_calendar_subscriptions_link_unique');
            $t->unique('token_hash', 'teacher_calendar_subscriptions_token_unique');
            $t->foreign(['organization_id', 'access_link_id'], 'teacher_calendar_subscriptions_link_fk')
                ->references(['organization_id', 'id'])->on('access_links')->cascadeOnDelete();
        });
        StrictSchema::harden('teacher_calendar_subscriptions', []);
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_calendar_subscriptions');
    }
};
