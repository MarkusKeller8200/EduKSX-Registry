<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Verantwortliche Personen einer Einschulung (#571): Verweis auf ein Konto der Verwaltung Sek, dazu freiwillig Funktion
| und geschäftliches Telefon (Kontakt in Briefen, #579). Name und E-Mail bleiben beim Konto. mail_test_simulated_at:
| simulierte Testmail, zählt nur bei APP_ENV local, staging, testing und in der Demo, in production nie. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            foreach (['administration', 'technology'] as $role) {
                $t->uuid($role.'_contact_id')->nullable();
                $t->string($role.'_contact_function', 80)->nullable();
                $t->string($role.'_contact_phone', 40)->nullable();
                $t->index($role.'_contact_id', 'transition_rounds_'.$role.'_contact_index');
            }
            $t->timestamp('mail_test_simulated_at')->nullable();
        }, [], [
            'administration_contact_id' => ['users', 'set null'],
            'technology_contact_id' => ['users', 'set null'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropIndex('transition_rounds_administration_contact_index');
            $t->dropIndex('transition_rounds_technology_contact_index');
        });
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn([
                'administration_contact_id', 'administration_contact_function', 'administration_contact_phone',
                'technology_contact_id', 'technology_contact_function', 'technology_contact_phone', 'mail_test_simulated_at',
            ]);
        });
    }
};
