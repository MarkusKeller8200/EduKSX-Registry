<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Vorgesehene Klassenlehrperson einer Sek-Klasse (#705), freiwillig: damit der Wunsch «Bei Lehrperson» beim Einteilen prüfbar
| ist. Verschlüsselt wie placement_wishes.teacher_name, Höchstlänge in der Anwendung. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('secondary_classes', function (Blueprint $t): void {
            $t->text('teacher_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('secondary_classes', function (Blueprint $t): void {
            $t->dropColumn('teacher_name');
        });
    }
};
