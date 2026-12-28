<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Geplantes Datum des Standortgesprächs (#744, Entscheid E5 = U103): nur das Datum, ohne Zeit, Ort und Beteiligte, und der
| Zeitpunkt der Freigabe für den Elternzugang. Additiv und nullable. Mit dem Datum des durchgeführten Gesprächs
| (preliminary_talk_on) wird beides leer.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->date('preliminary_talk_planned_on')->nullable();
            $t->timestamp('preliminary_talk_shared_at')->nullable();
        }, [
            'preliminary_talk_shared_at' => ['transition_forms_talk_shared_check', '"preliminary_talk_shared_at" is null or "preliminary_talk_planned_on" is not null'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn('preliminary_talk_shared_at'));
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn('preliminary_talk_planned_on'));
    }
};
