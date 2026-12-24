<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Versand der Meldung zum Übertritt an EduKSX-Ident (#510 Paket 4, KONZEPT-IDENT UT3, UT8): erfolglose Versuche seit der letzten
| Bestätigung, frühester nächster Versuch und Ursache aus fester Liste (IdentTransitionClient), nie der Text der Antwort.
| Additiv: Früherer Code kennt die Spalten nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_scopes', function (Blueprint $t): void {
            $t->integer('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable();
            $t->string('last_error', 20)->nullable();
        }, [
            'attempts' => ['transition_scopes_attempts_check', '"attempts" >= 0'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_scopes', fn (Blueprint $t) => $t->dropColumn(['attempts', 'next_attempt_at', 'last_error']));
    }
};
