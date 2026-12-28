<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einteilungsgesuch der Eltern im Elternzugang und per E-Mail (#746, Entscheid E7 = U102):
|
| - source: zusätzlich «parent» (Elternzugang) und «email» (von der Verwaltung Sek aus einer E-Mail erfasst)
| - submitted_by_guardian_id: Person, die das Gesuch im Elternzugang gestellt hat. Einfacher Fremdschlüssel mit SET NULL
|   (zusammengesetzt würde auch organization_id leeren); Kind und Person setzt nur der Code aus dem Zugang
| - named_person (verschlüsselt): Name des Kindes, wie ihn die Eltern geschrieben haben, bis die Verwaltung ihn einem
|   Kind zuordnet; danach leer. CHECK: bei «mit / nicht mit Kind» genau eines von Kind und Name
| - reason_code: Grund aus einer festen Liste, nie zu «nicht mit Kind»
| - höchstens ein Gesuch je Person und Art (Teilindex)
|
| down() bricht ab, solange Gesuche der neuen Herkunft bestehen.
*/
return new class extends Migration
{
    private const SOURCE_OLD = '"source" in (\'school\', \'class_teacher\')';

    private const SOURCE_NEW = '"source" in (\'school\', \'class_teacher\', \'parent\', \'email\')';

    private const REASON = '"reason_code" is null or ("reason_code" in (\'siblings\', \'school_route\', \'care_place\', \'friendship\', \'other\')'
        .' and "source" in (\'parent\', \'email\') and "kind" <> \'not_with_student\')';

    private const DETAIL_OLD = '("kind" = \'school_house\' and "target_student_id" is null and "teacher_name" is null'
        .' and (("secondary_school_house_id" is not null and "content" is null) or ("secondary_school_house_id" is null and "content" is not null)))'
        .' or ("kind" in (\'with_student\', \'not_with_student\') and "target_student_id" is not null and "secondary_school_house_id" is null and "teacher_name" is null and "content" is null)'
        .' or ("kind" = \'with_teacher\' and "teacher_name" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "content" is null)'
        .' or ("kind" in (\'class\', \'companion\') and "content" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "teacher_name" is null)';

    private const DETAIL_NEW = '("kind" = \'school_house\' and "target_student_id" is null and "teacher_name" is null and "named_person" is null'
        .' and (("secondary_school_house_id" is not null and "content" is null) or ("secondary_school_house_id" is null and "content" is not null)))'
        .' or ("kind" in (\'with_student\', \'not_with_student\') and "secondary_school_house_id" is null and "teacher_name" is null and "content" is null'
        .' and (("target_student_id" is not null and "named_person" is null) or ("target_student_id" is null and "named_person" is not null and "source" = \'parent\')))'
        .' or ("kind" = \'with_teacher\' and "teacher_name" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "content" is null and "named_person" is null)'
        .' or ("kind" in (\'class\', \'companion\') and "content" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "teacher_name" is null and "named_person" is null)';

    public function up(): void
    {
        StrictSchema::addColumns('placement_wishes', function (Blueprint $t): void {
            $t->uuid('submitted_by_guardian_id')->nullable();
            // verschlüsselt
            $t->text('named_person')->nullable();
            $t->string('reason_code', 20)->nullable();
        }, [], [
            'submitted_by_guardian_id' => ['transition_guardians', 'set null'],
        ]);

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('placement_wishes', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::SOURCE_OLD.')', 'check ('.self::SOURCE_NEW.')');
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::DETAIL_OLD.')', 'check ('.self::DETAIL_NEW.')');

                return SqliteSchemaEdit::appendConstraint($sql, 'constraint "placement_wishes_reason_code_check" check ('.self::REASON.')');
            });
        } else {
            $this->replaceCheck($db, 'placement_wishes_source_check', self::SOURCE_NEW);
            $this->replaceCheck($db, 'placement_wishes_detail_check', self::DETAIL_NEW);
            $db->statement('alter table "placement_wishes" add constraint "placement_wishes_reason_code_check" check ('.self::REASON.')');
        }
        $db->statement('create unique index "placement_wishes_guardian_kind_unique" on "placement_wishes" ("submitted_by_guardian_id", "kind") where "submitted_by_guardian_id" is not null');
    }

    public function down(): void
    {
        if (DB::table('placement_wishes')->whereIn('source', ['parent', 'email'])->exists()) {
            throw new RuntimeException('Es bestehen Einteilungsgesuche aus dem Elternzugang oder aus E-Mails. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('placement_wishes', fn (Blueprint $t) => $t->dropIndex('placement_wishes_guardian_kind_unique'));

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('placement_wishes', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, ', constraint "placement_wishes_reason_code_check" check ('.self::REASON.')', '');
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::DETAIL_NEW.')', 'check ('.self::DETAIL_OLD.')');
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::SOURCE_NEW.')', 'check ('.self::SOURCE_OLD.')');

                // SQLite löscht keine Spalte mit Fremdschlüssel
                return SqliteSchemaEdit::replaceOnce($sql, '"submitted_by_guardian_id" TEXT references "transition_guardians"("id") on delete set null', '"submitted_by_guardian_id" TEXT');
            });
        } else {
            $db->statement('alter table "placement_wishes" drop constraint "placement_wishes_reason_code_check"');
            $this->replaceCheck($db, 'placement_wishes_detail_check', self::DETAIL_OLD);
            $this->replaceCheck($db, 'placement_wishes_source_check', self::SOURCE_OLD);
            $db->statement('alter table "placement_wishes" drop constraint "placement_wishes_submitted_by_guardian_id_foreign"');
        }
        Schema::table('placement_wishes', fn (Blueprint $t) => $t->dropColumn(['submitted_by_guardian_id', 'named_person', 'reason_code']));
    }

    private function replaceCheck(Connection $db, string $name, string $expression): void
    {
        $db->statement('alter table "placement_wishes" drop constraint "'.$name.'"');
        $db->statement('alter table "placement_wishes" add constraint "'.$name.'" check ('.$expression.')');
    }
};
