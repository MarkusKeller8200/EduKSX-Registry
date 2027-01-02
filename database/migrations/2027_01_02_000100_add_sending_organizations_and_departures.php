<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Organisation der abgebenden Gemeinde in EduKSX-Ident, Austritt und Frist ohne Bindung (#1045, KONZEPT-IDENT UT12, UT17, IA17):
| - sending_municipalities.ident_organization_id: nur die gewählte Kennung, nie Name oder Liste.
| - anchored: mit dieser Organisation übergeben; ohne gilt ein Zugang höchstens 90 Tage. renewal_reminded_at: Erinnerung vor dem Ende, einmal.
| - transition_teachers.departed_at: Austritt gemeldet, ohne Grund und meldende Person.
| - transition_claims.end_assignment: nach dem Löschen des Codes auch eine Zuweisung beenden, die inzwischen daraus entstand.
| Additiv; was besteht, gilt als ohne Organisation übergeben.
*/
return new class extends Migration
{
    private const ANCHORED = ['transition_lead_invitations', 'transition_assignment_proposals', 'transition_lead_bindings', 'transition_assignment_bindings'];

    private const BINDINGS = ['transition_lead_bindings', 'transition_assignment_bindings'];

    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->uuid('ident_organization_id')->nullable();
        });
        StrictSchema::addColumns('transition_teachers', function (Blueprint $t): void {
            $t->timestamp('departed_at')->nullable();
        });
        StrictSchema::addColumns('transition_claims', function (Blueprint $t): void {
            $t->boolean('end_assignment')->default(false);
        });
        foreach (self::ANCHORED as $table) {
            StrictSchema::addColumns($table, function (Blueprint $t): void {
                $t->boolean('anchored')->default(false);
            });
        }
        foreach (self::BINDINGS as $table) {
            StrictSchema::addColumns($table, function (Blueprint $t): void {
                $t->timestamp('renewal_reminded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (DB::table('transition_teachers')->whereNotNull('departed_at')->exists() || DB::table('transition_claims')->where('end_assignment', true)->exists()) {
            throw new RuntimeException('Es sind Austritte gemeldet; ohne sie liesse sich wieder ein Zugang vergeben.');
        }
        foreach (self::BINDINGS as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('renewal_reminded_at'));
        }
        foreach (self::ANCHORED as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('anchored'));
        }
        Schema::table('transition_claims', fn (Blueprint $t) => $t->dropColumn('end_assignment'));
        Schema::table('transition_teachers', fn (Blueprint $t) => $t->dropColumn('departed_at'));
        Schema::table('sending_municipalities', fn (Blueprint $t) => $t->dropColumn('ident_organization_id'));
    }
};
