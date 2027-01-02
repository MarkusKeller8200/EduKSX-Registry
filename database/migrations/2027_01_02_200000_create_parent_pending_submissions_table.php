<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Eltern ohne Brief mit voller Sicht (#1046, RO21 c): Was die Person ohne Brief sendet, gilt erst nach der Bestätigung durch die
| Schule und steht bis dahin nur hier, getrennt von den geltenden Angaben (nie in Listen, Export oder Übergabe).
|
| - payload: verschlüsselt (App-Schlüssel). Je Zugang, Art und Gegenstand höchstens eine Eingabe, eine neue ersetzt die bisherige.
| - parent_report_items.without_letter: Korrektur ohne Brief gesendet, sichtbar nur für das Sekretariat beim Prüfen.
| - Bisherige Anmeldungen ohne Brief galten für die enge Sicht und den alten Wortlaut: Sie gehen zurück auf Brief, laufende
|   Sitzungen, Link und Einmalcode enden. Die Klassenlehrperson richtet sie mit dem neuen Wortlaut neu ein.
|
| down() bricht ab, solange jemand ohne Brief angemeldet wird oder Eingaben offen sind: Die enge Sicht gälte sonst ohne neue Zustimmung.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_pending_submissions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->uuid('parent_access_id');
            $t->string('kind', 30);
            $t->string('subject', 40)->default('');
            $t->text('payload');
            $t->timestamp('received_at');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_pending_submissions_org_id_unique');
            $t->unique(['organization_id', 'parent_access_id', 'kind', 'subject'], 'parent_pending_submissions_subject_unique');
            $t->index(['organization_id', 'transition_student_id'], 'parent_pending_submissions_student_index');
            $t->index(['organization_id', 'transition_round_id'], 'parent_pending_submissions_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'parent_pending_submissions_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'parent_pending_submissions_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'parent_access_id'], 'parent_pending_submissions_access_fk')
                ->references(['organization_id', 'id'])->on('parent_accesses')->cascadeOnDelete();
        });
        StrictSchema::harden('parent_pending_submissions', [
            'parent_pending_submissions_kind_check' => "\"kind\" IN ('wish', 'wish_withdrawal', 'response', 'waiver', 'waiver_withdrawal', 'details_confirmed', 'images_yes', 'share')",
        ]);
        StrictSchema::addColumns('parent_report_items', function (Blueprint $t): void {
            $t->boolean('without_letter')->default(false);
        });

        // bisher liessen sich ohne Brief auch E-Mail und Mobilnummer melden: Die offenen Meldungen behalten ihre Herkunft
        DB::table('parent_report_items')->where('status', 'open')
            ->whereIn('parent_access_id', DB::table('parent_accesses')->where('login_mode', 'mail')->select('id'))->update(['without_letter' => true]);

        DB::table('parent_accesses')->where('login_mode', 'mail')->update([
            'login_mode' => 'letter', 'login_mode_confirmed_at' => null, 'personal_data_confirmed_at' => null, 'confirmed_areas' => null,
            'link_token_hash' => null, 'link_expires_at' => null,
            'otp_hash' => null, 'otp_expires_at' => null, 'otp_attempts' => 0, 'otp_challenge_hash' => null,
            'session_version' => DB::raw('session_version + 1'),
        ]);
    }

    public function down(): void
    {
        if (DB::table('parent_accesses')->where('login_mode', 'mail')->exists() || DB::table('parent_pending_submissions')->exists()) {
            throw new RuntimeException('Es gibt Elternzugänge ohne Brief oder unbestätigte Eingaben; zuerst auf Brief umstellen.');
        }
        Schema::table('parent_report_items', fn (Blueprint $t) => $t->dropColumn('without_letter'));
        Schema::dropIfExists('parent_pending_submissions');
    }
};
