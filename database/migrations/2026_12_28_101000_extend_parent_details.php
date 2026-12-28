<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Angaben im Elternzugang nach der Vorlage V8 (#841, U121):
|
| - parent_report_items.field: erlaubt neu die Felder der Vorlage V8, die Eltern sehen oder nachtragen dürfen, und Hinweise
|   (…_note). Welche Person welches Feld melden darf, prüft DetailRights.
| - parent_accesses.confirmed_areas: Bereich → Zeitpunkt der Prüfung durch die Person (keine Kopie der Angaben).
| - parent_accesses.contact_shared_at: Freigabe von Name und E-Mail-Adresse für die andere erziehungsberechtigte Person.
| - transition_students.contact_protected_at: Vermerk der Verwaltung «Kontaktangaben geschützt», ohne Grund.
|
| down() bricht ab, solange Meldungen zu neuen Feldern oder Vermerke bestehen: Sie gingen sonst still verloren.
*/
return new class extends Migration
{
    private const BEFORE = ['family_name', 'given_name', 'born_on', 'street_address', 'postal_code', 'locality', 'phone', 'last_name', 'first_name', 'relationship_type', 'email', 'mobile_phone'];

    private const ADDED = [
        'call_name', 'all_given_names', 'salutation', 'gender', 'nationality_code', 'origin_country', 'place_of_origin', 'first_language_code',
        'colloquial_language', 'social_security_number', 'address_type', 'country', 'moved_in_on', 'emergency1_person', 'emergency1_phone',
        'emergency2_person', 'emergency2_phone', 'work_email', 'work_phone', 'care_of', 'image_note', 'school_note', 'custody_note',
    ];

    public function up(): void
    {
        StrictSchema::replaceChecks('parent_report_items', ['parent_report_items_field_check' => self::check([...self::BEFORE, ...self::ADDED])]);
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->text('confirmed_areas')->nullable();
            $t->timestamp('contact_shared_at')->nullable();
        });
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->timestamp('contact_protected_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('parent_report_items')->where(fn ($q) => $q->whereIn('field', self::ADDED)
            // bisher nur beim anderen Ziel erlaubt: Der alte Code schriebe sie in Spalten, die es dort nicht gibt
            ->orWhere(fn ($q) => $q->where('target', 'student')->whereIn('field', ['email', 'mobile_phone']))
            ->orWhere(fn ($q) => $q->where('target', 'guardian')->whereIn('field', ['born_on', 'street_address', 'postal_code', 'locality', 'phone'])))->exists()) {
            throw new RuntimeException('Es gibt Meldungen der Eltern zu Feldern der Vorlage V8; zuerst entscheiden und löschen.');
        }
        if (DB::table('transition_students')->whereNotNull('contact_protected_at')->exists()) {
            throw new RuntimeException('Es gibt Kinder mit dem Vermerk «Kontaktangaben geschützt»; zuerst klären und aufheben.');
        }
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn('contact_protected_at'));
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn(['confirmed_areas', 'contact_shared_at']));
        StrictSchema::replaceChecks('parent_report_items', ['parent_report_items_field_check' => self::check(self::BEFORE)]);
    }

    /** @param list<string> $fields */
    private static function check(array $fields): string
    {
        return '"field" in ('.implode(', ', array_map(fn (string $f): string => "'{$f}'", $fields)).')';
    }
};
