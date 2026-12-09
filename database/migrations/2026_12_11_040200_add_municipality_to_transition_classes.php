<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kinder ohne Klasse (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 2): Die Klasse trägt die
| Gemeinde ihres Schulhauses, damit das Kind über (Klasse, Einschulung, Gemeinde) auf seine Klasse verweisen kann und
| Einschulung und Gemeinde am Kind zur Klasse passen müssen – ohne Trigger (Konsistenz über zusammengesetzte
| Fremdschlüssel):
| - sending_schools: UNIQUE (organization_id, id, sending_municipality_id) als Ziel des Verweises der Klasse
| - transition_classes.sending_municipality_id (NOT NULL, aus dem Schulhaus befüllt) mit Fremdschlüssel
|   (organization_id, sending_school_id, sending_municipality_id) → sending_schools: die Gemeinde der Klasse ist immer
|   die ihres Schulhauses
| - transition_classes: UNIQUE (organization_id, id, transition_round_id, sending_municipality_id) als Ziel des
|   Verweises des Kindes (Migration 040300), Indizes (Einschulung, Gemeinde) für die Zähler und zum Verweis auf das Schulhaus
| Gesetzt wird die Spalte im Modell (TransitionClass::saving, aus dem Schulhaus).
| SQLite: Spalte anfügen, befüllen, dann NOT NULL und Fremdschlüssel in der gespeicherten Definition (SqliteSchemaEdit).
*/
return new class extends Migration
{
    private const FK = 'foreign key("organization_id", "sending_school_id", "sending_municipality_id") references "sending_schools"("organization_id", "id", "sending_municipality_id")';

    public function up(): void
    {
        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->unique(['organization_id', 'id', 'sending_municipality_id'], 'sending_schools_org_id_municipality_unique');
        });
        StrictSchema::addColumns('transition_classes', function (Blueprint $t): void {
            $t->uuid('sending_municipality_id')->nullable();
        });
        DB::statement('update "transition_classes" set "sending_municipality_id" = (select "s"."sending_municipality_id" from "sending_schools" as "s" where "s"."organization_id" = "transition_classes"."organization_id" and "s"."id" = "transition_classes"."sending_school_id")');

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_classes', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, '"sending_municipality_id" TEXT', '"sending_municipality_id" TEXT not null');

                return SqliteSchemaEdit::appendConstraint($sql, 'constraint "transition_classes_school_municipality_fk" '.self::FK);
            });
        } else {
            $db->statement('alter table "transition_classes" alter column "sending_municipality_id" set not null');
            $db->statement('alter table "transition_classes" add constraint "transition_classes_school_municipality_fk" foreign key ("organization_id", "sending_school_id", "sending_municipality_id") references "sending_schools" ("organization_id", "id", "sending_municipality_id")');
        }

        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->unique(['organization_id', 'id', 'transition_round_id', 'sending_municipality_id'], 'transition_classes_org_id_round_municipality_unique');
            $t->index(['organization_id', 'transition_round_id', 'sending_municipality_id'], 'transition_classes_round_municipality_index');
            $t->index(['organization_id', 'sending_school_id', 'sending_municipality_id'], 'transition_classes_school_municipality_index');
        });
    }

    public function down(): void
    {
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->dropIndex('transition_classes_round_municipality_index');
            $t->dropIndex('transition_classes_school_municipality_index');
            $t->dropUnique('transition_classes_org_id_round_municipality_unique');
        });
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_classes', function (string $sql): string {
                $sql = SqliteSchemaEdit::replaceOnce($sql, ', constraint "transition_classes_school_municipality_fk" '.self::FK, '');

                return SqliteSchemaEdit::replaceOnce($sql, '"sending_municipality_id" TEXT not null', '"sending_municipality_id" TEXT');
            });
        } else {
            $db->statement('alter table "transition_classes" drop constraint "transition_classes_school_municipality_fk"');
        }
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->dropColumn('sending_municipality_id');
        });
        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->dropUnique('sending_schools_org_id_municipality_unique');
        });
    }
};
