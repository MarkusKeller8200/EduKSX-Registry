<?php

namespace Tests\Feature;

use App\Models\TransitionRound;
use App\Models\User;
use EduKSX\Core\Access\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Rechte der Verwaltung (config/eduksx.php access, KONZEPT-ROLLEN): geprüft wird das Recht, nicht die Rolle.
 */
final class AccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function roundData(int $year = 2027): array
    {
        return [
            'school_year_start' => $year,
            'submission_due_on' => $year.'-03-31',
            'links_valid_until_on' => $year.'-06-15',
        ];
    }

    public function test_reader_darf_lesen_aber_nicht_schreiben(): void
    {
        $round = TransitionRound::factory()->create();
        $this->signIn('reader');

        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertOk();
        $this->post('/verwaltung/einschulungen', $this->roundData())->assertForbidden();
        $this->put('/verwaltung/einschulungen/'.$round->id, $this->roundData($round->school_year_start) + ['status' => 'open'])->assertForbidden();
        $this->get('/verwaltung/einschulungen/'.$round->id.'/import')->assertForbidden();
        $this->assertSame(1, TransitionRound::query()->count());
    }

    public function test_rechte_werden_an_die_oberflaeche_gegeben(): void
    {
        $this->signIn('reader');

        // Rechte enthalten Punkte im Namen: als Ganzes prüfen statt mit der Punkt-Schreibweise von Inertia
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['transition_rounds.read'] ?? null) === true
                && ($can['transition_rounds.write'] ?? null) === false
                && ($can['placement_decisions.read_sensitive'] ?? null) === false));
    }

    public function test_editor_darf_anlegen_aber_nicht_abschliessen(): void
    {
        $this->signIn('editor');

        $this->post('/verwaltung/einschulungen', $this->roundData())->assertRedirect();
        $round = TransitionRound::query()->firstOrFail();

        foreach (['eroeffnen', 'abschliessen', 'wieder-oeffnen'] as $action) {
            $this->post('/verwaltung/einschulungen/'.$round->id.'/'.$action, ['confirm' => true, 'lock_version' => $round->lock_version])->assertForbidden();
        }
        // «Bearbeiten» ändert den Status nie (#510)
        $this->put('/verwaltung/einschulungen/'.$round->id, $this->roundData() + ['status' => 'open', 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame('draft', $round->refresh()->status->value);
    }

    public function test_admin_darf_abschliessen(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('admin');

        // Abschliessen nur über die eigene Aktion (H2, #21), nicht über «Bearbeiten»
        $this->put('/verwaltung/einschulungen/'.$round->id, $this->roundData() + ['status' => 'closed', 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors();
        $round->refresh();
        $this->assertSame('draft', $round->status->value);
        // nur eine eröffnete Einschulung lässt sich abschliessen (#571)
        $round->forceFill(['status' => 'open'])->save();
        $this->post('/verwaltung/einschulungen/'.$round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $round->lock_version])
            ->assertRedirect('/verwaltung/einschulungen/'.$round->id);
        $round->refresh();
        $this->assertSame('closed', $round->status->value);
        $this->assertNotNull($round->closed_at);
    }

    public function test_besonders_schuetzenswert_nur_admin(): void
    {
        $roles = Abilities::roles();

        $this->assertNotContains('placement_decisions.read_sensitive', $roles['reader']);
        $this->assertNotContains('placement_decisions.read_sensitive', $roles['editor']);
        $this->assertContains('placement_decisions.read_sensitive', $roles['admin']);
        $this->assertContains('invitations.write', $roles['editor']);

        // U15: admin ohne K3/K4; K3 nur Sekretariat (Entscheid #27, 2026-12-06), K4 Schulleitung und SHP
        foreach (['reader', 'editor', 'admin', 'school_head', 'special_needs'] as $role) {
            $this->assertNotContains('transition_students.read_ahv_sensitive', $roles[$role], $role);
        }
        $this->assertContains('transition_students.read_ahv_sensitive', $roles['secretariat']);
        $this->assertNotContains('transition_students.read_special_needs', $roles['secretariat']);
        $this->assertNotContains('placement_decisions.read_sensitive', $roles['secretariat']);
        $this->assertContains('placement_decisions.read_form_sensitive', $roles['secretariat']);
        $this->assertNotContains('placement_decisions.read_form_sensitive', $roles['editor']);
        $this->assertContains('imports.write', $roles['secretariat']);
        $this->assertNotContains('transition_students.read_special_needs', $roles['admin']);
        $this->assertNotContains('transition_students.read_special_needs', $roles['reader']);
        $this->assertNotContains('transition_students.read_special_needs', $roles['editor']);
        $this->assertContains('transition_students.read_special_needs', $roles['school_head']);
        $this->assertContains('transition_students.read_special_needs', $roles['special_needs']);
        $this->assertNotContains('transition_rounds.write', $roles['special_needs']);
        $this->assertNotContains('transition_students.read_personal', $roles['reader']);

        $editor = $this->signIn('editor');
        $this->assertFalse(Gate::forUser($editor)->allows('placement_decisions.read_sensitive'));
        $this->assertTrue(Gate::forUser($editor)->allows('imports.write'));
    }

    public function test_klasseneinteilung_nur_admin_und_schulleitung_und_immer_mit_zuteilung(): void
    {
        // #31, Entscheid F2, Auflage 520: nur admin und school_head; wer einteilt, liest die Zuteilung (Auflage 521)
        $roles = Abilities::roles();
        $with = array_keys(array_filter($roles, fn (array $abilities): bool => in_array('class_assignments.write', $abilities, true)));
        sort($with);
        $this->assertSame(['admin', 'school_head'], $with);
        foreach ($with as $role) {
            $this->assertContains('placement_decisions.read_sensitive', $roles[$role], $role);
        }
        $this->assertNotContains('class_assignments.write', $roles['secretariat']);
        // Schulhäuser und Schulleitungen pflegt nie eine Schulleitung (#439, H3)
        $this->assertSame(['admin'], array_keys(array_filter($roles, fn (array $abilities): bool => in_array('class_assignments.manage_houses', $abilities, true))));
    }

    public function test_auskunft_nur_in_der_zusatzrolle(): void
    {
        // #23, Auflage 949: subject_access.export ist nicht Teil von admin, sondern eine eigene Rolle je Person
        $roles = Abilities::roles();
        $with = array_keys(array_filter($roles, fn (array $abilities): bool => in_array('subject_access.export', $abilities, true)));
        $this->assertSame(['subject_access'], $with);
        $this->assertSame(['subject_access.export'], $roles['subject_access']);
        $this->assertNotContains('subject_access', User::STAFF_ROLES);
    }

    public function test_steckbrief_nennt_rollen_und_rechte(): void
    {
        $this->get('/.well-known/eduksx-module.json')
            ->assertOk()
            ->assertJsonPath('roles', ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat', 'primary_office', 'primary_office_admin', 'subject_access'])
            ->assertJsonFragment(['name' => 'placement_decisions.read_sensitive', 'scope_action' => 'read', 'sensitive' => true]);
    }
}
