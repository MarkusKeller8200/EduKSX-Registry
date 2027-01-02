<?php

use EduKSX\Core\Database\StrictSchema;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zugang ohne Konto aus eduksx/core (#440): Link, Codes, Fehlversuche, Sperre und Sitzung führt EduKSX\Core\Access\GuestAccess.
|
| - guest_access_id: Zugang im Core, bewusst ohne Fremdschlüssel (der Core löscht seine Hüllen selbst).
| - code_expires_at: bis wann der Code vom Brief gilt (höchstens 90 Tage, E44), für die Anzeige «Brief fehlt».
| - Harter Schnitt: Bisherige Links, Briefcodes und Einmalcodes gelten nicht mehr, sie lassen sich nicht umrechnen. Die Verwaltung sendet
|   die Links der Klassenlehrpersonen neu, diese drucken Briefe und senden Links an die Eltern neu.
| - Bei den Eltern bleiben Widerruf, Sperre, «kein Elternzugang» und die Art der Anmeldung stehen: Sie sind Entscheide von Personen.
| - Die alten Spalten (code_hash, otp_*) und one_time_codes bleiben leer, bis sie mit der nächsten Version wegfallen.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['access_links', 'parent_accesses'] as $table) {
            StrictSchema::addColumns($table, function (Blueprint $t): void {
                $t->uuid('guest_access_id')->nullable();
            });
        }
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('code_expires_at')->nullable();
        });

        $now = now();
        // das Kalenderabo endet mit dem Link (Auflage 1812); am Modell vorbei, darum hier
        $open = DB::table('access_links')->whereNull('revoked_at');
        DB::table('teacher_calendar_subscriptions')->whereIn('access_link_id', (clone $open)->select('id'))->delete();
        $links = $open->update(['revoked_at' => $now, 'updated_at' => $now]);
        DB::table('one_time_codes')->delete();
        $parents = DB::table('parent_accesses')->where(fn ($q) => $q->whereNotNull('link_token_hash')->orWhereNotNull('code_hash'))->update([
            'link_token_hash' => null, 'link_expires_at' => null,
            'code_hash' => null, 'code_issued_at' => null, 'code_issued_by_office_at' => null,
            'otp_hash' => null, 'otp_challenge_hash' => null, 'otp_expires_at' => null, 'otp_attempts' => 0,
            'session_version' => DB::raw('session_version + 1'), 'updated_at' => $now,
        ]);
        if ($links + $parents > 0 && SecurityLog::installed()) {
            SecurityLog::record('access.links_replaced', null, ['teacher_links' => $links, 'parent_accesses' => $parents]);
        }
    }

    public function down(): void
    {
        if (DB::table('access_links')->whereNotNull('guest_access_id')->exists() || DB::table('parent_accesses')->whereNotNull('guest_access_id')->exists()) {
            throw new RuntimeException('Es bestehen Zugänge in eduksx/core. Rückgängig machen würde sie entwerten – abgebrochen.');
        }
        Schema::table('access_links', fn (Blueprint $t) => $t->dropColumn('guest_access_id'));
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn(['guest_access_id', 'code_expires_at']));
    }
};
