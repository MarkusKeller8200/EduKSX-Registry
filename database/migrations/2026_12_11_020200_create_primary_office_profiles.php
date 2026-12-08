<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Personen der Schulverwaltung einer Primarschulgemeinde (#159 Teil A): Profil 1:1 zu einem Konto primary_office bzw.
| primary_office_admin. Vorname/Name (users.name = «Vorname Name», synchron), Funktion, «Ansprechperson für», Telefon
| direkt und Notiz (≤ 200, keine Angaben zu Kindern, Gesundheit oder Beurteilungen; Auflage 431). confirmed_at leer =
| «wartet auf Bestätigung» durch die Schulverwaltung Sek (Konto gesperrt, Löschung nach 30 Tagen, Auflage 436).
| Konto als zusammengesetzter Fremdschlüssel mit cascade (wie role_requests_target_fk), erfassende bzw. bestätigende
| Person als einfacher Fremdschlüssel mit SET NULL. Bestehende Konten der Primar-Verwaltung erhalten ein Profil mit
| confirmed_at = created_at (sie wurden von der Sek eingeladen).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('primary_office_profiles', function (Blueprint $t) {
            $t->uuid('user_id')->primary();
            $t->uuid('organization_id');
            $t->string('given_name', 60)->nullable();
            $t->string('family_name', 60)->nullable();
            $t->string('function_title', 80)->nullable();
            $t->string('contact_for', 200)->nullable();
            $t->string('phone_direct', 40)->nullable();
            $t->string('note', 200)->nullable();
            $t->uuid('requested_by_id')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->uuid('confirmed_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'user_id'], 'primary_office_profiles_org_user_unique');
            $t->index('requested_by_id', 'primary_office_profiles_requested_by_index');
            $t->index('confirmed_by_id', 'primary_office_profiles_confirmed_by_index');
            $t->index(['organization_id', 'confirmed_at'], 'primary_office_profiles_confirmed_index');
            $t->foreign(['organization_id', 'user_id'], 'primary_office_profiles_user_fk')
                ->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
            $t->foreign('requested_by_id', 'primary_office_profiles_requested_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('confirmed_by_id', 'primary_office_profiles_confirmed_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('primary_office_profiles', [
            'primary_office_profiles_given_name_check' => '"given_name" is null or length("given_name") between 1 and 60',
            'primary_office_profiles_family_name_check' => '"family_name" is null or length("family_name") between 1 and 60',
            // users.name «Vorname Name» höchstens 120 Zeichen
            'primary_office_profiles_name_length_check' => 'coalesce(length("given_name"), 0) + coalesce(length("family_name"), 0) <= 119',
            'primary_office_profiles_function_check' => '"function_title" is null or length("function_title") between 1 and 80',
            'primary_office_profiles_contact_for_check' => '"contact_for" is null or length("contact_for") between 1 and 200',
            'primary_office_profiles_phone_check' => '"phone_direct" is null or length("phone_direct") between 3 and 40',
            'primary_office_profiles_note_check' => '"note" is null or length("note") between 1 and 200',
            'primary_office_profiles_confirmed_check' => '"confirmed_by_id" is null or "confirmed_at" is not null',
            'primary_office_profiles_lock_check' => '"lock_version" >= 0',
        ]);

        // bestehende Konten: von der Sek eingeladen, also bestätigt
        $now = now();
        DB::table('users')->whereIn('role', ['primary_office', 'primary_office_admin'])->orderBy('id')
            ->get(['id', 'organization_id', 'created_at'])
            ->each(function (object $user) use ($now): void {
                DB::table('primary_office_profiles')->insert([
                    'user_id' => $user->id,
                    'organization_id' => $user->organization_id,
                    'confirmed_at' => $user->created_at ?? $now,
                    'lock_version' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('primary_office_profiles');
    }
};
