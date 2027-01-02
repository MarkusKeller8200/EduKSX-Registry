<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Vorabkontrolle und Sperre vor echten Daten (#1070, AD123, Auflagen 2666–2675): Angaben verschlüsselt, dazu der Beginn der Vorbereitung.
| Drei neue Gegenstände der Bestätigungen: Vertrag unterschrieben, Ergebnis der Vorabkontrolle, Auflagen erledigt. Additiv.
|
| down() bricht ab, sobald Angaben oder Bestätigungen erfasst sind: Ohne sie gäbe es keinen Nachweis der Freigabe.
*/
return new class extends Migration
{
    private const NEW = ['contract_signed', 'prior_check', 'conditions_met'];

    private const OLD = ['digital_signature', 'signature_upload', 'board_letter', 'class_letter', 'primary_heads'];

    public function up(): void
    {
        Schema::create('prior_checks', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->text('details')->nullable();
            $t->date('preparation_started_on');
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique('organization_id', 'prior_checks_organization_unique');
        });
        StrictSchema::harden('prior_checks', []);
        $this->subjects([...self::OLD, ...self::NEW], ['board_letter', 'class_letter', ...self::NEW]);
    }

    public function down(): void
    {
        if (DB::table('prior_checks')->whereNotNull('details')->exists() || DB::table('school_approvals')->whereIn('subject', self::NEW)->exists()) {
            throw new RuntimeException('Es sind Angaben oder Bestätigungen zur Vorabkontrolle erfasst. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        $this->subjects(self::OLD, ['board_letter', 'class_letter']);
        Schema::dropIfExists('prior_checks');
    }

    /**
     * @param  list<string>  $subjects
     * @param  list<string>  $hashed  Gegenstände mit Prüfwert
     */
    private function subjects(array $subjects, array $hashed): void
    {
        $list = fn (array $values): string => implode(', ', array_map(fn (string $s): string => "'{$s}'", $values));
        StrictSchema::replaceChecks('school_approvals', [
            'school_approvals_subject_check' => '"subject" in ('.$list($subjects).')',
            'school_approvals_text_check' => '("subject" in ('.$list($hashed).')) = ("text_hash" is not null)',
        ]);
    }
};
