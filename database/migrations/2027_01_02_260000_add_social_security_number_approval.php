<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Bestätigung der Schule zur AHV-Nummer (#1081, KONZEPT-DATENSCHUTZ-ZH AH10, Auflage 2748): neuer Gegenstand (nur CHECKs). Dazu je
| Download einer Importdatei, ob sie die Nummer enthielt (Auflage 2751), und je Kind
| Art und Zeitpunkt eines Nachtrags oder einer gemeldeten Abweichung, ohne Nummer (Auflage 2756), und wann das unterschriebene Blatt «Personaldaten» auf Papier vorlag (Auflage 2766). Additiv.
|
| down() bricht ab, sobald eine Bestätigung erfasst ist: Sie ist der Nachweis.
*/
return new class extends Migration
{
    private const NEW = 'social_security_number';

    private const HASHED = ['board_letter', 'class_letter', 'contract_signed', 'prior_check', 'conditions_met'];

    private const PLAIN = ['digital_signature', 'signature_upload', 'primary_heads'];

    public function up(): void
    {
        $this->subjects([...self::HASHED, self::NEW]);
        StrictSchema::addColumns('transition_data_transfers', function (Blueprint $t): void {
            $t->boolean('with_social_security_number')->nullable();
        });
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->string('social_security_number_note', 20)->nullable();
            $t->timestamp('social_security_number_noted_at')->nullable();
            $t->timestamp('personal_data_confirmed_at')->nullable();
        }, ['social_security_number_note' => ['transition_students_ssn_note_check', '"social_security_number_note" in (\'supplement\', \'supplement_ignored\', \'mismatch\', \'delivery_ignored\')']]);
    }

    public function down(): void
    {
        if (DB::table('school_approvals')->where('subject', self::NEW)->exists()) {
            throw new RuntimeException('Es ist eine Bestätigung zur AHV-Nummer erfasst. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        $this->subjects(self::HASHED);
        Schema::table('transition_data_transfers', function (Blueprint $t): void {
            $t->dropColumn('with_social_security_number');
        });
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropColumn(['social_security_number_note', 'social_security_number_noted_at', 'personal_data_confirmed_at']);
        });
    }

    /** @param  list<string>  $hashed  Gegenstände mit Prüfwert */
    private function subjects(array $hashed): void
    {
        $list = fn (array $values): string => implode(', ', array_map(fn (string $s): string => "'{$s}'", $values));
        StrictSchema::replaceChecks('school_approvals', [
            'school_approvals_subject_check' => '"subject" in ('.$list([...self::PLAIN, ...$hashed]).')',
            'school_approvals_text_check' => '("subject" in ('.$list($hashed).')) = ("text_hash" is not null)',
        ]);
    }
};
