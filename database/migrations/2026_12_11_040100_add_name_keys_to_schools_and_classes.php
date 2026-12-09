<?php

use App\Transition\NameKey;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Abgleich von Schulhaus und Klasse beim Import (#159 Teil B, Paket I2, Plan database-designer 09.12.2026, Schritt 1):
| normalisierter Name (App\Transition\NameKey: klein, Umlaute ausgeschrieben, nur Buchstaben und Ziffern), gesetzt
| bei jedem Speichern im Modell. Eindeutig je Gemeinde (Schulhaus) bzw. je Einschulung und Schulhaus (Klasse): «6a»
| und «6 A» sind dieselbe Klasse. Bestehende Zeilen werden hier befüllt; fallen zwei bestehende Namen auf denselben
| Schlüssel, erhält der zweite die ID als Zusatz (bleibt eindeutig, wird beim Abgleich nicht gefunden).
| Die Spalte bleibt nullable (SQLite: ADD COLUMN ohne Vorgabe); NULL kommt nach dem Befüllen nicht mehr vor.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_schools', function (Blueprint $t): void {
            $t->string('name_key', 120)->nullable();
        });
        StrictSchema::addColumns('transition_classes', function (Blueprint $t): void {
            $t->string('name_key', 120)->nullable();
        });

        $this->fill('sending_schools', ['organization_id', 'sending_municipality_id']);
        $this->fill('transition_classes', ['organization_id', 'transition_round_id', 'sending_school_id']);

        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->unique(['organization_id', 'sending_municipality_id', 'name_key'], 'sending_schools_municipality_key_unique');
        });
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->unique(['organization_id', 'transition_round_id', 'sending_school_id', 'name_key'], 'transition_classes_school_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->dropUnique('transition_classes_school_key_unique');
        });
        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->dropUnique('sending_schools_municipality_key_unique');
        });
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->dropColumn('name_key');
        });
        Schema::table('sending_schools', function (Blueprint $t): void {
            $t->dropColumn('name_key');
        });
    }

    /** @param  list<string>  $scope  Spalten, innerhalb derer der Schlüssel eindeutig ist */
    private function fill(string $table, array $scope): void
    {
        $seen = [];
        foreach (DB::table($table)->orderBy('created_at')->orderBy('id')->get(['id', 'name', ...$scope]) as $row) {
            $key = NameKey::normalize((string) $row->name);
            $group = implode('|', array_map(fn (string $column): string => (string) $row->{$column}, $scope));
            if (isset($seen[$group][$key])) {
                $key = mb_substr($key, 0, 80).'#'.$row->id;
            }
            $seen[$group][$key] = true;
            DB::table($table)->where('id', $row->id)->update(['name_key' => $key]);
        }
    }
};
