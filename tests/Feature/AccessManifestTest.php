<?php

namespace Tests\Feature;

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
        'admin' => ['manager', 'primary_office_inviter', 'technician', 'account_manager'],
        'school_head' => ['school_head'],
        'special_needs' => ['special_needs'],
        'secretariat' => ['secretariat', 'primary_office_inviter'],
        'primary_office' => ['primary_office'],
        'primary_office_admin' => ['primary_office', 'primary_staff_manager'],
        'subject_access' => ['subject_access'],
    ];

    /** Nicht im Manifest: abgeleitet bzw. Rechte des Core (M3). */
    private const DROPPED = ['administration.access', 'roles.confirm'];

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

    public function test_jede_heutige_rolle_behaelt_genau_ihre_rechte(): void
    {
        $today = Abilities::roles();
        $this->assertSame(array_keys($today), array_keys(array_replace($today, self::SUCCESSORS)), 'jede heutige Rolle hat Nachfolger');
        $this->assertCount(count($today), self::SUCCESSORS);
        $new = $this->manifest()['roles'];
        foreach (self::SUCCESSORS as $role => $successors) {
            $expected = array_diff($today[$role], self::DROPPED);
            // Nationalität und Erstsprache: bisher in read_personal, neu eigenes Recht für dieselben Rollen
            if (in_array('transition_students.read_personal', $expected, true)) {
                $expected[] = 'transition_students.read_protected';
            }
            $actual = array_unique(array_merge(...array_map(fn (string $name): array => $new[$name], $successors)));
            $this->assertEqualsCanonicalizing(array_values($expected), array_values($actual), $role);
        }
    }

    public function test_heutige_und_neue_rechte_stimmen_ueberein(): void
    {
        $today = array_diff(array_keys(Abilities::all()), self::DROPPED);
        $this->assertEqualsCanonicalizing([...$today, 'transition_students.read_protected'], array_keys($this->manifest()['abilities']));
        // was heute besonders schützenswert ist, bleibt es; dazu kommen zwei
        $sensitive = fn (array $abilities): array => array_keys(array_filter($abilities, fn (array $a): bool => ($a['sensitive'] ?? false) === true));
        $this->assertEqualsCanonicalizing(
            [...$sensitive(Abilities::all()), 'escola_transfers.write', 'placement_decisions.board_write'],
            $sensitive($this->manifest()['abilities']),
        );
    }

    /** Auflagen 1323 ff.: Technik und Rechteverwaltung sehen nichts Fachliches; die AHV-Nummer liest nur das Sekretariat. */
    public function test_trennung_der_funktionen(): void
    {
        ['abilities' => $abilities, 'roles' => $roles, 'function_roles' => $functions] = $this->manifest();
        foreach (['technician' => 'technical', 'account_manager' => 'access', 'primary_office_inviter' => 'access', 'primary_staff_manager' => 'access'] as $role => $category) {
            foreach ($roles[$role] as $ability) {
                $this->assertSame($category, $abilities[$ability]['category'], $ability);
            }
        }
        foreach (['ict.system_admin' => ['technician'], 'org_admin' => ['account_manager']] as $function => $expected) {
            $this->assertSame($expected, $functions[$function]);
        }
        $with = fn (string $ability): array => array_keys(array_filter($roles, fn (array $granted): bool => in_array($ability, $granted, true)));
        $this->assertSame(['secretariat'], $with('transition_students.read_ahv_sensitive'));
        $this->assertSame(['manager'], $with('transition_students.export_ahv_sensitive'));
        $this->assertSame(['subject_access'], $with('subject_access.export'));
        $this->assertNotContains('reader', array_merge(...array_values($functions)));
    }

    public function test_grundregeln_je_recht(): void
    {
        foreach ($this->manifest()['abilities'] as $name => $ability) {
            $this->assertSame(['person'], $ability['actors'], $name);
            $this->assertFalse($ability['inheritable'], $name);
            $this->assertFalse($ability['delegable'], $name);
            $this->assertFalse($ability['step_up'], $name.': frische Bestätigung prüft die Route (M5)');
            $this->assertArrayNotHasKey('scope_action', $ability, $name.': kein Zugriff durch Dienste (#438)');
        }
    }
}
