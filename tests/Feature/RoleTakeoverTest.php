<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\RoleModel;
use App\Mail\AssignmentMail;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\RoleMappings;
use EduKSX\Core\Access\RoleProposals;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/**
 * Zuweisungen vor dem Umschalten vorbereiten (#322, Paket 4b Teil 1): Rechte freigeben, bisherige Rollen als Vorschläge
 * übernehmen, Funktionen vergeben. Nur erfundene Konten.
 */
final class RoleTakeoverTest extends TestCase
{
    use RefreshDatabase;
    use RoleModelFixtures;

    private const PROPOSALS = '/verwaltung/rechte/vorschlaege';

    private const ASSIGNMENTS = '/verwaltung/rechte/zuweisungen';

    private const RELEASE = '/verwaltung/rechte-freigabe';

    private User $granter;

    private User $president;

    private User $owner;

    /** Stand wie auf einer Installation, die den Halt schon eingerichtet hat: Stand des heutigen Manifests festgehalten. */
    private function prepare(bool $released = true): void
    {
        Mail::fake();
        ManifestReleases::baseline(Organization::id());
        $this->stage(RoleModel::PREPARE);
        [$this->granter, $this->president, $this->owner] = User::factory()->count(3)->role('reader')->withTwoFactor()->create()->all();
        foreach ([[$this->granter, 'org_admin'], [$this->president, 'board.president'], [$this->owner, 'governance.data_owner']] as [$user, $function]) {
            $this->assign($user, $function);
            DB::table('access_assignments')->where('subject', $user->id)->update(['valid_from' => now()->subMonth(), 'created_at' => now()->subMonth()]);
        }
        if ($released) {
            ManifestReleases::approve(ManifestReleases::release(Organization::id(), $this->owner->id), $this->president->id);
            $this->assertSame([], AccessFunctions::pending());
        }
    }

    private function as(User $user): self
    {
        $this->flushSession();
        $this->login($user);

        return $this;
    }

    /** @param array<string, string> $more */
    private function grant(User $by, User $to, string $function, array $more = []): TestResponse
    {
        return $this->as($by)->post(self::ASSIGNMENTS, $more + ['konto' => $to->id, 'rolle' => $function, 'bereich_typ' => 'organization',
            'gueltig_ab' => now('UTC')->toDateString(), 'grundlage' => 'SP-2026-7']);
    }

    private function state(User $user, string $function): ?string
    {
        $id = DB::table('access_assignments')->where('subject', $user->id)->where('function_role', $function)->orderByDesc('created_at')->value('id');

        return is_string($id) ? Assignments::state($id) : null;
    }

    private function primary(string $role = 'primary_office'): User
    {
        return User::factory()->withTwoFactor()->create(['role' => $role, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id]);
    }

    public function test_ohne_vorbereitung_bleiben_seiten_und_befehl_zu(): void
    {
        ManifestReleases::baseline(Organization::id());
        $user = User::factory()->role('admin')->withTwoFactor()->create();
        $this->assign($user, 'org_admin');
        foreach ([self::PROPOSALS, '/verwaltung/rechte/zuordnung', self::RELEASE] as $page) {
            $this->as($user)->get($page)->assertNotFound();
        }
        $this->as($user)->get(self::ASSIGNMENTS)->assertOk()->assertDontSee('administration.pupils')->assertDontSee('Vorschläge');
        $this->assertSame(1, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => 'SP-2026-7', '--kuerzel' => 'ab1']));
        $this->assertSame(0, DB::table(RoleProposals::TABLE)->count());
    }

    public function test_geschlossene_seiten_des_core_bleiben_zu(): void
    {
        $this->prepare();
        foreach (['protokoll', 'inspektor', 'rollen', 'plattform', ''] as $page) {
            $this->as($this->granter)->get('/verwaltung/rechte/'.$page)->assertNotFound();
        }
    }

    public function test_rechte_freigeben_zu_zweit(): void
    {
        $this->prepare(released: false);
        $this->as($this->granter)->get(self::RELEASE)->assertOk()->assertSee('Auflage 1424')->assertDontSee('Freigabe beantragen');
        $this->as($this->granter)->post(self::RELEASE)->assertForbidden();
        // ohne Freigabe keine Funktion der Registry: Der Core wüsste nicht, dass sie heikel ist
        $this->grant($this->granter, User::factory()->create(), 'administration.pupils')->assertSessionHasErrors('schritt');
        $this->assertSame(0, DB::table('access_assignments')->where('function_role', 'administration.pupils')->count());

        $this->as($this->owner)->get(self::RELEASE)->assertOk()->assertSee('Freigabe beantragen')->assertSee('Fachbereich Lernende')->assertSee('AHV-Nummer lesen (K3) (besonders schützenswert)');
        $this->as($this->owner)->post(self::RELEASE)->assertSessionHasNoErrors();
        $id = (string) DB::table('access_manifest_releases')->where('state', 'requested')->value('id');
        $this->as($this->owner)->post(self::RELEASE."/$id/bestaetigen")->assertSessionHasErrors('schritt');
        $this->assertNotSame([], AccessFunctions::pending());
        $this->as($this->president)->get(self::RELEASE)->assertOk()->assertSee('Freigabe bestätigen');
        $this->as($this->president)->post(self::RELEASE."/$id/bestaetigen")->assertSessionHasNoErrors();
        $this->assertSame([], AccessFunctions::pending());
        $this->as($this->owner)->get(self::RELEASE)->assertOk()->assertSee('es wartet nichts');
    }

    public function test_freigabe_gilt_nur_fuer_den_gezeigten_stand(): void
    {
        $this->prepare(released: false);
        $id = ManifestReleases::release(Organization::id(), $this->owner->id);
        config(['eduksx.access.roles.reader' => [...config('eduksx.access.roles.reader'), 'transition_students.read_personal']]);
        $this->as($this->president)->get(self::RELEASE)->assertOk()->assertSee('seither geändert')->assertDontSee('Freigabe bestätigen');
        $this->as($this->president)->post(self::RELEASE."/$id/bestaetigen")->assertSessionHasErrors('schritt');
        $this->assertSame(ManifestReleases::REQUESTED, ManifestReleases::state(Organization::id(), $id));
    }

    public function test_keine_freigabe_in_produktion_mit_offenen_auflagen(): void
    {
        $this->prepare(released: false);
        config(['eduksx.access_state.local_production' => true]);
        try {
            foreach (['production', 'prod'] as $name) {   // auch eine falsch benannte Produktion
                $this->app['env'] = $name;
                $this->as($this->owner)->withoutMiddleware(PreventRequestForgery::class)->post(self::RELEASE)->assertSessionHasErrors('schritt');
            }
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(0, DB::table('access_manifest_releases')->where('state', 'requested')->count());
    }

    public function test_vorschlaege_aus_den_bisherigen_rollen(): void
    {
        $this->prepare();
        $admin = User::factory()->role('admin')->create();
        $office = User::factory()->role('secretariat')->create();
        $office->forceFill(['subject_access_at' => now()])->save();
        $editor = User::factory()->role('editor')->create(['name' => 'Erfundene Person']);
        $special = User::factory()->role('special_needs')->create();
        User::factory()->role('editor')->create(['disabled_at' => now()]);
        $primary = $this->primary();

        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => 'SP-2026-7', '--kuerzel' => 'ab1', '--probe' => true]));
        $this->assertSame(0, DB::table(RoleProposals::TABLE)->count());
        $this->assertSame(0, Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => 'SP-2026-7', '--kuerzel' => 'ab1']));
        $of = fn (User $user): array => DB::table(RoleProposals::TABLE)->where('subject', $user->id)->pluck('role')->sort()->values()->all();
        $this->assertSame(['administration.pupils_head', 'ict.system_admin', 'org_admin'], $of($admin));
        $this->assertSame(['administration.pupils', 'governance.subject_access'], $of($office));
        $this->assertSame(['administration.clerk'], $of($editor));
        $this->assertSame([], $of($special), 'die Schule wählt die Funktion je Person');
        $this->assertSame(['transition.administration'], $of($primary));
        $this->assertSame(7, DB::table(RoleProposals::TABLE)->count(), 'gesperrte Konten und «Lesen» ohne Vorschlag');
        $this->assertSame(0, DB::table('access_assignments')->where('subject', $admin->id)->count(), 'nichts gilt von selbst');

        $this->as($this->granter)->get(self::PROPOSALS)->assertOk()->assertSee('Erfundene Person')->assertSee('Schulverwaltung allgemein')->assertSee('Administration (Technik)');
        $this->as($this->president)->get(self::PROPOSALS)->assertForbidden();
    }

    public function test_vorschlag_bestaetigen_heikles_nur_zu_zweit(): void
    {
        $this->prepare();
        $office = User::factory()->role('secretariat')->create();
        $editor = User::factory()->role('editor')->create();
        Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => 'SP-2026-7', '--kuerzel' => 'ab1']);
        $decide = fn (User $target, array $data) => $this->as($this->granter)->post(self::PROPOSALS.'/'.DB::table(RoleProposals::TABLE)->where('subject', $target->id)->value('id').'/bestaetigen', $data);

        $decide($editor, ['bereich_typ' => 'organization'])->assertRedirect(self::PROPOSALS)->assertSessionHasNoErrors();
        $this->assertSame(Assignments::ACTIVE, $this->state($editor, 'administration.clerk'));
        Mail::assertNotQueued(AssignmentMail::class);

        $decide($office, ['bereich_typ' => 'organization'])->assertSessionHasErrors('schritt');   // ohne Grundlage
        $decide($office, ['bereich_typ' => 'school', 'bereich_wert' => 'x', 'grundlage' => 'SP-2026-7'])->assertSessionHasErrors('schritt');
        $decide($office, ['bereich_typ' => 'organization', 'grundlage' => 'SP-2026-7'])->assertSessionHasNoErrors();
        $this->assertSame(Assignments::REQUESTED, $this->state($office, 'administration.pupils'));
        Mail::assertQueued(AssignmentMail::class, fn (AssignmentMail $mail): bool => $mail->kind === 'requested' && $mail->hasTo($office->email) && $mail->validFrom === null);

        $id = DB::table('access_assignments')->where('subject', $office->id)->value('id');
        $this->as($this->president)->get(self::ASSIGNMENTS)->assertOk()->assertSee($office->name);
        $this->as($this->president)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id))->assertSessionHasNoErrors();
        $this->assertSame(Assignments::ACTIVE, $this->state($office, 'administration.pupils'));
        Mail::assertQueued(AssignmentMail::class, fn (AssignmentMail $mail): bool => $mail->kind === 'granted' && $mail->hasTo($office->email));
        $this->assertTrue($office->refresh()->isProtectedAccount());
        $this->assertFalse($editor->refresh()->isProtectedAccount());
        $this->assertFalse(RoleModel::active(), 'es gelten weiter die bisherigen Rollen');
    }

    /** Auflage 1328: Wer erst seit kurzem genehmigen darf oder von der beantragenden Person angelegt wurde, genehmigt nicht. */
    public function test_unabhaengige_zweite_person(): void
    {
        $this->prepare();
        $target = User::factory()->role('secretariat')->create();
        $this->grant($this->granter, $target, 'administration.pupils')->assertSessionHasNoErrors();
        $id = DB::table('access_assignments')->where('subject', $target->id)->value('id');
        $approve = fn (User $by) => $this->as($by)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id));

        $recent = User::factory()->role('reader')->withTwoFactor()->create();
        $this->assign($recent, 'board.president');
        $approve($recent)->assertSessionHasErrors('schritt');

        $this->president->forceFill(['created_by_id' => $this->granter->id])->save();
        $approve($this->president)->assertSessionHasErrors('schritt');
        $this->president->forceFill(['created_by_id' => null])->save();
        // eben entsperrte Zuweisung: Die Frist beginnt neu (EduKSX-Architektur MX22)
        DB::table('access_assignments')->where('subject', $this->president->id)->update(['resumed_at' => now()->utc()->subDays(3)->toDateTimeString()]);
        $approve($this->president)->assertSessionHasErrors(['schritt' => 'Wer erst seit weniger als 7 Tagen genehmigen darf, bestätigt noch keine Anträge.']);
        DB::table('access_assignments')->where('subject', $this->president->id)->update(['resumed_at' => null]);

        // zurück auf «aus»: Anträge aus der Vorbereitung lassen sich nicht an diesen Regeln vorbei genehmigen
        $this->stage(RoleModel::OFF);
        $approve($recent)->assertSessionHasErrors('schritt');
        $admin = User::factory()->role('reader')->withTwoFactor()->create();
        $this->stage(RoleModel::PREPARE);
        $this->grant($this->granter, $admin, 'org_admin')->assertSessionHasNoErrors();
        $this->stage(RoleModel::OFF);
        $request = DB::table('access_assignments')->where('subject', $admin->id)->value('id');
        $this->as($recent)->post(self::ASSIGNMENTS."/$request/genehmigen", $this->entryState($request))->assertSessionHasErrors('schritt');
        $this->assertSame(Assignments::REQUESTED, $this->state($admin, 'org_admin'));
        $this->stage(RoleModel::PREPARE);

        $this->granter->forceFill(['disabled_at' => now()])->save();
        $approve($this->president)->assertSessionHasErrors('schritt');
        $this->assertSame(Assignments::REQUESTED, $this->state($target, 'administration.pupils'));
    }

    /** Auflage 1325: vor der Freigabe wüsste der Core nicht, dass die Funktion eine zweite Person braucht. */
    public function test_vor_der_freigabe_nur_wer_freigibt(): void
    {
        $this->prepare(released: false);
        [$admin, $owner] = User::factory()->count(2)->role('reader')->withTwoFactor()->create()->all();
        $this->grant($this->granter, $admin, 'org_admin')->assertSessionHasErrors('schritt');
        $this->assertNull($this->state($admin, 'org_admin'));
        $this->grant($this->granter, $owner, 'governance.data_owner')->assertSessionHasNoErrors();
        $this->assertSame(Assignments::ACTIVE, $this->state($owner, 'governance.data_owner'));
        Mail::assertQueued(AssignmentMail::class, fn (AssignmentMail $mail): bool => $mail->kind === 'granted' && $mail->hasTo($owner->email) && $mail->validFrom === '');
        $this->as($owner)->post(self::RELEASE)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('access_manifest_releases')->where('state', 'requested')->count());
    }

    /** Auflage 1367: Die Einrichtung gibt nie das neue Manifest ohne zweite Person frei. */
    public function test_erster_stand_nur_mit_dem_heutigen_manifest(): void
    {
        $this->stage(RoleModel::PREPARE);
        $user = User::factory()->role('reader')->create();
        $this->assertSame(1, Artisan::call('registry:halt-einrichten', ['kennung' => $user->id, '--auftrag' => 'SP-2026-1', '--kuerzel' => 'ab1']));
        foreach (['eduksx:erster-admin' => ['organisation' => Organization::id(), 'konto' => $user->id], 'eduksx:manifest-freigeben' => ['organisation' => Organization::id()]] as $command => $arguments) {
            try {
                Event::dispatch(new CommandStarting($command, new ArrayInput($arguments), new NullOutput));
                $this->fail($command);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('REGISTRY_ACCESS_CORE=aus', $e->getMessage());
            }
        }
        $this->assertFalse(ManifestReleases::installed(Organization::id()));
    }

    public function test_veralteter_vorschlag_laesst_sich_nur_ablehnen(): void
    {
        $this->prepare();
        $user = User::factory()->role('secretariat')->create();
        Artisan::call('eduksx:rollen-uebernehmen', ['--auftrag' => 'SP-2026-7', '--kuerzel' => 'ab1']);
        $user->forceFill(['role' => 'reader'])->save();
        $id = DB::table(RoleProposals::TABLE)->where('subject', $user->id)->value('id');
        $this->as($this->granter)->post(self::PROPOSALS."/$id/bestaetigen", ['bereich_typ' => 'organization', 'grundlage' => 'SP-2026-7'])->assertSessionHasErrors('schritt');
        $this->assertNull($this->state($user, 'administration.pupils'));
        $this->as($this->granter)->post(self::PROPOSALS."/$id/ablehnen")->assertSessionHasNoErrors();
    }

    /** Auflage 1364: Vor der Freigabe sähe der Core keine Wirkung und liesse eine Person allein veröffentlichen. */
    public function test_zuordnung_erst_nach_der_freigabe(): void
    {
        $this->prepare(released: false);
        $lines = ['lines' => [['role' => 'board.president', 'mode' => 'individual', 'roles' => ['approver', 'manager']]]];
        foreach (['/verwaltung/rechte/zuordnung' => $lines, '/verwaltung/rechte/zuordnung/zuruecksetzen' => []] as $url => $data) {
            $this->as($this->owner)->post($url, $data)->assertRedirect('/verwaltung/rechte/zuordnung')->assertSessionHasErrors('schritt');
        }
        $this->assertSame(0, DB::table('access_mappings')->count());

        ManifestReleases::approve(ManifestReleases::release(Organization::id(), $this->owner->id), $this->president->id);
        $this->as($this->owner)->post('/verwaltung/rechte/zuordnung', $lines)->assertSessionHasNoErrors();
        $this->assertTrue((bool) DB::table('access_mappings')->value('needs_approval'), 'mehr Rechte nur zu zweit');
        $id = (string) DB::table('access_mappings')->value('id');
        $this->as($this->owner)->post("/verwaltung/rechte/zuordnung/$id/veroeffentlichen");
        $this->assertDatabaseMissing('access_mappings', ['state' => 'published']);
    }

    /** Primar-Funktionen erhalten nur Rollen, deren Rechte an die Gemeinde gebunden sind. */
    public function test_zuordnung_gibt_primar_konten_keine_schulweiten_rechte(): void
    {
        $this->prepare();
        $save = fn (array $roles) => $this->as($this->owner)->post('/verwaltung/rechte/zuordnung', ['lines' => [['role' => 'transition.administration', 'mode' => 'individual', 'roles' => $roles]]]);
        $save(['primary_office', 'reader'])->assertRedirect('/verwaltung/rechte/zuordnung')->assertSessionHasErrors('schritt');
        $this->assertSame(0, DB::table('access_mappings')->count());
        $save([['verschachtelt']])->assertSessionHasErrors('schritt');
        // nur für die Leitung aus EduKSX-Ident
        $save(['primary_office', 'primary_proposer'])->assertSessionHasErrors('schritt');
        $save(['primary_office', 'primary_staff_manager'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('access_mappings')->count());
    }

    /** Auflage 1368: Wer genehmigt, bestimmt nach der Freigabe niemand allein, auch nicht über die Zuordnung. */
    public function test_wer_genehmigt_nur_mit_zweiter_person(): void
    {
        $this->prepare();
        foreach (['board.president', 'governance.data_owner'] as $function) {
            $target = User::factory()->role('reader')->withTwoFactor()->create();
            $this->grant($this->granter, $target, $function)->assertSessionHasNoErrors();
            $this->assertSame(Assignments::REQUESTED, $this->state($target, $function));
            $id = DB::table('access_assignments')->where('subject', $target->id)->value('id');
            $this->as($this->president)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id))->assertSessionHasNoErrors();
            $this->assertSame(Assignments::ACTIVE, $this->state($target, $function));

            foreach ([['mode' => 'none'], ['mode' => 'individual', 'roles' => ['reader']]] as $line) {
                $this->as($this->owner)->post('/verwaltung/rechte/zuordnung', ['lines' => [['role' => $function] + $line]])->assertSessionHasErrors('schritt');
            }
        }
        $this->assertSame(0, DB::table('access_mappings')->count());
    }

    /** Auflage 1325: Die Benutzerverwaltung vergibt niemand allein, auch nicht an sich selbst. */
    public function test_organisations_admin_nur_mit_zweiter_person(): void
    {
        $this->prepare();
        $target = User::factory()->role('admin')->withTwoFactor()->create();
        $this->grant($this->granter, $target, 'org_admin')->assertSessionHasNoErrors();
        $this->assertSame(Assignments::REQUESTED, $this->state($target, 'org_admin'));
    }

    /** M20: Konten der Primarschulgemeinden nur mit Grundlage und Ende im Schuljahr, Funktionen nicht vermischt. */
    public function test_primar_konten(): void
    {
        $this->prepare();
        $primary = $this->primary();
        $staff = User::factory()->role('editor')->create();
        $end = AccessFunctions::schoolYearEnd();
        foreach ([
            [$primary, 'administration.clerk', []],
            [$staff, 'transition.administration', ['gueltig_bis' => $end->toDateString()]],
            [$primary, 'transition.administration', []],
            [$primary, 'transition.administration', ['gueltig_bis' => $end->addDay()->toDateString()]],
            [$primary, 'transition.administration', ['gueltig_bis' => $end->toDateString(), 'grundlage' => '']],
        ] as [$user, $function, $more]) {
            $this->grant($this->granter, $user, $function, $more)->assertSessionHasErrors('schritt');
        }
        $this->assertSame(3, DB::table('access_assignments')->count());
        $this->grant($this->granter, $primary, 'transition.administration', ['gueltig_bis' => $end->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(Assignments::ACTIVE, $this->state($primary, 'transition.administration'));
        $this->as($primary)->get(self::ASSIGNMENTS)->assertForbidden();
    }

    /** Nach dem Entzug bleibt das Konto 24 Stunden geschützt; Person und Schulleitung erhalten eine Mitteilung. */
    public function test_entzug_meldet_und_schuetzt(): void
    {
        $this->prepare();
        $user = User::factory()->role('reader')->create();
        $this->assign($user, 'administration.pupils');
        $id = DB::table('access_assignments')->where('subject', $user->id)->value('id');
        $this->as($this->granter)->post(self::ASSIGNMENTS."/$id/entziehen", ['bestaetigt' => '1'] + $this->entryState($id))->assertSessionHasNoErrors();
        $this->assertSame(Assignments::REVOKED, $this->state($user, 'administration.pupils'));
        Mail::assertQueued(AssignmentMail::class, fn (AssignmentMail $mail): bool => $mail->kind === 'revoked' && $mail->hasTo($user->email));
        $this->assertTrue($user->isProtectedAccount());
        $this->travel(25)->hours();
        $this->assertFalse($user->isProtectedAccount());
    }

    public function test_zuordnung_mit_heiklem_recht_zaehlt_als_erweitert(): void
    {
        $this->prepare();
        $this->assertNotContains('administration.clerk', AccessFunctions::elevated());
        $this->as($this->owner)->get('/verwaltung/rechte/zuordnung')->assertOk();
        $id = RoleMappings::draft(Organization::id(), ['administration.clerk' => ['secretariat']], $this->owner->id);
        RoleMappings::validate($id, $this->owner->id);
        RoleMappings::submit($id, $this->owner->id);
        $this->as($this->president)->post("/verwaltung/rechte/zuordnung/$id/freigeben")->assertForbidden();   // sieht die Wirkung nicht
        RoleMappings::approve($id, $this->president->id);
        RoleMappings::publish($id, $this->owner->id);
        Once::flush();
        $this->assertContains('administration.clerk', AccessFunctions::elevated());
    }
}
