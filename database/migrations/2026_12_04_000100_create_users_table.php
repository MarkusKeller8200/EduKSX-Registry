<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lokale Konten der Verwaltung Sek (Entscheid U6, 2026-12-04): Notfall- und Verwaltungskonten mit TOTP-Pflicht, bis
| vor dem Echtbetrieb OIDC mit Entra ID folgt. Angelegt nur per Befehl registry:konto-anlegen, keine Registrierung.
| TOTP-Schlüssel und Wiederherstellungscodes verschlüsselt bzw. als Hash (Eloquent-Cast), daher ohne CHECK.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 120);
            $t->string('email', 254)->unique();
            $t->string('password', 255);
            $t->string('role', 20);
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->integer('two_factor_last_step')->nullable();
            $t->date('last_login_on')->nullable();
            $t->timestamp('disabled_at')->nullable();
            $t->timestamps();
            $t->index('organization_id');
        });
        StrictSchema::harden('users', [
            'users_role_check' => '"role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'special_needs\')',
            'users_name_check' => 'length("name") between 1 and 120',
            'users_email_check' => 'length("email") between 3 and 254',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
