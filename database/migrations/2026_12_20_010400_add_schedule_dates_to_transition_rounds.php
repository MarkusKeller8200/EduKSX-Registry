<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Weitere Termine des Terminplans (#329, U73) und Frist «Unterschriften der Eltern bis» (#326, U69): Excel-Vorlage an
| die Primarschulverwaltungen, Datenlieferung bis, Linkversand an die Klassenlehrpersonen, Unterschriften bis, Abgabe
| Beilagen bis, Versand Zuteilungsbriefe. Nur Termine, keine Personendaten. Additiv und nullable.
*/
return new class extends Migration
{
    private const COLUMNS = ['template_sent_on', 'data_delivery_due_on', 'links_sent_on', 'signatures_due_on', 'attachments_due_on', 'decision_letters_on'];

    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            foreach (self::COLUMNS as $column) {
                $t->date($column)->nullable();
            }
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(self::COLUMNS);
        });
    }
};
