<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Übertritt, wie ihn EduKSX-Ident kennt, und Zustand «wiedergeöffnet» (#510 Paket 2, KONZEPT-IDENT UT2, UT3, UT8, Auflagen 1507, 1509):
| - transition_scopes: je eröffnete Einschulung eine zufällige Kennung, Zustand und fortlaufende Nummer. «closed» ist endgültig. Der
|   Fremdschlüssel auf die Einschulung ist einfach mit SET NULL: Ein ausstehender Abschluss überlebt später das Löschen der Einschulung.
| - transition_scope_municipalities, transition_scope_classes: eigene zufällige Kennung je Gemeinde und Klasse in diesem Übertritt.
| - transition_rounds.reopened_at: gesetzt beim Wiederöffnen, bleibt auch nach dem erneuten Abschluss.
| - municipality_deliveries.ended_at: Freigabe der Gemeinde mit dem Abschluss beendet; nur eine neue Einladung gibt wieder frei.
| Bestehende Einschulungen erhalten keine Kennung (das macht ein Befehl beim Einschalten der Meldung). Freigaben in schon abgeschlossenen
| Einschulungen gelten als beendet. Additiv: Früherer Code kennt weder Tabellen noch Spalten.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_scopes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id')->nullable();
            $t->uuid('reference');
            $t->smallInteger('school_year_start');
            $t->string('state', 8)->default('open');
            $t->integer('sequence')->default(1);
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_scopes_org_id_unique');
            $t->unique('reference', 'transition_scopes_reference_unique');
            $t->unique('transition_round_id', 'transition_scopes_round_unique');
            $t->foreign('transition_round_id', 'transition_scopes_round_fk')->references('id')->on('transition_rounds')->nullOnDelete();
        });
        StrictSchema::harden('transition_scopes', [
            'transition_scopes_state_check' => '"state" in (\'open\', \'closed\')',
            'transition_scopes_closed_at_check' => '("state" = \'closed\') = ("closed_at" is not null)',
            'transition_scopes_sequence_check' => '"sequence" >= 1',
            'transition_scopes_year_check' => '"school_year_start" between 2000 and 2100',
        ]);
        foreach (['municipality' => ['transition_scope_municipalities', 'sending_municipalities', 'sending_municipality_id'],
            'class' => ['transition_scope_classes', 'transition_classes', 'transition_class_id']] as $kind => [$table, $parent, $column]) {
            Schema::create($table, function (Blueprint $t) use ($kind, $table, $parent, $column) {
                $t->uuid('id')->primary();
                $t->uuid('organization_id');
                $t->uuid('transition_scope_id');
                $t->uuid($column);
                if ($kind === 'class') {
                    // Gemeinde beim Vergeben der Kennung: Wechselt die Klasse die Gemeinde, entsteht eine neue
                    $t->uuid('sending_municipality_id');
                }
                $t->uuid('reference');
                $t->timestamps();
                $t->unique('reference', $table.'_reference_unique');
                $t->unique(['organization_id', 'transition_scope_id', $column], $table.'_scope_unique');
                $t->index(['organization_id', $column], $table.'_parent_index');
                $t->foreign(['organization_id', 'transition_scope_id'], $table.'_scope_fk')
                    ->references(['organization_id', 'id'])->on('transition_scopes')->cascadeOnDelete();
                $t->foreign(['organization_id', $column], $table.'_parent_fk')
                    ->references(['organization_id', 'id'])->on($parent)->cascadeOnDelete();
            });
            StrictSchema::harden($table, []);
        }
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->timestamp('reopened_at')->nullable();
        });
        StrictSchema::addColumns('municipality_deliveries', function (Blueprint $t): void {
            $t->timestamp('ended_at')->nullable();
        });
        DB::table('municipality_deliveries')
            ->whereIn('transition_round_id', DB::table('transition_rounds')->where('status', 'closed')->select('id'))
            ->update(['ended_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('municipality_deliveries', fn (Blueprint $t) => $t->dropColumn('ended_at'));
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('reopened_at'));
        Schema::dropIfExists('transition_scope_classes');
        Schema::dropIfExists('transition_scope_municipalities');
        Schema::dropIfExists('transition_scopes');
    }
};
