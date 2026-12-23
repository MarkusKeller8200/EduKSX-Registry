<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Umschalten auf die Zuweisungen und Rückweg (#322, Plan 322 M11 bis M13, M18, M20). */
final class RoleSwitchTest extends TestCase
{
    use RefreshDatabase;
    use RoleModelFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
    }

    /** Zuweisungen, wie sie nach der Vergabe zu zweit stehen. */
    private function confirmed(User $user, string ...$functions): User
    {
        $this->assign($user, ...$functions);
        DB::table('access_assignments')->where('subject', $user->id)->update(['decided_by_id' => (string) Str::uuid7(), 'decided_at' => now()]);

        return $user;
    }

    /**
     * Freigegebenes Manifest, zwei Organisations-Admins und das Präsidium.
     *
     * @return array{0: User, 1: User, 2: User}
     */
    private function ready(): array
    {
        $this->stage(RoleModel::ON);
        ManifestReleases::baseline(Organization::id());
        $all = ['administration.pupils_head', 'ict.system_admin', 'org_admin'];

        return [
            $this->confirmed(User::factory()->role('admin')->withTwoFactor()->create(), ...$all),
            $this->confirmed(User::factory()->role('admin')->withTwoFactor()->create(), ...$all),
            $this->confirmed(User::factory()->role('school_head')->withTwoFactor()->create(), 'board.president', 'pedagogy.principal'),
        ];
    }

    /** @param array<string, mixed> $options */
    private function run322(array $options = []): int
    {
        RoleModel::forgetMarks();
        $code = Artisan::call('registry:rollenmodell', $options);
        app()->forgetScopedInstances();

        return $code;
    }

    private function switch(int $exceptions = 0): void
    {
        $this->assertSame(0, $this->run322(['--umschalten' => true, '--auftrag' => 'SP-2026-9', '--ausnahmen' => (string) $exceptions]), Artisan::output());
    }

    public function test_bericht_nennt_hindernisse_und_schaltet_nicht_um(): void
    {
        $this->assertSame(1, $this->run322(['--umschalten' => true, '--auftrag' => 'SP-2026-9']));
        $this->assertStringContainsString('steht nicht auf «ein»', Artisan::output());

        $this->stage(RoleModel::ON);
        ManifestReleases::baseline(Organization::id());
        $alone = User::factory()->role('admin')->create(['name' => 'Erfundene Person']);
        $this->assign($alone, 'org_admin');
        $this->assertSame(1, $this->run322(['--umschalten' => true, '--auftrag' => 'SP-2026-9']));
        $output = Artisan::output();
        $this->assertStringContainsString($alone->id.': «'.AccessFunctions::label('org_admin').'» hat keine zweite Person bestätigt', $output);
        $this->assertStringContainsString('mindestens zwei Organisations-Admins', $output);
        $this->assertStringNotContainsString('Erfundene Person', $output);
        $this->assertFalse(DB::table('settings')->where('key', RoleModel::SINCE)->exists());
    }

    /** Auflage 1358: ausserhalb der Umgebungen ohne echte Daten sperrt jede offene Auflage. */
    public function test_offene_auflagen_sperren_mit_echten_daten(): void
    {
        $this->ready();
        config(['eduksx.access_state.local_production' => true]);
        try {
            $this->app['env'] = 'production';
            $this->assertSame(1, $this->run322());
            $this->assertStringContainsString('Auflage 1362', Artisan::output());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_umschalten_nur_mit_auftrag_und_zugelassenen_ausnahmen(): void
    {
        [$admin] = $this->ready();
        $office = $this->confirmed(User::factory()->role('reader')->create(), 'administration.pupils');
        $without = User::factory()->role('editor')->create();
        $this->assertSame(0, $this->run322());
        $output = Artisan::output();
        $this->assertStringContainsString($without->id.': ohne Funktion', $output);
        $this->assertMatchesRegularExpression('/'.$office->id.': erhält zusätzlich .*AHV-Nummer/', $output);
        preg_match('/--ausnahmen=(\d+)/', $output, $match);
        $count = (int) ($match[1] ?? 0);
        $this->assertGreaterThan(1, $count);

        $this->assertSame(1, $this->run322(['--umschalten' => true, '--auftrag' => 'SP-2026-9']));
        $this->assertSame(1, $this->run322(['--umschalten' => true, '--ausnahmen' => (string) $count]));
        $this->assertFalse(RoleModel::active());
        $request = RoleRequest::query()->forceCreate(['target_user_id' => $without->id, 'requested_role' => 'secretariat', 'previous_role' => 'editor', 'mandate_reference' => 'SP-1',
            'requested_by_id' => $admin->id, 'status' => 'pending', 'expires_at' => now()->addWeek()]);
        $this->switch($count);
        $this->assertTrue(RoleModel::active());
        $this->assertSame('expired', $request->refresh()->status);
        $this->assertTrue(AccountRights::has($office, 'transition_students.read_ahv_sensitive'));
        $this->assertNotContains(true, AccountRights::map($without));
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.role_model.switched')->where('reason', 'SP-2026-9')->count());
        $this->assertSame(1, $this->run322(['--umschalten' => true, '--auftrag' => 'SP-2026-9']), 'nur einmal');
    }

    private function exceptions(): int
    {
        $this->run322();

        return preg_match('/--ausnahmen=(\d+)/', Artisan::output(), $match) === 1 ? (int) $match[1] : 0;
    }

    /** Nach dem Umschalten gibt es Rechte nur über Zuweisungen; die bisherigen Wege sind zu. */
    public function test_bisherige_wege_sind_zu(): void
    {
        [$admin, , $head] = $this->ready();
        $this->switch($this->exceptions());
        $this->assertTrue(AccountRights::isSchoolHead($head));
        $this->assertSame([$head->id], AccountRights::schoolHeads()->pluck('id')->all());
        $this->login($admin);
        $this->post('/admin/benutzer', ['name' => 'Neue Person', 'email' => 'neu@schule.example', 'role' => 'editor'])->assertSessionHasNoErrors();
        $new = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->assertNotContains(true, AccountRights::map($new));
        $this->assertSame('Ohne Funktion', AccountRights::label($new));
        $this->put("/admin/benutzer/{$new->id}/rolle", ['role' => 'editor'])->assertSessionHasErrors('role');
        $this->post("/admin/benutzer/{$new->id}/rollenantrag", ['role' => 'admin', 'mandate_reference' => 'SP-2026-9'])->assertSessionHasErrors('role');
        $this->get("/admin/benutzer/{$new->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('assignmentsOnly', true)->where('account.role_fixed', true));
        $this->assertSame(1, Artisan::call('registry:auskunft-rolle', ['email' => $new->email, '--auftrag' => 'SP-2026-9']));
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'zwei@schule.example', '--rolle' => 'admin']));
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'zwei@schule.example']));
        $this->assertStringContainsString('Ohne Rechte', Artisan::output());
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => $head->email, '--zuruecksetzen' => true, '--auftrag' => 'SP-2026-9']));
        $this->assertSame('school_head', $head->refresh()->role, 'die bisherige Rolle bleibt für den Rückweg');
    }

    /** Auflage 1327: Der Rückweg gibt niemandem mehr, als vorher galt und seither bestätigt blieb. */
    public function test_rueckweg(): void
    {
        [$admin, $second] = $this->ready();
        $office = $this->confirmed(User::factory()->role('secretariat')->create(), 'administration.pupils', 'governance.subject_access');
        $office->forceFill(['subject_access_at' => now()->subMonth()])->save();
        $revoked = $this->confirmed(User::factory()->role('secretariat')->create(), 'administration.pupils');
        $more = $this->confirmed(User::factory()->role('editor')->create(), 'administration.clerk', 'administration.pupils');
        User::query()->update(['created_at' => now()->subMonth()]);
        $this->switch($this->exceptions());

        $this->travel(1)->days();
        $new = $this->confirmed(User::factory()->role('editor')->create(), 'administration.clerk');
        DB::table('access_assignments')->where('subject', $revoked->id)->update(['state' => Assignments::REVOKED, 'ended_at' => now()]);
        DB::table('access_assignments')->where('subject', $second->id)->where('function_role', 'ict.system_admin')->update(['state' => Assignments::REVOKED, 'ended_at' => now()]);
        $this->assertSame(1, $this->run322(['--zurueck' => true, '--auftrag' => 'SP-2026-10']), 'zuerst den Schalter zurückstellen');

        foreach ([RoleModel::PREPARE, RoleModel::OFF] as $stage) {
            $this->stage($stage);
            $this->assertTrue(RoleModel::returned());
            $has = fn (User $user, string $right): bool => AccountRights::has($user->refresh(), $right) && Gate::forUser($user)->allows($right);
            $this->assertTrue($has($admin, 'users.manage'));
            $this->assertNotContains(true, AccountRights::map($second->refresh()), 'nicht alle Teile bestätigt');
            $this->assertTrue($has($office, 'subject_access.export'));
            $this->assertNotContains(true, AccountRights::map($revoked->refresh()));
            $this->assertNotContains(true, AccountRights::map($new->refresh()), 'seither angelegt');
            $this->assertTrue($has($more, 'career_events.write'));
            $this->assertFalse(AccountRights::has($more, 'transition_students.read_ahv_sensitive'), 'nicht mehr als vorher');
        }

        // erst nach dem Abschluss gelten neu vergebene Rollen wieder, auch dieselbe wie vorher
        $this->assertSame(0, $this->run322(['--zurueck' => true, '--auftrag' => 'SP-2026-10']));
        $this->assertNotContains(true, AccountRights::map($new->refresh()));
        $this->travel(1)->hours();
        $this->login($admin);
        $this->put("/admin/benutzer/{$new->id}/rolle", ['role' => 'editor'])->assertSessionHasNoErrors();
        $this->assertTrue(AccountRights::has($new->refresh(), 'career_events.write'));

        // «ein» allein schaltet nicht wieder um
        $this->stage(RoleModel::ON);
        $this->assertFalse(RoleModel::active());
        $this->assertNotContains(true, AccountRights::map($revoked->refresh()));
    }
}
