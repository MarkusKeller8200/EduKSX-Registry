<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zuteilungswünsche mit Auswahl (#204, Paket Z9 aus #189, Entscheid D5 = U46, Auflagen 640–645). Erweitert
| placement_wishes (#115) statt einer neuen Tabelle:
|
| - neue Arten «with_student» (mit Kind), «not_with_student» (nicht mit Kind), «with_teacher» (bei Lehrperson der Sek);
|   «school_house» neu mit Auswahl (secondary_school_house_id). Die bisherigen Arten «class» und «companion» mit
|   Freitext bleiben für bestehende Wünsche gültig (lesen, Ergebnis, löschen), neu erfassen lassen sie sich nicht mehr.
| - content (verschlüsselter Freitext) wird nullable: nur noch für bestehende Freitext-Wünsche; ein neuer Wunsch hat nie
|   Freitext, auch keine Begründung zu «nicht mit» (Auflage 640)
| - transition_round_id (aus dem Kind befüllt) mit zusammengesetzten Fremdschlüsseln (organization_id,
|   transition_round_id, transition_student_id bzw. target_student_id) → transition_students(organization_id,
|   transition_round_id, id): das Wunschziel ist immer ein Kind derselben Einschulung. Beide «cascade»: der Wunsch
|   verschwindet mit dem Kind, das ihn hat, und mit dem Kind, das darin genannt wird (Auflage 644)
| - secondary_school_house_id → secondary_school_houses «cascade» (ein Schulhaus lässt sich nur ohne Klassen löschen)
| - teacher_name: Name der Lehrperson der Sek, verschlüsselt, höchstens 100 Zeichen (Prüfung in der Anwendung; es gibt
|   keine Liste der Sek-Lehrpersonen)
| - source: «school» (Verwaltung Sek) oder «class_teacher» (Klassenlehrperson im Gespräch); die KLP sieht nur die
|   selbst erfassten Wünsche der eigenen Klasse (Auflage 641)
| - CHECK: je Art genau die passenden Angaben (placement_wishes_detail_check), Ziel nie das Kind selbst
|
| PostgreSQL: ALTER TABLE. SQLite (Tests, lokal): Spalten mit ADD COLUMN, Regeln und Verweise über SqliteSchemaEdit (kein
| Neuaufbau). down() bricht ab, solange Wünsche der neuen Form bestehen.
*/
return new class extends Migration
{
    private const KIND_OLD = '"kind" in (\'school_house\', \'class\', \'companion\')';

    private const KIND_NEW = '"kind" in (\'school_house\', \'class\', \'companion\', \'with_student\', \'not_with_student\', \'with_teacher\')';

    private const DETAIL = '("kind" = \'school_house\' and "target_student_id" is null and "teacher_name" is null'
        .' and (("secondary_school_house_id" is not null and "content" is null) or ("secondary_school_house_id" is null and "content" is not null)))'
        .' or ("kind" in (\'with_student\', \'not_with_student\') and "target_student_id" is not null and "secondary_school_house_id" is null and "teacher_name" is null and "content" is null)'
        .' or ("kind" = \'with_teacher\' and "teacher_name" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "content" is null)'
        .' or ("kind" in (\'class\', \'companion\') and "content" is not null and "secondary_school_house_id" is null and "target_student_id" is null and "teacher_name" is null)';

    /** @return array<string, string> Name → Ausdruck der neuen Tabellenregeln */
    private function checks(): array
    {
        return [
            'placement_wishes_detail_check' => self::DETAIL,
            'placement_wishes_target_self_check' => '"target_student_id" is null or "target_student_id" <> "transition_student_id"',
            // die Klassenlehrperson erfasst nur Wünsche mit Auswahl, nie Freitext
            'placement_wishes_source_content_check' => '"source" = \'school\' or "content" is null',
        ];
    }

    /** @return array<string, string> Name → Verweis (ohne «constraint») */
    private function references(): array
    {
        return [
            'placement_wishes_round_student_fk' => 'foreign key ("organization_id", "transition_round_id", "transition_student_id") references "transition_students" ("organization_id", "transition_round_id", "id") on delete cascade',
            'placement_wishes_target_fk' => 'foreign key ("organization_id", "transition_round_id", "target_student_id") references "transition_students" ("organization_id", "transition_round_id", "id") on delete cascade',
            'placement_wishes_house_fk' => 'foreign key ("organization_id", "secondary_school_house_id") references "secondary_school_houses" ("organization_id", "id") on delete cascade',
        ];
    }

    public function up(): void
    {
        StrictSchema::addColumns('placement_wishes', function (Blueprint $t): void {
            $t->uuid('transition_round_id')->nullable();
            $t->uuid('secondary_school_house_id')->nullable();
            $t->uuid('target_student_id')->nullable();
            // verschlüsselt
            $t->text('teacher_name')->nullable();
            $t->string('source', 20)->default('school');
        }, [
            'source' => ['placement_wishes_source_check', '"source" in (\'school\', \'class_teacher\')'],
        ]);
        DB::statement('update "placement_wishes" set "transition_round_id" = (select "s"."transition_round_id" from "transition_students" as "s" where "s"."organization_id" = "placement_wishes"."organization_id" and "s"."id" = "placement_wishes"."transition_student_id")');

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('placement_wishes', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"content" TEXT not null,', '"content" TEXT,');
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"transition_round_id" TEXT', '"transition_round_id" TEXT not null');
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::KIND_OLD.')', 'check ('.self::KIND_NEW.')');
                foreach ($this->checks() as $name => $expression) {
                    $sql = SqliteSchemaEdit::appendConstraint($sql, 'constraint "'.$name.'" check ('.$expression.')');
                }
                foreach ($this->references() as $name => $reference) {
                    $sql = SqliteSchemaEdit::appendConstraint($sql, 'constraint "'.$name.'" '.$reference);
                }

                return $sql;
            });
        } else {
            $db->statement('alter table "placement_wishes" alter column "content" drop not null');
            $db->statement('alter table "placement_wishes" alter column "transition_round_id" set not null');
            $db->statement('alter table "placement_wishes" drop constraint "placement_wishes_kind_check"');
            $db->statement('alter table "placement_wishes" add constraint "placement_wishes_kind_check" check ('.self::KIND_NEW.')');
            foreach ($this->checks() as $name => $expression) {
                $db->statement('alter table "placement_wishes" add constraint "'.$name.'" check ('.$expression.')');
            }
            foreach ($this->references() as $name => $reference) {
                $db->statement('alter table "placement_wishes" add constraint "'.$name.'" '.$reference);
            }
        }

        Schema::table('placement_wishes', function (Blueprint $t): void {
            $t->index(['organization_id', 'transition_round_id', 'transition_student_id'], 'placement_wishes_round_student_index');
            $t->index(['organization_id', 'transition_round_id', 'target_student_id'], 'placement_wishes_target_index');
            $t->index(['organization_id', 'secondary_school_house_id'], 'placement_wishes_house_index');
        });
    }

    public function down(): void
    {
        $new = DB::table('placement_wishes')
            ->whereNotIn('kind', ['school_house', 'class', 'companion'])
            ->orWhereNull('content')
            ->orWhere('source', '<>', 'school')
            ->exists();
        if ($new) {
            throw new RuntimeException('Es bestehen Zuteilungswünsche mit Auswahl. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('placement_wishes', function (Blueprint $t): void {
            $t->dropIndex('placement_wishes_round_student_index');
            $t->dropIndex('placement_wishes_target_index');
            $t->dropIndex('placement_wishes_house_index');
        });

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('placement_wishes', function (string $sql): string {
                foreach ($this->references() as $name => $reference) {
                    $sql = SqliteSchemaEdit::replaceOnce($sql, ', constraint "'.$name.'" '.$reference, '');
                }
                foreach ($this->checks() as $name => $expression) {
                    $sql = SqliteSchemaEdit::replaceOnce($sql, ', constraint "'.$name.'" check ('.$expression.')', '');
                }
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'check ('.self::KIND_NEW.')', 'check ('.self::KIND_OLD.')');
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"transition_round_id" TEXT not null', '"transition_round_id" TEXT');

                return SqliteSchemaEdit::replaceOnce($sql, '"content" TEXT,', '"content" TEXT not null,');
            });
        } else {
            foreach (array_keys($this->references()) as $name) {
                $db->statement('alter table "placement_wishes" drop constraint "'.$name.'"');
            }
            foreach (array_keys($this->checks()) as $name) {
                $db->statement('alter table "placement_wishes" drop constraint "'.$name.'"');
            }
            $db->statement('alter table "placement_wishes" drop constraint "placement_wishes_source_check"');
            $db->statement('alter table "placement_wishes" drop constraint "placement_wishes_kind_check"');
            $db->statement('alter table "placement_wishes" add constraint "placement_wishes_kind_check" check ('.self::KIND_OLD.')');
            $db->statement('alter table "placement_wishes" alter column "content" set not null');
        }
        Schema::table('placement_wishes', function (Blueprint $t): void {
            $t->dropColumn(['transition_round_id', 'secondary_school_house_id', 'target_student_id', 'teacher_name', 'source']);
        });
    }
};
