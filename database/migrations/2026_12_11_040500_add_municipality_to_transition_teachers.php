<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Klassenlehrperson an der Gemeinde (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 5;
| Entscheid Markus 09.12. Nr. 4): Eine LP aus dem Import mit E-Mail, aber ohne Klasse wird an die Gemeinde gebunden
| angelegt; der Abgleich nach Name sucht nur unter den LP der Gemeinde. Nullable: LP der Sek-Verwaltung ohne
| Gemeinde bleiben möglich. Verweis (organization_id, sending_municipality_id) → sending_municipalities; bei leerer
| Gemeinde nicht geprüft (MATCH SIMPLE). Bestehende LP erhalten die Gemeinde, wenn alle ihre Klassen in einer Gemeinde
| liegen.
*/
return new class extends Migration
{
    private const FK = 'foreign key("organization_id", "sending_municipality_id") references "sending_municipalities"("organization_id", "id")';

    public function up(): void
    {
        StrictSchema::addColumns('transition_teachers', function (Blueprint $t): void {
            $t->uuid('sending_municipality_id')->nullable();
            $t->index(['organization_id', 'sending_municipality_id'], 'transition_teachers_municipality_index');
        });

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_teachers', fn (string $sql): string => SqliteSchemaEdit::appendConstraint($sql, 'constraint "transition_teachers_municipality_fk" '.self::FK));
        } else {
            $db->statement('alter table "transition_teachers" add constraint "transition_teachers_municipality_fk" foreign key ("organization_id", "sending_municipality_id") references "sending_municipalities" ("organization_id", "id")');
        }

        // je LP die Gemeinden ihrer Klassen; nur bei genau einer Gemeinde setzen
        $pairs = DB::table('transition_class_teachers as ct')
            ->join('transition_classes as c', fn ($j) => $j->on('c.organization_id', '=', 'ct.organization_id')->on('c.id', '=', 'ct.transition_class_id'))
            ->distinct()->get(['ct.transition_teacher_id as teacher_id', 'c.sending_municipality_id as municipality_id']);
        foreach ($pairs->groupBy('teacher_id') as $teacherId => $rows) {
            if ($rows->count() === 1) {
                DB::table('transition_teachers')->where('id', (string) $teacherId)->update(['sending_municipality_id' => $rows->first()->municipality_id]);
            }
        }
    }

    public function down(): void
    {
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('transition_teachers', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, ', constraint "transition_teachers_municipality_fk" '.self::FK, ''));
        } else {
            $db->statement('alter table "transition_teachers" drop constraint "transition_teachers_municipality_fk"');
        }
        Schema::table('transition_teachers', function (Blueprint $t): void {
            $t->dropIndex('transition_teachers_municipality_index');
            $t->dropColumn('sending_municipality_id');
        });
    }
};
