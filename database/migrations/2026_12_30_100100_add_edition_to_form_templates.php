<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Standardformulare (#962): Ausgabe von EduKSX, aus der diese Fassung stammt; leer = von der Schule oder das mitgelieferte V8 (Ausgabe 1).
| `document_codes.form_template_id` leer heisst für immer V8. Additiv: Ein früherer Code kennt die Spalten nicht und lässt sie stehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('form_templates', function (Blueprint $t): void {
            $t->integer('edition')->nullable();
            // die Schule hat Felder dieser Ausgabe verändert
            $t->boolean('adapted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('form_templates', fn (Blueprint $t) => $t->dropColumn(['edition', 'adapted']));
    }
};
