<?php

use App\Transition\ReopenReason;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Wiederöffnen mit fester Kategorie (#86, Auflage 139): transition_forms.reopen_reason_category (Werte aus
| App\Transition\ReopenReason, CHECK) ersetzt den Pflicht-Freitext. Der Freitext (reopen_reason, verschlüsselt) wird
| nicht mehr geschrieben; bisherige Werte (Beta, nur erfundene Daten) werden geleert, damit keine Angaben zum Kind ohne
| Leserecht liegen bleiben. Bereits wieder geöffnete Formulare erhalten die Kategorie «other». Die Spalte reopen_reason
| bleibt vorerst (leer), damit die Migration ohne Tabellenumbau auskommt.
*/
return new class extends Migration
{
    public function up(): void
    {
        $values = implode(', ', array_map(fn (ReopenReason $r): string => "'".$r->value."'", ReopenReason::cases()));
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->string('reopen_reason_category', 30)->nullable();
        }, [
            'reopen_reason_category' => ['transition_forms_reopen_reason_category_check', '"reopen_reason_category" is null or "reopen_reason_category" in ('.$values.')'],
        ]);
        DB::table('transition_forms')->whereNotNull('reopened_at')->update(['reopen_reason_category' => ReopenReason::Other->value]);
        DB::table('transition_forms')->whereNotNull('reopen_reason')->update(['reopen_reason' => null]);
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('reopen_reason_category');
        });
    }
};
