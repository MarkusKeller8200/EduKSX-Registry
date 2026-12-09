<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Weitere Angaben je erziehungsberechtigter Person aus der Gemeindeliste (#159 Teil B): Anrede, Titel, Rufname,
| Vornamen, Geschlecht, Geburtsdatum, Telefon privat/Geschäft, E-Mail Geschäft, c/o, eigene Adresse, Adressart,
| sorge- und korrespondenzberechtigt. Ein verschlüsselter Block (App-Schlüssel, Array), additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->text('details')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_guardians', function (Blueprint $t): void {
            $t->dropColumn('details');
        });
    }
};
