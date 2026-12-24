<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Alte Formulare mit AHV-Nummer (#446, Auflage 1350): Bis zum 23.12.2026 stand die AHV-Nummer auf dem gedruckten Formular. Ob sie auf einem
| Scan zu sehen ist, weiss die Anwendung nicht. Darum gelten alle bei diesem Update vorhandenen Formular-Scans als betroffen, ebenso
| Blätter mit einem vorhandenen Dokumentcode, die erst später eingescannt werden.
| Additiv: Ein früherer Code kennt die Spalten nicht und lässt sie stehen.
*/
return new class extends Migration
{
    private const TABLES = ['document_codes', 'paper_scans'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            StrictSchema::addColumns($table, function (Blueprint $t): void {
                $t->boolean('may_show_social_security_number')->default(false);
            });
            DB::table($table)->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('may_show_social_security_number'));
        }
    }
};
