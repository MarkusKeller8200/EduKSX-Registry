<?php

namespace Tests\Feature;

use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Mail\AccountNoticeMail;
use App\Mail\DueAccountsMail;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Retention\Categories\UnusedStaffAccountCategory;
use App\Retention\RetentionCount;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\IdentTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EmergencyFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Ungenutzte Konten sperren und an fällige erinnern (#432 O2 und R12). */
final class UnusedStaffAccountsTest extends TestCase
{
    use EmergencyFixtures, RefreshDatabase, RoleModelFixtures;
    use WithIdent { setUp as setUpIdent; }

    protected function setUp(): void
    {
        $this->setUpIdent();
        Mail::fake();
    }

    private function aged(User $user, int $months = 13): User
    {
        $at = now()->subMonths($months);
        DB::table('users')->where('id', $user->id)->update(['created_at' => $at, 'updated_at' => $at, 'last_login_on' => $at->toDateString()]);

        return $user->refresh();
    }

    private function process(bool $apply = true): RetentionCount
    {
        return (new UnusedStaffAccountCategory)->process(CarbonImmutable::now(), $apply);
    }

    public function test_sperrt_nur_ungenutzte_konten_ohne_zuweisung(): void
    {
        $this->switchOn();
        $unused = $this->aged($this->account());
        $assigned = $this->aged($this->account('administration.pupils'));
        $linked = $this->aged($this->account());
        $this->linkIdent($linked, 'fake-sub-0001');
        $this->aged($linked);
        $recent = $this->aged($this->account(), 11);
        $persona = $this->aged($this->account());
        DB::table('users')->where('id', $persona->id)->update(['email' => 'unbenutzt@testpersonen.registry.example', 'is_test_persona' => true]);
        $shielded = $this->aged($this->account());
        DB::table('users')->where('id', $shielded->id)->update(['protected_until' => now()->addDay()]);

        $this->assertSame(2, $this->process(false)->deleted);
        $this->assertTrue($unused->refresh()->isActive());

        $count = $this->process();
        $this->assertSame([2, 0], [$count->deleted, $count->failed]);
        $this->assertFalse($unused->refresh()->isActive());
        $this->assertFalse($linked->refresh()->isActive());   // die Verknüpfung schützt nicht (#727)
        foreach ([$assigned, $recent, $persona, $shielded] as $user) {
            $this->assertTrue($user->refresh()->isActive());
        }
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'unused_disabled' && $mail->hasTo($unused->email));
        $this->assertDatabaseHas('security_events', ['action' => 'account.disabled']);
        $this->assertSame(0, $this->process()->deleted);
    }

    public function test_nach_dem_entsperren_bleiben_30_tage(): void
    {
        $this->switchOn();
        $user = $this->aged($this->account());
        $this->process();
        $user->refresh()->forceFill(['disabled_at' => null])->save();
        $this->assertSame(0, $this->process()->deleted);
        $this->travel(31)->days();
        $this->assertSame(1, $this->process()->deleted);
    }

    public function test_im_bisherigen_rollenmodell_ohne_wirkung(): void
    {
        $this->aged(User::factory()->role('reader')->create());
        $this->assertSame(0, $this->process()->deleted);
    }

    /** Welche Zuweisungen schützen, solange die Registry sie führt. */
    #[DataProvider('assignments')]
    public function test_zuweisung_schuetzt_nur_wenn_sie_wirken_kann(array $change, bool $locked): void
    {
        $this->switchOn();
        $user = $this->aged($this->account('administration.pupils'));
        DB::table('access_assignments')->where('subject', $user->id)->update($change);
        $this->process();
        $this->assertSame($locked, ! $user->refresh()->isActive());
    }

    /** @return array<string, array{array<string, string>, bool}> */
    public static function assignments(): array
    {
        return [
            'aktiv' => [['state' => Assignments::ACTIVE], false],
            'beantragt' => [['state' => Assignments::REQUESTED], false],
            'gesperrt' => [['state' => Assignments::SUSPENDED], false],
            'ruhend' => [['dormant_at' => '2026-01-01 00:00:00', 'dormant_reason' => 'organization'], true],
            'abgelaufen' => [['valid_from' => '2020-01-01 00:00:00', 'valid_until' => '2020-06-01 00:00:00'], true],
        ];
    }

    public function test_fuehrt_ident_die_schule_schuetzt_keine_lokale_zuweisung(): void
    {
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        IdentRoles::apply();
        $linked = $this->account('org_admin');
        $this->linkIdent($linked, 'fake-sub-0001');
        $this->aged($linked);
        $local = $this->aged($this->account('administration.pupils'));
        $used = $this->aged($this->account(), 11);
        $this->linkIdent($used, 'fake-sub-0002');
        $this->aged($used, 11);
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertTrue(IdentRoles::leads());

        $this->process();
        $this->assertFalse($local->refresh()->isActive());
        // auch verknüpft, selbst wenn der Abgleich das Konto weiter als aktiv meldet (GR11, EduKSX-Architektur #426 Punkt 4)
        $this->assertSame([false, IdentReturn::UNUSED], [$linked->refresh()->isActive(), $linked->lock_reason]);
        $this->assertTrue($used->refresh()->isActive());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_unused_disabled' && $mail->hasTo($linked->email));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'unused_disabled' && $mail->hasTo($local->email));
    }

    public function test_nie_angemeldet_primar_und_notfallkonto(): void
    {
        $this->switchOn();
        $never = $this->aged($this->account());
        $primary = $this->aged(User::factory()->role(User::PRIMARY_OFFICE)->create(['sending_municipality_id' => SendingMunicipality::factory()->create()->id]));
        config(['eduksx.federation.emergency_contacts' => 'betrieb@schule.example, aufsicht@schule.example']);
        $emergency = $this->emergency(1);
        $this->aged($emergency);
        DB::table('users')->update(['last_login_on' => null]);

        $this->process();
        $this->assertFalse($never->refresh()->isActive());
        $this->assertTrue($primary->refresh()->isActive());
        $this->assertTrue($emergency->refresh()->isActive());
    }

    public function test_meldet_woechentlich_nur_zahlen(): void
    {
        config(['registry.accounts.school_head_email' => '']);
        $user = User::factory()->role('editor')->create(['disabled_at' => now()->subDays(29)]);
        $run = fn () => $this->artisan('registry:faellige-konten-melden');
        $run()->expectsOutputToContain('Keine neu gesperrten')->assertSuccessful();
        $this->travel(2)->days();
        $run()->expectsOutputToContain('Funktionsadresse der Schulleitung fehlt')->assertFailed();

        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
        User::factory()->role('reader')->create(['disabled_at' => now()->subDay()]);
        $run()->expectsOutputToContain('neu gesperrt 1, zu prüfen 1')->assertSuccessful();
        Mail::assertQueued(DueAccountsMail::class, fn (DueAccountsMail $mail): bool => $mail->hasTo('schulleitung@schule.example')
            && [$mail->locked, $mail->due] === [1, 1] && ! str_contains($mail->render(), $user->name));

        $requester = User::factory()->role('admin')->create();
        DB::table('users')->where('id', $user->id)->update(['deletion_requested_at' => now(), 'deletion_requested_by_id' => $requester->id, 'deletion_reference' => '2026-1']);
        $run()->expectsOutputToContain('neu gesperrt 1, zu prüfen 0')->assertSuccessful();
    }
}
