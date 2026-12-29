<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Erziehungsberechtigt, informationsberechtigt und acht Beziehungen (#877, U130):
|
| - transition_guardians.authority: parental (Vorgabe, wie bisher), information oder none.
| - transition_guardians.relationship_type: sechs weitere Beziehungen; «guardian» bleibt.
| - parent_report_items.field: neu auch authority.
|
| down() bricht ab, solange eine neue Beziehung, eine Einschränkung oder eine Meldung dazu besteht: Der alte Code gäbe diesen Personen sonst alle Rechte.
*/
return new class extends Migration
{
    private const CHECK = 'transition_guardians_relationship_check';

    private const OLD = '"relationship_type" in (\'mother\', \'father\', \'guardian\')';

    private const NEW = '"relationship_type" in (\'mother\', \'father\', \'guardian\', \'foster_mother\', \'foster_father\', \'fathers_partner_f\', \'mothers_partner_m\', \'mothers_partner_f\', \'fathers_partner_m\')';

    private const FIELDS = [
        'family_name', 'given_name', 'born_on', 'street_address', 'postal_code', 'locality', 'phone', 'last_name', 'first_name', 'relationship_type', 'email', 'mobile_phone',
        'call_name', 'all_given_names', 'salutation', 'gender', 'nationality_code', 'origin_country', 'place_of_origin', 'first_language_code',
        'colloquial_language', 'social_security_number', 'address_type', 'country', 'moved_in_on', 'emergency1_person', 'emergency1_phone',
        'emergency2_person', 'emergency2_phone', 'work_email', 'work_phone', 'care_of', 'image_note', 'school_note', 'custody_note',
    ];

    public function up(): void
    {
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->string('authority', 20)->default('parental');
        }, ['authority' => ['transition_guardians_authority_check', '"authority" in (\'parental\', \'information\', \'none\')']]);
        $this->relationships(self::OLD, self::NEW, 20);
        StrictSchema::replaceChecks('parent_report_items', ['parent_report_items_field_check' => self::fields([...self::FIELDS, 'authority'])]);
    }

    public function down(): void
    {
        if (DB::table('transition_guardians')->where('authority', '<>', 'parental')->orWhereNotIn('relationship_type', ['mother', 'father', 'guardian'])->exists()
            || DB::table('parent_report_items')->where('field', 'authority')->exists()) {
            throw new RuntimeException('Es gibt Personen mit neuer Beziehung oder ohne Erziehungsberechtigung oder Meldungen dazu; zuerst klären.');
        }
        StrictSchema::replaceChecks('parent_report_items', ['parent_report_items_field_check' => self::fields(self::FIELDS)]);
        $this->relationships(self::NEW, self::OLD, 10);
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('alter table "transition_guardians" drop constraint if exists "transition_guardians_authority_check"');
        }
        Schema::table('transition_guardians', fn (Blueprint $t) => $t->dropColumn('authority'));
    }

    /**
     * CHECK der Beziehung ersetzen. Unter SQLite zeigen Fremdschlüssel auf die Tabelle, ein Neuaufbau (StrictSchema::replaceChecks) geht
     * darum nicht. Die Regel lässt sich nach sqlite.org (ALTER TABLE, «writable_schema») in der Definition ersetzen: Die gespeicherten
     * Zeilen ändern sich nicht.
     */
    private function relationships(string $from, string $to, int $length): void
    {
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            $db->statement('alter table "transition_guardians" alter column "relationship_type" type varchar('.$length.')');
            StrictSchema::replaceChecks('transition_guardians', [self::CHECK => $to]);

            return;
        }
        $create = (string) $db->scalar("select sql from sqlite_master where type = 'table' and name = 'transition_guardians'");
        if (! str_contains($create, $from)) {
            throw new RuntimeException('transition_guardians: Regel der Beziehung nicht gefunden.');
        }
        $version = (int) $db->scalar('pragma schema_version');
        $db->statement('pragma writable_schema = on');
        try {
            $db->update("update sqlite_master set sql = ? where type = 'table' and name = 'transition_guardians'", [str_replace($from, $to, $create)]);
            $db->statement('pragma schema_version = '.($version + 1));
        } finally {
            $db->statement('pragma writable_schema = reset');
        }
        if ($db->scalar('pragma quick_check') !== 'ok') {
            throw new RuntimeException('transition_guardians: Prüfung der Datenbank nach dem Ersetzen der Regel fehlgeschlagen.');
        }
    }

    /** @param list<string> $fields */
    private static function fields(array $fields): string
    {
        return '"field" in ('.implode(', ', array_map(fn (string $f): string => "'{$f}'", $fields)).')';
    }
};
