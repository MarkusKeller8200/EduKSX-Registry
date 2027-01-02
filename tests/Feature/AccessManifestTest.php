<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\EmergencyAccounts;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Access\AccessManifest;
use Tests\TestCase;

/**
 * Neues Berechtigungsmanifest (#322, Paket 1): gültig nach dem Core, noch ohne Wirkung, und je heutige Rolle dieselben
 * Rechte. Abweichungen stehen einzeln in den Konstanten.
 */
final class AccessManifestTest extends TestCase
{
    /** Heutige Rolle → neue Rollen, die zusammen dasselbe dürfen (Plan Abschnitt 4). */
    private const SUCCESSORS = [
        'reader' => ['reader'],
        'editor' => ['editor', 'primary_office_inviter'],
        'admin' => ['manager', 'primary_office_inviter', 'transition_access_reviewer', 'technician', 'developer', 'account_manager'],
        'school_head' => ['school_head'],
        'special_needs' => ['special_needs'],
        'secretariat' => ['secretariat', 'primary_office_inviter', 'transition_access_reviewer'],
        'primary_office' => ['primary_office'],
        'primary_office_admin' => ['primary_office', 'primary_staff_manager'],
        'subject_access' => ['subject_access'],
    ];

    /** Nicht im Manifest: abgeleitet (M3). */
    private const DROPPED = ['administration.access'];

    /** Rechte der Zusatzrolle «Prüfung der eigenen Lieferung» (#1031, Core E133); das erste ist das Grundrecht */
    private const DELIVERY = ['delivery_lists.read', 'delivery_lists.read_ahv_sensitive', 'delivery_lists.read_special_details', 'delivery_lists.read_origins_protected', 'delivery_lists.read_languages_protected', 'delivery_lists.export'];

    /** Beilage ohne Konto (#1044, UT9): Rechte abgebender Lehrpersonen mit Link, in keiner Rolle; dazu Einschalten und Code nennen */
    private const GUEST = ['special_needs.read_own', 'special_needs.read_class', 'special_needs.write_own'];

    private const GUEST_OFFICE = ['guest_access.sensitive_entry', 'guest_access.issue_code'];

    /** @return array{abilities: array<string, array<string, mixed>>, roles: array<string, list<string>>, function_roles: array<string, list<string>>} */
    private function manifest(): array
    {
        return config('access.core');
    }

    public function test_manifest_ist_gueltig_und_wirkt_noch_nicht(): void
    {
        $this->assertSame([], AccessManifest::problems($this->manifest()));
        $this->assertSame(1, AccessManifest::schema(config('eduksx.access')));
        $this->assertSame(config('access.today'), config('eduksx.access'));
    }

    /** Mit `assignable_roles` liefert EduKSX-Ident ausgesetzte Rollen; vorher ist Auflage 1548 zu klären (#540). Die Seite «Rollen vergeben» sperrt AuditHoldPages. */
    public function test_manifest_ohne_rollen_zum_vergeben(): void
    {
        foreach (['access.core', 'access.today'] as $manifest) {
            $this->assertArrayNotHasKey(AccessManifest::ASSIGNABLE_ROLES, config($manifest), $manifest);
            $this->assertArrayNotHasKey('overview_roles', config($manifest), $manifest);
        }
    }

    public function test_jede_heutige_rolle_behaelt_genau_ihre_rechte(): void
    {
        $today = Abilities::roles();
        $this->assertSame(array_keys($today), array_keys(array_replace($today, self::SUCCESSORS)), 'jede heutige Rolle hat Nachfolger');
        $this->assertCount(count($today), self::SUCCESSORS);
        $new = $this->manifest()['roles'];
        foreach (self::SUCCESSORS as $role => $successors) {
            $expected = array_diff($today[$role], self::DROPPED, ['roles.confirm']);   // genehmigt neu, wer die Funktion dafür hat
            $actual = array_unique(array_merge(...array_map(fn (string $name): array => $new[$name], $successors)));
            $this->assertEqualsCanonicalizing(array_values($expected), array_values($actual), $role);
        }
    }

    public function test_heutige_und_neue_rechte_stimmen_ueberein(): void
    {
        $today = array_values(array_diff(array_keys(Abilities::all()), self::DROPPED));
        $this->assertEqualsCanonicalizing([...$today, EmergencyAccounts::ABILITY, ...self::DELIVERY, ...self::GUEST], array_keys($this->manifest()['abilities']));   // nur neu für die Notfallkonten und die Zusatzrolle
        // was heute besonders schützenswert ist, bleibt es; dazu kommen zwei und die Rechte der Zusatzrolle
        $sensitive = fn (array $abilities): array => array_keys(array_filter($abilities, fn (array $a): bool => ($a['sensitive'] ?? false) === true));
        $this->assertEqualsCanonicalizing(
            [...$sensitive(Abilities::all()), 'escola_transfers.write', 'placement_decisions.board_write', 'delivery_lists.read_ahv_sensitive', 'delivery_lists.read_special_details', 'delivery_lists.export', ...self::GUEST],
            $sensitive($this->manifest()['abilities']),
        );
    }

    /** Auflagen 1323 ff.: Technik und Rechteverwaltung sehen nichts Fachliches; die AHV-Nummer liest nur das Sekretariat. */
    public function test_trennung_der_funktionen(): void
    {
        ['abilities' => $abilities, 'roles' => $roles, 'function_roles' => $functions] = $this->manifest();
        foreach (['technician' => 'technical', 'developer' => 'technical', 'account_manager' => 'access', 'primary_office_inviter' => 'access', 'primary_staff_manager' => 'access', 'transition_access_reviewer' => 'access', 'primary_proposer' => 'access'] as $role => $category) {
            foreach ($roles[$role] as $ability) {
                $this->assertSame($category, $abilities[$ability]['category'], $ability);
            }
        }
        $with = fn (string $ability): array => array_keys(array_filter($roles, fn (array $granted): bool => in_array($ability, $granted, true)));
        $this->assertSame(['secretariat'], $with('transition_students.read_ahv_sensitive'));
        $this->assertSame(['secretariat'], $with('transition_students.export_ahv_sensitive'));
        foreach (['transition_students.export_special_details', 'student_languages.export_protected', 'student_origins.export_protected'] as $export) {
            $this->assertSame(['manager'], $with($export));
        }
        // RS7 (1419): Sprache und Herkunft nur für die Schulverwaltung für Lernende
        $this->assertSame(['secretariat', 'manager'], $with('student_languages.read_protected'));
        $this->assertSame(['secretariat', 'manager'], $with('student_origins.read_protected'));
        $this->assertSame(['secretariat', 'manager'], $with('student_languages.write_protected'));
        $this->assertSame(['secretariat', 'manager'], $with('student_origins.write_protected'));
        $this->assertSame(['secretariat'], $with('transition_students.write_ahv_sensitive'));
        $this->assertSame(['secretariat', 'manager'], $with('transition_students.write_special_details'));
        $this->assertSame(['secretariat'], $with('transition_students.read_special_details'));
        // U187 (#1029): in der Liste je Schulgemeinde liest und exportiert auch die Leitung der Verwaltung besondere Angaben, die AHV-Nummer nicht (#1081)
        $this->assertSame(['secretariat'], $with('student_lists.read_ahv_sensitive'));
        foreach (['student_lists.read_special_details', 'student_lists.export'] as $list) {
            $this->assertSame(['secretariat', 'manager'], $with($list));
        }
        // #747: das Sekretariat liest Abteilung und Elternerklärung nur auf dem Formular
        $this->assertSame(['secretariat', 'manager', 'school_head'], $with('placement_decisions.read_form_sensitive'));
        $this->assertSame(['manager', 'school_head'], $with('placement_decisions.read_sensitive'));
        // #732: unterschriebene Entscheide je Klasse, der übrige Export bleibt bei der Leitung der Verwaltung
        $this->assertSame(['secretariat', 'manager', 'school_head'], $with('signed_decisions.export'));
        $this->assertSame(['manager'], $with('transition_students.export'));
        $this->assertSame(['subject_access'], $with('subject_access.export'));
        // UT4: eine Person der Schulverwaltung für Lernende genügt (#510 E3)
        $this->assertSame(['secretariat', 'manager'], $with('transition_rounds.open_close'));
        // Entwicklermodus (#537): eigene Rolle mit nur diesem Recht; die Schule ordnet sie bewusst zu
        $this->assertSame(['developer'], $with('system.develop'));
        $this->assertSame(['system.develop'], $roles['developer']);
        $this->assertNotContains('developer', array_merge(...array_values($functions)));
        $this->assertNotContains('reader', array_merge(...array_values($functions)));
    }

    /**
     * #510 Paket 6, KONZEPT-IDENT IA13, Auflagen 1540, 1544: Ident nimmt eine Zuweisung nur an, wenn jedes Recht den Bereich führt. Leitung und
     * Lehrperson erhalten nie etwas Besonderes und nichts, das eine zweite Person braucht.
     */
    public function test_rechte_der_abgebenden_schule(): void
    {
        ['abilities' => $abilities, 'roles' => $roles, 'function_roles' => $functions] = $this->manifest();
        $rights = fn (string $function): array => array_merge(...array_map(fn (string $role): array => $roles[$role], $functions[$function]));
        $this->assertSame(['transition_classes.write_own'], $rights('transition.teacher'));
        foreach (['transition.administration_head' => 'sending_organization', 'transition.teacher' => 'transition_class'] as $function => $scope) {
            foreach ($rights($function) as $ability) {
                $this->assertContains('transition', $abilities[$ability]['scope_types'], $ability);
                $this->assertContains($scope, $abilities[$ability]['scope_types'], $ability);
                $this->assertTrue($abilities[$ability]['expiry_required'], $ability);
                $this->assertFalse($abilities[$ability]['approval'] || $abilities[$ability]['sensitive'] || ($abilities[$ability]['elevated'] ?? false), $ability);
            }
        }
        // Prüfen und Einladen: Leitung der Schülerverwaltung und Sekretariat; Übergeben: Rechteverwaltung (P4, UT14)
        $with = fn (string $ability): array => array_keys(array_filter($roles, fn (array $granted): bool => in_array($ability, $granted, true)));
        $this->assertSame(['administration.pupils', 'administration.pupils_head'], array_keys(array_filter($functions, fn (array $granted): bool => in_array('transition_access_reviewer', $granted, true))));
        $this->assertSame(['transition_access_reviewer'], $with('transition_proposals.decide'));
        $this->assertSame(['transition_access_reviewer'], $with('primary_leads.invite'));
        $this->assertSame(['account_manager'], $with('transition_assignments.grant'));
    }

    /** Core E133, F152: nur über die Zusatzrolle, nie nach einer Zuordnung der Schule. */
    public function test_rechte_der_zusatzrolle(): void
    {
        ['abilities' => $abilities, 'roles' => $roles, 'function_roles' => $functions] = $this->manifest();
        $this->assertSame(self::DELIVERY, $roles['delivery_reviewer']);
        $this->assertSame(['transition.delivery_reviewer'], array_keys(array_filter($functions, fn (array $granted): bool => in_array('delivery_reviewer', $granted, true))));
        foreach (self::DELIVERY as $ability) {
            $this->assertSame(['delivery_reviewer'], array_keys(array_filter($roles, fn (array $granted): bool => in_array($ability, $granted, true))), $ability);
            $this->assertSame(['organization', 'transition', 'sending_organization'], $abilities[$ability]['scope_types'], $ability);
        }
        $this->assertNotNull(AccessFunctions::mappingProblem('transition.administration', ['primary_office', 'delivery_reviewer']));
    }

    /** UT9 b und g, Core GuestEntries: nie in einer Rolle; Einschalten und Code nennen liegen in getrennten Händen und geben keinen Einblick. */
    public function test_rechte_der_beilage_ohne_konto(): void
    {
        ['abilities' => $abilities, 'roles' => $roles, 'function_roles' => $functions] = $this->manifest();
        foreach (self::GUEST as $ability) {
            $this->assertTrue(AccessManifest::guestEntry($this->manifest(), $ability));
            $this->assertSame([], array_filter($roles, fn (array $granted): bool => in_array($ability, $granted, true)), $ability);
        }
        $this->assertArrayNotHasKey('special_needs.print_class', $abilities, 'erst mit dem Druck (Auflage 2720)');
        $this->assertSame([self::GUEST_OFFICE[0]], $roles['guest_entry_releaser']);
        $this->assertSame([self::GUEST_OFFICE[1]], $roles['guest_code_issuer']);
        foreach ($functions as $function => $granted) {
            $rights = array_merge(...array_map(fn (string $role): array => $roles[$role], $granted));
            $this->assertFalse(in_array('guest_access.issue_code', $rights, true) && (in_array('guest_access.sensitive_entry', $rights, true) || in_array('transition_rounds.admin', $rights, true)), $function);
        }
    }

    public function test_vorlage_der_zuordnung(): void
    {
        $this->assertSame([
            'administration.clerk' => ['editor', 'primary_office_inviter'],
            'administration.pupils' => ['secretariat', 'primary_office_inviter', 'transition_access_reviewer', 'guest_code_issuer'],
            'administration.pupils_head' => ['manager', 'primary_office_inviter', 'transition_access_reviewer', 'guest_entry_releaser'],
            'ict.system_admin' => ['technician'],
            'org_admin' => ['account_manager'],
            'board.president' => ['approver'],
            'governance.data_owner' => ['approver'],
            'governance.data_protection_officer' => ['audit_hold'],
            'governance.security_officer' => ['audit_hold'],
            'pedagogy.principal' => ['school_head', 'guest_entry_releaser'],
            'administration.special_needs' => ['special_needs'],
            'pedagogy.special_needs_teacher' => ['special_needs'],
            'governance.subject_access' => ['subject_access'],
            'transition.administration' => ['primary_office'],
            'transition.administration_head' => ['primary_office', 'primary_staff_manager', 'primary_proposer'],
            'transition.delivery_reviewer' => ['delivery_reviewer'],
            'transition.teacher' => ['transition_teacher'],
        ], $this->manifest()['function_roles']);
    }

    /** Plan Abschnitt 3: eine Herabstufung fällt auf. */
    public function test_schutz_je_recht(): void
    {
        $abilities = $this->manifest()['abilities'];
        $where = fn (string $key, mixed $value): array => array_keys(array_filter($abilities, fn (array $a): bool => ($a[$key] ?? null) === $value));
        $this->assertEqualsCanonicalizing([
            'transition_rounds.read', 'placement_decisions.read', 'transition_students.read_personal', 'student_languages.read', 'student_origins.read', 'career_events.read', 'transition_rounds.write',
            'imports.write', 'invitations.write', 'signature_requests.write', 'career_events.write', 'placement_wishes.write', 'parent_access.write',
            'parent_reports.write', 'second_talks.write', 'second_talk_teachers.write', 'primary_deliveries.write', 'transition_classes.write_own', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive',
            'transition_students.read_ahv_sensitive', 'transition_students.write_ahv_sensitive', 'transition_students.read_special_needs', 'transition_students.read_special_details', 'transition_students.write_special_details',
            'signature_requests.write_special_needs', 'career_events.read_sensitive', 'career_measures.read', 'career_measures.write',
            'class_assignments.write', 'class_assignments.manage_houses', 'placement_decisions.board_write',
            'delivery_lists.read', 'delivery_lists.read_ahv_sensitive', 'delivery_lists.read_special_details', ...self::GUEST,
        ], $where('protection', 'normal'));
        $elevated = ['delivery_lists.read_origins_protected', 'delivery_lists.read_languages_protected', 'student_languages.read_protected', 'student_origins.read_protected', 'transition_students.read_protected', 'student_languages.write_protected', 'student_origins.write_protected', 'student_languages.export_protected', 'student_origins.export_protected'];
        $this->assertSame($elevated, $where('elevated', true));
        $this->assertEqualsCanonicalizing(['primary_deliveries.write', 'primary_staff.manage', 'transition_proposals.write', 'transition_classes.write_own', ...self::DELIVERY, ...self::GUEST], $where('expiry_required', true));
        $this->assertSame(['subject_access.export'], $where('category', 'governance'));
        $this->assertEqualsCanonicalizing([...$where('sensitive', true), 'parent_reports.write', 'delivery_lists.read', ...$elevated, EmergencyAccounts::ABILITY, ...self::GUEST_OFFICE], $where('audit', true));
        // die Benutzerverwaltung und die Genehmigung vergibt auch niemand allein (1325, 1368)
        $this->assertEqualsCanonicalizing([...$where('sensitive', true), 'users.manage', 'roles.confirm', 'accounts.view', 'accounts.lock', 'accounts.reset_factor', 'transition_assignments.grant'], $where('approval', true));
    }

    public function test_grundregeln_je_recht(): void
    {
        foreach ($this->manifest()['abilities'] as $name => $ability) {
            $this->assertSame([in_array($name, self::GUEST, true) ? 'guest' : 'person'], $ability['actors'], $name);
            $this->assertFalse($ability['inheritable'], $name);
            $this->assertFalse($ability['delegable'], $name);
            // frische Bestätigung prüft die Route (M5); beim Export mit erhöhtem Schutz und im Kontext der Plattform verlangt der Core sie auch im Manifest
            $this->assertSame(in_array($name, ['student_languages.export_protected', 'student_origins.export_protected', EmergencyAccounts::ABILITY, ...array_slice(self::DELIVERY, 1)], true), $ability['step_up'], $name);
            $this->assertArrayNotHasKey('scope_action', $ability, $name.': kein Zugriff durch Dienste (#438)');
        }
    }
}
