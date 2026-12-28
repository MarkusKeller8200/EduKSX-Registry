<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Http\Controllers\Verwaltung\SignatureController;
use App\Models\SignatureRequest;
use App\Models\User;
use EduKSX\Core\Access\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Eine Stelle für Fragen zu Rechten anderer Konten und für die Anzeige (#322, Plan 322 M6–M8). */
final class AccountRightsTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['reader', 'editor', 'admin', 'school_head', 'special_needs', 'secretariat', 'primary_office', 'primary_office_admin'];

    private function account(string $role): User
    {
        $user = User::factory()->make(['name' => 'Test '.$role]);
        $user->forceFill(['role' => $role]);

        return $user;
    }

    public function test_gleiche_antwort_wie_das_gate_fuer_jede_rolle_und_jedes_recht(): void
    {
        foreach (self::ROLES as $role) {
            $user = $this->account($role);
            $map = AccountRights::map($user);
            $this->assertSame(array_keys(Abilities::all()), array_keys($map));
            foreach ($map as $ability => $granted) {
                $this->assertSame(Gate::forUser($user)->allows($ability), $granted, $role.' '.$ability);
                $this->assertSame($granted, AccountRights::has($user, $ability), $role.' '.$ability);
            }
        }
    }

    public function test_gesperrtes_konto_und_unbekanntes_recht_haben_nichts(): void
    {
        $user = $this->account('admin');
        $this->assertTrue(AccountRights::has($user, 'users.manage'));
        $this->assertFalse(AccountRights::has($user, 'gibt.es_nicht'));
        $this->assertFalse(AccountRights::has(null, 'users.manage'));
        $user->forceFill(['disabled_at' => now()]);
        $this->assertFalse(AccountRights::has($user, 'users.manage'));
        $this->assertNotContains(true, AccountRights::map($user));
    }

    public function test_zusatzrolle_und_testperson_wie_im_gate(): void
    {
        $user = $this->account('editor');
        $this->assertFalse(AccountRights::has($user, 'subject_access.export'));
        $user->forceFill(['subject_access_at' => now()]);
        $this->assertTrue(AccountRights::has($user, 'subject_access.export'));
        $all = $this->account(User::TEST_ALL);   // keine Testperson, Testmodus aus: keine Rechte
        $this->assertNotContains(true, AccountRights::map($all));
        $this->assertTrue(AccountRights::isElevated($all));
        $this->assertFalse(AccountRights::isElevated($user));
        $this->assertTrue(AccountRights::isStaff($user));
        $this->assertFalse(AccountRights::isStaff($this->account('primary_office')));
    }

    /** Knöpfe der Unterschrift zeigen genau, was die Aktion erlaubt. */
    public function test_anzeige_der_unterschrift_wie_die_pruefung(): void
    {
        foreach (self::ROLES as $role) {
            $user = $this->account($role);
            foreach ([SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION, SignatureRequest::KIND_SPECIAL_NEEDS] as $kind) {
                $this->assertSame(SignatureController::mayControl($user, $kind), SignatureController::showsControl($user, $kind), $role.' '.$kind);
            }
        }
    }

    public function test_daten_auf_offener_seite_fragen_das_gate_nur_mit_recht(): void
    {
        $asked = [];
        Gate::after(function (User $user, string $ability) use (&$asked): void {
            $asked[] = $ability;
        });
        $this->assertFalse(AccountRights::granted($this->account('editor'), 'transition_students.export', 'placement_decisions.read_sensitive'));
        $this->assertFalse(AccountRights::has($this->account('admin'), 'gibt.es_nicht'));
        AccountRights::map($this->account('admin'));
        $this->assertSame([], $asked);
        $this->assertTrue(AccountRights::granted($this->account('admin'), 'transition_students.export', 'placement_decisions.read_sensitive'));
        $this->assertSame(['transition_students.export', 'placement_decisions.read_sensitive'], $asked);
    }

    public function test_technische_angaben_nie_in_produktion(): void
    {
        $user = $this->account('admin');
        foreach (['production', 'demo', 'testing'] as $environment) {
            app()->detectEnvironment(fn (): string => $environment);
            foreach (['developer.read', 'system.develop'] as $ability) {
                $offered = $environment === 'testing';
                $this->assertSame($offered, AccountRights::has($user, $ability), "{$environment}: {$ability}");
                $this->assertSame($offered, AccountRights::map($user)[$ability], "{$environment}: {$ability}");
                $this->assertSame($offered, Gate::forUser($user)->allows($ability), "{$environment}: {$ability}");
            }
        }
        // Entwicklermodus (#537): sonst hat ihn niemand
        foreach (['editor', 'secretariat', 'school_head', 'reader'] as $role) {
            $this->assertFalse(AccountRights::has($this->account($role), 'system.develop'), $role);
        }
    }

    /**
     * Das Gate gilt nur für die angemeldete Person: Ausserhalb der Controller fragt nur danach, wer ihr Daten ausgibt.
     * Eine neue Stelle gehört nach AccountRights oder, wenn sie Daten freigibt, in diese Liste.
     */
    public function test_gate_ausserhalb_der_seiten_nur_an_bekannten_stellen(): void
    {
        $allowed = [
            'Access/AccountAdministration.php', 'Access/AccountRights.php', 'Access/RoleModel.php', 'Providers/AppServiceProvider.php', 'Transition/Scan/PaperScans.php',
        ];
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->notPath('Http/Controllers')->name('*.php') as $file) {
            if (preg_match('/\bGate::|user(\(\))?\??->can\(/', $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }
        $this->assertEqualsCanonicalizing($allowed, $found);
    }

    /** users.role lesen nur AccountRights, das Konto selbst und die Verwaltung der Rollen, die mit dem neuen Modell entfällt; AccountDisclosure zeigt sie nur an. */
    public function test_spalte_der_rolle_nur_an_wenigen_stellen(): void
    {
        $allowed = [
            'Access/AccountDisclosure.php', 'Access/AccountAdministration.php', 'Access/AccountErasure.php', 'Access/AccountRank.php', 'Access/AccountRights.php', 'Access/Ident/IdentAccounts.php',
            'Access/PrimaryStaff.php', 'Access/RegistryAccounts.php', 'Access/RoleModel.php', 'Access/RoleRequests.php', 'Access/SubjectAccessRole.php', 'Console/Commands/CreateAccountCommand.php',
            'Console/Commands/SubjectAccessRoleCommand.php', 'Http/Controllers/Admin/UserController.php', 'Http/Controllers/TestModeController.php',
            'Models/User.php',
        ];
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            $code = $file->getContents();
            // $s, $signee, $row, $kind: Rolle in einem Unterschriftsauftrag, nicht im Konto; $proposal: vorgeschlagene Funktion
            if (preg_match('/(?<!\$s|signee|\$row|\$proposal)->role\b/', $code) === 1
                || preg_match('/(where(In)?|value|pluck)\(\'(users\.)?role\'(, (User::|self::|\'(admin|school_head))|\))/', $code) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }
        $this->assertEqualsCanonicalizing($allowed, $found);
    }
}
