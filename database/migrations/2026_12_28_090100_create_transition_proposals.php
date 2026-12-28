<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zugänge abgebender Schulgemeinden über EduKSX-Ident (#510 Paket 6b, KONZEPT-IDENT UT6, UT9, UT14, UT16, IA13, Auflagen 1537–1546):
| - transition_claims: Codes, die Ident kennen kann, gespeichert vor dem Aufruf. Ein Code ohne Vorschlag und ohne Einladung ist dort zu löschen.
| - transition_lead_invitations, transition_lead_bindings: Einladung und Zugang der Leitung einer Gemeinde.
| - transition_assignment_proposals, transition_assignment_bindings: Vorschlag und Zugang einer Lehrperson für ihre Klasse.
| Die Verweise zeigen auf den gemeldeten Übertritt und auf die Lehrperson der Klasse, je mit CASCADE: Lösen, Wegfall, Gemeindewechsel und
| Abschluss setzt so auch die Datenbank durch. Kein Name, kein Freitext, kein Code; die Adresse der Leitung verschlüsselt.
| Additiv, ohne Datenübernahme. Zurück nur ohne Codes und ohne Zugänge.
*/
return new class extends Migration
{
    public function up(): void
    {
        // Ziel der Verweise: Klasse und Kennung müssen zusammenpassen
        Schema::table('transition_scope_classes', function (Blueprint $t) {
            $t->unique(['organization_id', 'transition_class_id', 'id'], 'transition_scope_classes_org_class_id_unique');
        });
        Schema::table('transition_scope_municipalities', function (Blueprint $t) {
            $t->unique(['organization_id', 'id'], 'transition_scope_municipalities_org_id_unique');
        });

        // seit dem ersten Vorschlag ändert nur noch die Sekundarschule Klassen, Zuordnung und Adressen, unabhängig vom Ausgang (Auflage 1537)
        StrictSchema::addColumns('transition_scope_municipalities', function (Blueprint $t): void {
            $t->timestamp('proposed_at')->nullable();
        });

        // letzter Abgleich der Zugänge mit Ident: Zeitpunkt, Ursache aus fester Liste, Anzahl nur dort bekannter
        StrictSchema::addColumns('transition_scopes', function (Blueprint $t): void {
            $t->timestamp('access_checked_at')->nullable();
            $t->string('access_error', 20)->nullable();
            $t->smallInteger('access_unknown')->default(0);
        });

        Schema::create('transition_claims', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_scope_id');
            $t->uuid('claim_id');
            $t->uuid('assignment_id')->nullable();
            $t->smallInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_claims_org_id_unique');
            $t->unique('claim_id', 'transition_claims_claim_unique');
            $t->index(['organization_id', 'transition_scope_id'], 'transition_claims_scope_index');
            $t->foreign(['organization_id', 'transition_scope_id'], 'transition_claims_scope_fk')
                ->references(['organization_id', 'id'])->on('transition_scopes')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_claims', ['transition_claims_attempts_check' => '"attempts" >= 0']);

        Schema::create('transition_lead_bindings', function (Blueprint $t) {
            $this->binding($t, 'transition_lead_bindings');
            $this->municipality($t, 'transition_lead_bindings');
        });
        StrictSchema::harden('transition_lead_bindings', []);

        Schema::create('transition_lead_invitations', function (Blueprint $t) {
            $this->request($t, 'transition_lead_invitations');
            $this->municipality($t, 'transition_lead_invitations');
            $t->text('email');
            $t->uuid('invited_by_id')->nullable();
            $t->index('invited_by_id', 'transition_lead_invitations_invited_by_index');
            $t->foreign('invited_by_id', 'transition_lead_invitations_invited_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('transition_lead_invitations', [
            'transition_lead_invitations_state_check' => '"state" in (\'pursued\', \'handed_over\')',
        ] + $this->requestChecks('transition_lead_invitations'));

        Schema::create('transition_assignment_proposals', function (Blueprint $t) {
            $this->request($t, 'transition_assignment_proposals');
            $this->teacher($t, 'transition_assignment_proposals');
            $t->uuid('transition_lead_binding_id');
            // schon entschieden, von der Leitung aber erneut vorgeschlagen: Sie sieht «offen» (UT14)
            $t->timestamp('proposed_again_at')->nullable();
            $t->index(['organization_id', 'transition_lead_binding_id'], 'transition_assignment_proposals_lead_index');
            $t->foreign(['organization_id', 'transition_lead_binding_id'], 'transition_assignment_proposals_lead_fk')
                ->references(['organization_id', 'id'])->on('transition_lead_bindings')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_assignment_proposals', [
            'transition_assignment_proposals_state_check' => '"state" in (\'new\', \'pursued\', \'handed_over\')',
            // neu heisst: Ident weiss nichts davon
            'transition_assignment_proposals_new_check' => '"state" <> \'new\' or ("transition_claim_id" is null and "codes_sent" = 0)',
        ] + $this->requestChecks('transition_assignment_proposals'));

        Schema::create('transition_assignment_bindings', function (Blueprint $t) {
            $this->binding($t, 'transition_assignment_bindings');
            $this->teacher($t, 'transition_assignment_bindings');
        });
        StrictSchema::harden('transition_assignment_bindings', []);
    }

    /** Gemeinsam für Einladung und Vorschlag: Zustand, Code, Prüfkennzeichen, Übergabe, Verfall. */
    private function request(Blueprint $t, string $table): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id');
        $t->string('state', 12);
        // leer auch zwischen altem und neuem Code (UT16)
        $t->uuid('transition_claim_id')->nullable();
        $t->smallInteger('codes_sent')->default(0);
        // letzte Mail mit Code übergeben; leer: noch unterwegs oder gescheitert
        $t->timestamp('mail_sent_at')->nullable();
        $t->uuid('verified_by_id')->nullable();
        $t->timestamp('verified_at')->nullable();
        $t->uuid('handover_nonce')->nullable();
        $t->timestamp('handover_ends_at')->nullable();
        $t->timestamp('expires_at');
        $t->timestamps();
        $t->unique(['organization_id', 'transition_claim_id'], $table.'_claim_unique');
        $t->unique('handover_nonce', $table.'_nonce_unique');
        $t->index('verified_by_id', $table.'_verified_by_index');
        $t->index('expires_at', $table.'_expires_index');
        $t->foreign('verified_by_id', $table.'_verified_by_fk')->references('id')->on('users')->nullOnDelete();
        // ohne CASCADE: Der Code überlebt den Vorschlag, bis Ident ihn gelöscht hat. Geprüft erst am Ende der Transaktion, damit das Löschen
        // eines Übertritts nicht von der Reihenfolge der Fremdschlüssel abhängt
        $t->foreign(['organization_id', 'transition_claim_id'], $table.'_claim_fk')->references(['organization_id', 'id'])->on('transition_claims')
            ->noActionOnDelete()->deferrable()->initiallyImmediate(false);
    }

    /** @return array<string, string> */
    private function requestChecks(string $table): array
    {
        return [
            $table.'_codes_check' => '"codes_sent" between 0 and 3',
            $table.'_handover_check' => '("state" = \'handed_over\') = ("handover_nonce" is not null) and ("state" = \'handed_over\') = ("handover_ends_at" is not null)',
            $table.'_handover_claim_check' => '"state" <> \'handed_over\' or "transition_claim_id" is not null',
            $table.'_verified_check' => '"verified_by_id" is null or "verified_at" is not null',
        ];
    }

    private function binding(Blueprint $t, string $table): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id');
        $t->uuid('assignment_id');
        // ab der ersten Anmeldung; ohne das Konto liesse sich die Bindung neu belegen, darum CASCADE
        $t->uuid('user_id')->nullable();
        $t->date('ends_on');
        // nach dem Zurückspielen einer Sicherung gesperrt, bis die Schulverwaltung sie einzeln bestätigt (Auflage 1516)
        $t->timestamp('held_at')->nullable();
        $t->timestamps();
        $t->unique(['organization_id', 'id'], $table.'_org_id_unique');
        $t->unique('assignment_id', $table.'_assignment_unique');
        $t->index(['organization_id', 'user_id'], $table.'_user_index');
        $t->foreign(['organization_id', 'user_id'], $table.'_user_fk')->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
    }

    private function municipality(Blueprint $t, string $table): void
    {
        $t->uuid('transition_scope_municipality_id');
        $t->index(['organization_id', 'transition_scope_municipality_id'], $table.'_municipality_index');
        $t->foreign(['organization_id', 'transition_scope_municipality_id'], $table.'_municipality_fk')
            ->references(['organization_id', 'id'])->on('transition_scope_municipalities')->cascadeOnDelete();
    }

    private function teacher(Blueprint $t, string $table): void
    {
        $t->uuid('transition_scope_class_id');
        $t->uuid('transition_class_id');
        $t->uuid('transition_teacher_id');
        $t->unique(['organization_id', 'transition_class_id', 'transition_teacher_id'], $table.'_teacher_unique');
        $t->index(['organization_id', 'transition_class_id', 'transition_scope_class_id'], $table.'_class_index');
        $t->foreign(['organization_id', 'transition_class_id', 'transition_teacher_id'], $table.'_teacher_fk')
            ->references(['organization_id', 'transition_class_id', 'transition_teacher_id'])->on('transition_class_teachers')->cascadeOnDelete();
        $t->foreign(['organization_id', 'transition_class_id', 'transition_scope_class_id'], $table.'_class_fk')
            ->references(['organization_id', 'transition_class_id', 'id'])->on('transition_scope_classes')->cascadeOnDelete();
    }

    public function down(): void
    {
        if (DB::table('transition_claims')->exists() || DB::table('transition_lead_bindings')->exists() || DB::table('transition_assignment_bindings')->exists()) {
            throw new RuntimeException('EduKSX-Ident kann noch Codes oder Zuweisungen kennen; zuerst dort beenden.');
        }
        foreach (['transition_assignment_bindings', 'transition_assignment_proposals', 'transition_lead_invitations', 'transition_lead_bindings', 'transition_claims'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('transition_scopes', fn (Blueprint $t) => $t->dropColumn(['access_checked_at', 'access_error', 'access_unknown']));
        Schema::table('transition_scope_municipalities', function (Blueprint $t): void {
            $t->dropUnique('transition_scope_municipalities_org_id_unique');
            $t->dropColumn('proposed_at');
        });
        Schema::table('transition_scope_classes', fn (Blueprint $t) => $t->dropUnique('transition_scope_classes_org_class_id_unique'));
    }
};
