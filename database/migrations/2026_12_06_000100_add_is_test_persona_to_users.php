<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Testmodus (KONZEPT-ADMIN AD23, nur dev; Auflage 108): Merkmal für erfundene Testpersonen. Gesetzt nur von
| App\Testing\TestMode beim Anlegen der Testpersonen, nie über die Oberfläche. Additiv, Vorgabe false; in Produktion
| bleibt die Spalte leer (false). CHECK: eine Testperson hat immer eine Adresse der reservierten Domain.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->boolean('is_test_persona')->default(false);
        }, [
            'is_test_persona' => ['users_test_persona_check', 'not "is_test_persona" or "email" like \'%@testpersonen.registry.example\''],
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t): void {
            $t->dropColumn('is_test_persona');
        });
    }
};
