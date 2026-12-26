<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Direkt angelegte Konten mit Startpasswort (#593, KONZEPT-ADMIN AD47):
| - users.email_unconfirmed_since: seit wann die Bestätigung der E-Mail-Adresse aussteht. Gesetzt = Konto nicht aktiv. Leer nach der
|   Bestätigung und bei allen Konten, die über eine Einladung entstehen (deren Link belegt die Adresse).
| - users.confirmed_email: nach einer Adressänderung die letzte bestätigte Adresse, nur bis zur Bestätigung der neuen. Mitteilungen gehen
|   so lange dorthin statt an eine Adresse, die niemand bestätigt hat.
| - users.email_changed_at: letzte Änderung der Adresse eines benutzten Kontos. Danach setzt die Administration den zweiten Faktor eine
|   Zeitlang nicht zurück (sonst könnte eine Person allein ein Konto übernehmen).
| Additiv; vor einem Rückbau auf eine frühere Version solche Konten sperren: Der frühere Code prüft die Spalte nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('email_unconfirmed_since')->nullable();
            $t->string('confirmed_email', 254)->nullable();
            $t->timestamp('email_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['email_unconfirmed_since', 'confirmed_email', 'email_changed_at']));
    }
};
