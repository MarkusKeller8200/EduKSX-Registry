<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Direkt angelegte Konten mit Startpasswort (#593, KONZEPT-ADMIN AD47):
| - users.email_unconfirmed_since: seit wann die Bestätigung der E-Mail-Adresse aussteht. Gesetzt = Konto nicht aktiv. Leer nach der
|   Bestätigung und bei allen Konten, die über eine Einladung entstehen (deren Link belegt die Adresse).
| Additiv; vor einem Rückbau auf eine frühere Version solche Konten sperren: Der frühere Code prüft die Spalte nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('email_unconfirmed_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('email_unconfirmed_since'));
    }
};
