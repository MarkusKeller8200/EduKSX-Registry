<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kinder ohne Klasse (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 3; Entscheid Markus 09.12.:
| Klasse und KLP beim Import freiwillig). Die Primar-Verwaltung teilt solche Kinder später einer Klasse zu.
| - transition_class_id wird nullable (leer = «ohne Klasse»)
| - sending_municipality_id (NOT NULL, aus der Klasse befüllt): Gemeinde direkt am Kind, für Zähler und Zugriff
| - Verweis auf die Klasse neu über (organization_id, transition_class_id, transition_round_id,
|   sending_municipality_id) → transition_classes: Einschulung und Gemeinde des Kindes passen immer zur Klasse. Bei
|   leerer Klasse wird der Verweis nicht geprüft (MATCH SIMPLE, Standard in SQLite und PostgreSQL).
|   ON DELETE NO ACTION statt CASCADE: Eine Klasse löschen setzt ihre Kinder vorher im Code auf «ohne Klasse»
|   (TransitionClass::deleting); gelöscht werden Kinder nur noch mit der Einschulung.
| - Verweis (organization_id, sending_municipality_id) → sending_municipalities
| - Index (Organisation, Gemeinde, Einschulung, Klasse) für den Verweis auf die Gemeinde, «ohne Klasse» und die
|   Zähler je Gemeinde; Index zum neuen Verweis auf die Klasse ersetzt (organization_id, transition_class_id)
| down() bricht ab, solange Kinder ohne Klasse bestehen.
*/
return new class extends Migration
{
    private const OLD_FK = 'foreign key("organization_id", "transition_class_id") references "transition_classes"("organization_id", "id") on delete cascade';

    private const NEW_FK = 'foreign key("organization_id", "transition_class_id", "transition_round_id", "sending_municipality_id") references "transition_classes"("organization_id", "id", "transition_round_id", "sending_municipality_id")';

    private const MUNICIPALITY_FK = 'foreign key("organization_id", "sending_municipality_id") references "sending_municipalities"("organization_id", "id")';

    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->uuid('sending_municipality_id')->nullable();
        });
        DB::statement('update "transition_students" set "sending_municipality_id" = (select "c"."sending_municipality_id" from "transition_classes" as "c" where "c"."organization_id" = "transition_students"."organization_id" and "c"."id" = "transition_students"."transition_class_id")');

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_students', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"transition_class_id" TEXT not null', '"transition_class_id" TEXT');
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"sending_municipality_id" TEXT', '"sending_municipality_id" TEXT not null');
                $sql = SqliteSchemaEdit::replaceOnce($sql, self::OLD_FK, 'constraint "transition_students_class_fk" '.self::NEW_FK);

                return SqliteSchemaEdit::appendConstraint($sql, 'constraint "transition_students_municipality_fk" '.self::MUNICIPALITY_FK);
            });
        } else {
            $db->statement('alter table "transition_students" alter column "transition_class_id" drop not null');
            $db->statement('alter table "transition_students" alter column "sending_municipality_id" set not null');
            $db->statement('alter table "transition_students" drop constraint "transition_students_class_fk"');
            $db->statement('alter table "transition_students" add constraint "transition_students_class_fk" foreign key ("organization_id", "transition_class_id", "transition_round_id", "sending_municipality_id") references "transition_classes" ("organization_id", "id", "transition_round_id", "sending_municipality_id")');
            $db->statement('alter table "transition_students" add constraint "transition_students_municipality_fk" foreign key ("organization_id", "sending_municipality_id") references "sending_municipalities" ("organization_id", "id")');
        }

        Schema::table('transition_students', function (Blueprint $t): void {
            // Gemeinde vorne: dient dem Verweis auf die Gemeinde, «ohne Klasse» und den Zählern je Gemeinde
            $t->index(['organization_id', 'sending_municipality_id', 'transition_round_id', 'transition_class_id'], 'transition_students_municipality_index');
            // Index zum neuen Verweis auf die Klasse ersetzt den bisherigen (organization_id, transition_class_id)
            $t->dropIndex('transition_students_class_index');
            $t->index(['organization_id', 'transition_class_id', 'transition_round_id', 'sending_municipality_id'], 'transition_students_class_fk_index');
        });
    }

    public function down(): void
    {
        if (DB::table('transition_students')->whereNull('transition_class_id')->exists()) {
            throw new RuntimeException('Es bestehen Kinder ohne Klasse. Rückgängig machen ginge nur mit Löschen – abgebrochen.');
        }
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropIndex('transition_students_municipality_index');
            $t->dropIndex('transition_students_class_fk_index');
            $t->index(['organization_id', 'transition_class_id'], 'transition_students_class_index');
        });
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_students', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, ', constraint "transition_students_municipality_fk" '.self::MUNICIPALITY_FK, '');
                $sql = SqliteSchemaEdit::replaceOnce($sql, 'constraint "transition_students_class_fk" '.self::NEW_FK, self::OLD_FK);
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"sending_municipality_id" TEXT not null', '"sending_municipality_id" TEXT');

                return SqliteSchemaEdit::replaceOnce($sql, '"transition_class_id" TEXT,', '"transition_class_id" TEXT not null,');
            });
        } else {
            $db->statement('alter table "transition_students" drop constraint "transition_students_municipality_fk"');
            $db->statement('alter table "transition_students" drop constraint "transition_students_class_fk"');
            $db->statement('alter table "transition_students" add constraint "transition_students_class_fk" foreign key ("organization_id", "transition_class_id") references "transition_classes" ("organization_id", "id") on delete cascade');
            $db->statement('alter table "transition_students" alter column "transition_class_id" set not null');
        }
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropColumn('sending_municipality_id');
        });
    }
};
