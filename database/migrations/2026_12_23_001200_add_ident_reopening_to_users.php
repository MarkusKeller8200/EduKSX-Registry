<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Öffnen von Hand nach abgelaufener Frist (#481, Auflage 1472, EduKSX-Architektur #397 und #399, GR11):
| - users.ident_reopened_count: Öffnungen von Hand in Folge, seit der Bestandsabgleich das Konto geöffnet hat;
|   leer = seither angenommen angemeldet oder nie so geöffnet;
| - users.ident_last_reopening: Das eine Öffnen trotz 12 Monaten ohne Anmeldung ist gebraucht.
| Additiv: Ein früherer Code kennt die Spalten nicht und lässt sie stehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->unsignedSmallInteger('ident_reopened_count')->nullable();
            $t->boolean('ident_last_reopening')->default(false);
        });
        DB::table('users')->whereNotNull('ident_login_due_on')->orWhere('lock_reason', 'not_returned')->update(['ident_reopened_count' => 0]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['ident_reopened_count', 'ident_last_reopening']));
    }
};
