<?php

namespace Tests\Feature;

use App\Access\AccountRank;
use App\Access\RegistryAccounts;
use App\Models\User;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Accounts\FactorReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Sperren und zweiter Faktor im neuen Rollenmodell (#532, Auflagen 2111, 2113): Rang aus Zuweisungen, zweite Person, letztes `org_admin`. */
final class AccountManagementRoleModelTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->switchOn();
    }

    private function held(User $user, array $values): User
    {
        DB::table('access_assignments')->where('subject', $user->id)->update($values);

        return $user;
    }

    /** ZF8: auch ruhende, beantragte und in den letzten 7 Tagen beendete Zuweisungen zählen. */
    public function test_rang_aus_zuweisungen(): void
    {
        $this->assertSame(AccountRank::BASIC, AccountRank::of($this->account()));
        $this->assertSame(AccountRank::BASIC, AccountRank::of($this->account('transition.administration')));
        $this->assertSame(AccountRank::PROTECTED, AccountRank::of($this->account('administration.pupils')));
        $this->assertSame(AccountRank::ADMINISTRATION, AccountRank::of($this->account('org_admin')));
        $this->assertSame(AccountRank::ADMINISTRATION, AccountRank::of($this->held($this->account('org_admin'), ['state' => Assignments::SUSPENDED])));
        $this->assertSame(AccountRank::ADMINISTRATION, AccountRank::of($this->held($this->account('org_admin'), ['state' => Assignments::REQUESTED])));
        $ended = fn (int $days): User => $this->held($this->account('administration.pupils'), ['state' => Assignments::REVOKED, 'ended_at' => now()->subDays($days)->utc()]);
        $this->assertSame(AccountRank::PROTECTED, AccountRank::of($ended(6)));
        $this->assertSame(AccountRank::BASIC, AccountRank::of($ended(8)));
    }

    public function test_letztes_org_admin_laesst_sich_nicht_sperren(): void
    {
        $only = $this->account('org_admin');
        $accounts = app(RegistryAccounts::class);
        $this->assertTrue($accounts->isLastAdministrator($only->id, $only->organization_id));
        $manager = $this->account();
        try {
            $this->lockAccount($manager, $only);
            $this->fail('Das letzte org_admin gesperrt.');
        } catch (ValidationException) {
            $this->assertTrue($only->refresh()->isActive());
        }

        $other = $this->account('org_admin');
        $this->assertFalse($accounts->isLastAdministrator($only->id, $only->organization_id));
        $this->lockAccount($other, $only);
        $this->assertFalse($only->refresh()->isActive());
        $this->assertTrue($accounts->isLastAdministrator($other->id, $other->organization_id));
    }

    /** Wer erst seit heute Konten verwaltet, bestätigt nicht als zweite Person. */
    public function test_zweite_person_verwaltet_schon_sieben_tage(): void
    {
        [$first, $second, $target] = [$this->account('org_admin'), $this->account('org_admin'), $this->account('administration.pupils')];
        $url = "/admin/benutzer/{$target->id}/zwei-faktor-";
        $this->login($first);
        $this->post($url.'zuruecksetzen', ['check' => 'call_back'])->assertSessionHasNoErrors();
        $this->assertSame('pending', FactorReset::query()->sole()->status);
        $this->held($second, ['created_at' => now()->utc(), 'valid_from' => now()->utc()]);
        $this->flushSession();
        $this->login($second);
        $this->post($url.'bestaetigen')->assertSessionHasErrors('account');
        $this->assertTrue($target->refresh()->hasTwoFactor());

        $this->held($second, ['created_at' => now()->subDays(8)->utc(), 'valid_from' => now()->subDays(8)->utc()]);
        $this->post($url.'bestaetigen')->assertSessionHasNoErrors();
        $this->assertFalse($target->refresh()->hasTwoFactor());
    }
}
