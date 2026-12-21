<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einmalcode je Anmeldung im Elternzugang (#322, EduKSX-Architektur RO21 b, Core-Rollenkonzept E103): der Papiercode aus
| dem Brief genügt nicht mehr allein. Gespeichert werden nur HMAC des Einmalcodes, SHA-256 der Bestätigung (Klartext
| nur in der Serversitzung), Ablauf und Versuche; keine Adresse, kein Code. Additiv und nullable.
|
| Laufende Sitzungen enden mit der Migration (session_version + 1, Auflage 3 des privacy-reviewer, E103 d): Wer sich
| bisher nur mit Link und Papiercode angemeldet hat, meldet sich neu mit Einmalcode an. Bewusst ohne Eintrag je Zugang in
| der Historie (data_changes): eine einmalige technische Umstellung aller Zugänge, festgehalten in dieser Migration und
| im CHANGELOG; `session_version` ist ein interner Zähler ohne Aussage über Personen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->string('otp_hash', 64)->nullable();
            $t->string('otp_challenge_hash', 64)->nullable();
            $t->timestamp('otp_expires_at')->nullable();
            $t->unsignedSmallInteger('otp_attempts')->default(0);
        }, [
            'otp_hash' => ['parent_accesses_otp_hash_check', 'otp_hash IS NULL OR length(otp_hash) = 64'],
            'otp_challenge_hash' => ['parent_accesses_otp_challenge_hash_check', 'otp_challenge_hash IS NULL OR length(otp_challenge_hash) = 64'],
        ]);
        DB::table('parent_accesses')->update(['session_version' => DB::raw('session_version + 1')]);
    }

    public function down(): void
    {
        // nur kurzlebige Anmeldedaten (höchstens 10 Minuten gültig): Rückbau ohne Abbruch
        Schema::table('parent_accesses', function (Blueprint $t): void {
            $t->dropColumn(['otp_hash', 'otp_challenge_hash', 'otp_expires_at', 'otp_attempts']);
        });
    }
};
