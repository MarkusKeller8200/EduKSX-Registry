<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Konten je Schule (KONZEPT-MANDANTEN M3, #123): Die E-Mail-Adresse ist je Organisation eindeutig, nicht mehr über
| alle Schulen. Wer an zwei Schulen arbeitet, hat zwei Konten. Adressen sind schon klein geschrieben (Anmeldung und
| Anlegen normalisieren), daher genügt ein Index über (organization_id, email). down() scheitert, sobald dieselbe
| Adresse in zwei Schulen ein Konto hat (dann zuerst eines davon entfernen).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t): void {
            $t->dropUnique('users_email_unique');
            $t->unique(['organization_id', 'email'], 'users_org_email_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t): void {
            $t->dropUnique('users_org_email_unique');
            $t->unique('email', 'users_email_unique');
        });
    }
};
