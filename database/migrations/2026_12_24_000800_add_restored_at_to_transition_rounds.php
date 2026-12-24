<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sperre nach dem Zurückspielen einer Sicherung (#510, Auflage 1516): Zeitpunkt, seit dem die Zugänge zur offenen Einschulung gesperrt sind,
| bis die Schulverwaltung den Stand bestätigt, und Stand der Sicherung, soweit bekannt.
| Additiv: Ein früherer Code kennt die Spalte nicht und lässt sie stehen; die Sperre wirkt dann nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->timestamp('restored_at')->nullable();
            $t->timestamp('restored_backup_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn(['restored_at', 'restored_backup_at']));
    }
};
