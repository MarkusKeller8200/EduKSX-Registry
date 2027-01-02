<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Übergang für Core 0.21.0 unter PostgreSQL: Der Core vergleicht `role_requests.target_user_id` mit `lower(…)` und rechnet
 * mit einer Textspalte. Hier ist die Spalte eine UUID mit Fremdschlüssel, und PostgreSQL kennt `lower(uuid)` nicht; jede
 * Kontoverwaltung bräche ab. Die Funktion gibt die UUID als Text zurück (PostgreSQL schreibt sie immer klein).
 * Entfällt, sobald der Core die Spalte selbst umwandelt (EduKSX-Core #696). SQLite braucht sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("create or replace function lower(uuid) returns text language sql immutable strict parallel safe as 'select \$1::text'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('drop function if exists lower(uuid)');
        }
    }
};
