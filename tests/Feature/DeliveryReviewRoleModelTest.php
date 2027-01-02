<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Access\RoleReturn;
use App\Access\RoleSwitch;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Delivery\DeliveryReviewRoles;
use App\Transition\Delivery\DeliveryReviews;
use EduKSX\Core\Access\Assignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RoleModelFixtures;

/**
 * Dieselben Regeln wie {@see DeliveryReviewTest}, aber mit den Funktionen des Core (#1031, Core E133): Zu jeder Freigabe gehört die
 * Zusatzrolle «Prüfung der eigenen Lieferung», die mit ihr endet. Alle Angaben sind erfunden.
 */
final class DeliveryReviewRoleModelTest extends DeliveryReviewTest
{
    use RoleModelFixtures;

    /** Im Rollenmodell hat eine Testperson ausserhalb des Testmodus gar kein Recht. */
    protected const PERSONA_DENIAL = 'fehlt das Recht';

    protected function setUp(): void
    {
        parent::setUp();
        $this->switchOn();
        $this->assign($this->office, 'transition.administration');
        $this->assign($this->admin, Assignments::ORG_ADMIN);
        $this->assign($this->second, 'board.president', 'pedagogy.principal');   // die Seite «Rollenanträge» liegt in der Administration
        $this->settle();
    }

    /** Die Wartefrist für die zweite Person ist um. */
    private function settle(): void
    {
        DB::table('access_assignments')->where('requested_by_id', 'system')->update(['valid_from' => now()->subDays(30), 'created_at' => now()->subDays(30)]);
    }

    protected function staff(string $role, array $more = []): User
    {
        $user = parent::staff($role, $more);
        $this->assign($user, ...['secretariat' => ['administration.pupils'], 'school_head' => ['board.president', 'pedagogy.principal']][$role]);

        return $this->login($user);
    }

    protected function demote(User $user): void
    {
        DB::table('access_assignments')->where('subject', $user->id)->update(['state' => Assignments::SUSPENDED]);
    }

    protected function officeOf(SendingMunicipality $municipality, string $email): User
    {
        $office = parent::officeOf($municipality, $email);
        if (RoleModel::active()) {
            $this->assign($office, 'transition.administration');
        }

        return $office;
    }

    /** Im Rollenmodell genügt der Stand in der Datenbank nicht: Ohne Zusatzrolle gilt die Freigabe nicht. */
    public function test_ohne_freigabe_keine_geschuetzten_angaben_und_keine_datei(): void
    {
        $this->enter($this->office);
        $grant = app(DeliveryReviews::class)->request($this->admin, $this->office, $this->delivery, ['ahv', 'export'], 'GV-12');
        $this->fetch('lernende/geschuetzt')->assertForbidden();
        $grant->forceFill(['status' => 'approved', 'decided_at' => now()])->save();
        $this->fetch('lernende/geschuetzt')->assertForbidden();
        $this->assertSame('ended', $grant->refresh()->status);
    }

    /** @return array<string, string> Funktion → Zustand der Zuweisungen dieser Freigaben */
    private function states(?User $user = null): array
    {
        return DB::table('access_assignments')->where('subject', ($user ?? $this->office)->id)->where('scopes', 'like', '%sending_organization%')->orderBy('id')->pluck('state', 'function_role')->all();
    }

    public function test_zusatzrolle_entsteht_zu_zweit_und_endet_mit_der_freigabe(): void
    {
        $reviews = app(DeliveryReviews::class);
        $grant = $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-12');
        $this->assertSame(['transition.administration' => Assignments::ACTIVE, 'transition.delivery_reviewer' => Assignments::REQUESTED], $this->states());
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));

        $reviews->approve($this->second, $grant);
        $this->assertSame(Assignments::ACTIVE, $this->states()['transition.delivery_reviewer']);
        $this->assertSame(['ahv'], DeliveryReviews::rights($this->office, $this->delivery));
        $scopes = json_decode((string) DB::table('access_assignments')->where('id', $grant->refresh()->assignment_id)->value('scopes'), true);
        $this->assertEqualsCanonicalizing([Organization::id(), $this->round->id, $this->municipality->id], array_values($scopes));

        $reviews->end($this->admin, $grant);
        $this->assertSame(['transition.administration' => Assignments::REVOKED, 'transition.delivery_reviewer' => Assignments::REVOKED], $this->states());
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
        $this->assertTrue(AccountRights::has($this->office, 'primary_deliveries.write'));   // die eigentliche Funktion bleibt
    }

    public function test_abgelehnt_bleibt_keine_zuweisung(): void
    {
        $reviews = app(DeliveryReviews::class);
        $reviews->reject($this->second, $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-12'));
        $this->assertSame(['transition.administration' => Assignments::REVOKED, 'transition.delivery_reviewer' => Assignments::REJECTED], $this->states());
    }

    public function test_ende_der_lieferung_entzieht_die_zusatzrolle(): void
    {
        $this->grant(['ahv', 'export']);
        $this->delivery->forceFill(['ended_at' => now()])->save();
        DeliveryReviews::endDelivery($this->delivery);
        $this->assertSame(['transition.administration' => Assignments::REVOKED, 'transition.delivery_reviewer' => Assignments::REVOKED], $this->states());
    }

    public function test_entzug_der_funktion_oder_der_zusatzrolle_beendet_die_freigabe(): void
    {
        $grant = $this->grant(['ahv']);
        Assignments::revoke((string) $grant->assignment_id, $this->admin->id);
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
        $this->assertSame('ended', $grant->refresh()->status);

        $grant = $this->grant(['ahv']);
        $main = (string) DB::table('access_assignments')->where('subject', $this->office->id)->where('scopes', 'not like', '%sending_organization%')->value('id');
        Assignments::revoke($main, $this->admin->id);
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
        $this->assertSame('ended', $grant->refresh()->status);
        $this->assertNotContains(Assignments::ACTIVE, $this->states());
    }

    public function test_jeder_zugriff_steht_im_protokoll_mit_recht_und_lieferung(): void
    {
        $this->grant(['ahv', 'origins']);
        $this->enter($this->office);
        $this->confirmed('lernende/geschuetzt')->assertOk();
        $entries = array_values(array_filter($this->entries(), fn (array $e): bool => str_starts_with((string) ($e['ability'] ?? ''), 'delivery_lists.')));
        $this->assertSame(['delivery_lists.read_ahv_sensitive', 'delivery_lists.read_origins_protected'], array_column($entries, 'ability'));
        $this->assertSame([$this->delivery->id], $entries[1]['records'] ?? null);
        $this->assertStringNotContainsString($this->ahv, (string) json_encode($entries));
    }

    public function test_ohne_befristete_funktion_oder_nach_kurzer_zeit_keine_freigabe(): void
    {
        $reviews = app(DeliveryReviews::class);
        $grant = $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-12');
        DB::table('access_assignments')->where('subject', $this->second->id)->update(['valid_from' => now()->subDay(), 'created_at' => now()->subDay()]);
        $this->assertNotNull(DeliveryReviews::approverBlockReason($this->second, $grant));
        $reviews->reject($this->admin, $grant);

        DB::table('access_assignments')->where('subject', $this->office->id)->where('state', Assignments::ACTIVE)->update(['state' => Assignments::SUSPENDED]);
        $this->expectException(ValidationException::class);
        $reviews->request($this->admin, $this->office, $this->delivery, ['ahv'], 'GV-12');
    }

    public function test_freigabe_aus_dem_anderen_modell_gilt_nicht(): void
    {
        $grant = $this->grant(['ahv']);
        $this->stage(RoleModel::OFF);
        $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery));
        $this->assertSame('ended', $grant->refresh()->status);
    }

    /** Ohne Abruf dazwischen: Neu vergeben oder entsperrt lebt keine Freigabe auf (Auflage 2789). */
    public function test_unterbrochene_funktion_laesst_keine_freigabe_aufleben(): void
    {
        $main = fn (): string => (string) DB::table('access_assignments')->where('subject', $this->office->id)->where('scopes', 'not like', '%sending_organization%')->where('state', Assignments::ACTIVE)->value('id');
        $steps = [
            function () use ($main): void {
                Assignments::revoke($main(), $this->admin->id);
                $this->assign($this->office, 'transition.administration');
            },
            function () use ($main): void {
                $id = $main();
                Assignments::suspend($id, $this->admin->id);
                $this->travel(1)->minutes();
                Assignments::resume($id, $this->admin->id);
            },
            function (): void {
                $id = (string) DB::table('access_assignments')->where('function_role', 'transition.delivery_reviewer')->where('state', Assignments::ACTIVE)->value('id');
                Assignments::suspend($id, $this->admin->id);
                DB::table('access_assignments')->where('id', $id)->update(['state' => Assignments::ACTIVE, 'resumed_at' => now()->utc()]);
            },
        ];
        foreach ($steps as $index => $step) {
            $grant = $this->grant(['ahv']);
            $this->assertSame(['ahv'], DeliveryReviews::rights($this->office, $this->delivery), (string) $index);
            $step();
            $this->assertSame([], DeliveryReviews::rights($this->office, $this->delivery), (string) $index);
            $this->assertSame('ended', $grant->refresh()->status);
            $this->travel(1)->minutes();
        }
    }

    public function test_grundzuweisung_bestaetigt_beim_rueckweg_keine_rolle(): void
    {
        $this->grant(['ahv']);
        $this->assertSame(['transition.administration'], RoleReturn::functions($this->office));
        DB::table('access_assignments')->where('subject', $this->office->id)->where('scopes', 'not like', '%sending_organization%')->update(['state' => Assignments::REVOKED, 'ended_at' => now(), 'ended_by_id' => 'system']);
        $this->assertSame([], RoleReturn::functions($this->office));
    }

    public function test_rueckweg_beendet_freigaben_und_sperrt_neue_bis_zum_abschluss(): void
    {
        $grant = $this->grant(['ahv']);
        $this->stage(RoleModel::PREPARE);
        $this->assertNotNull(DeliveryReviewRoles::unavailable());
        RoleSwitch::back('GV-20');
        $this->assertSame(['ended', 'role'], [$grant->refresh()->status, $grant->end_reason]);
        $this->assertNotContains(Assignments::ACTIVE, $this->states());
    }
}
