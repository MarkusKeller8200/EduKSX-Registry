<?php

namespace Tests\Feature\RouteMatrix;

use App\Access\RoleModel;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\RoleMappings;
use EduKSX\Core\Access\RoleProposals;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RoleModelFixtures;

/**
 * Testmatrix: Rechteverwaltung (/verwaltung/rechte), mit vorbereitetem Rollenmodell, weil «Vorschläge», «Zuordnung» und «Freigabe» erst dann
 * offen sind. Rechte kommen hier aus Funktionen, nicht aus der Rolle des Kontos: «Administration» ohne Funktion ist die zu tiefe Rolle.
 */
final class AccessRoutesTest extends RouteMatrixCase
{
    use OfficeAccounts, RoleModelFixtures;

    private const SHUT = 'Seite des Core, die die Registry für alle schliesst (AuditHoldPages, KONZEPT-ADMIN AD30); kein Konto kommt durch';

    /** @var array<string, string> Bezeichnung → Funktion */
    private const FUNCTIONS = [
        'Organisations-Admin' => 'org_admin', 'Schulpräsidium' => 'board.president', 'Datenverantwortung' => 'governance.data_owner',
        'Datenschutz' => 'governance.data_protection_officer', 'Informationssicherheit' => 'governance.security_officer',
    ];

    /** @var array<string, string> */
    private array $holders = [];

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();
        foreach (array_keys(self::FUNCTIONS) as $name) {
            $matrix->actor($name, fn () => $this->enterHolder(self::OWN_SCHOOL, $name));
            $matrix->actor($name.', andere Schule', fn () => $this->enterHolder(self::OTHER_SCHOOL, $name));
        }
        $target = fn (): array => ['konto' => $this->values['target']];
        $office = ['Administration', 'Schulleitung', 'Schulverwaltung Primar'];

        $this->guard($matrix, ['GET /verwaltung/rechte/protokoll/halt', 'POST /verwaltung/rechte/protokoll/halt'], as: 'Datenschutz', tooLow: [...$office, 'Organisations-Admin']);
        $this->guard($matrix, ['POST /verwaltung/halt/kennung'], as: 'Datenschutz', tooLow: $office);
        $this->guard($matrix, ['POST /verwaltung/rechte/protokoll/halt/{id}/{step}' => ['params' => ['id' => '{hold}', 'step' => 'bestaetigen'],
            'unchanged' => fn (): mixed => DB::table('security_hold_requests')->where('id', $this->values['hold'])->value('state')]],
            as: 'Informationssicherheit', tooLow: [...$office, 'Organisations-Admin'], foreign: 'Informationssicherheit, andere Schule');

        $this->guard($matrix, ['GET /verwaltung/rechte/zuweisungen', 'POST /verwaltung/rechte/zuweisungen/konto' => ['data' => $target]], as: 'Organisations-Admin', tooLow: $office,
            because: 'zeigt nur Zuweisungen der eigenen Schule, auch zu einer fremden Kennung in der Eingabe');
        $assignments = fn (): mixed => DB::table('access_assignments')->where('subject', $this->values['target'])->count();
        $this->guard($matrix, [
            'POST /verwaltung/rechte/zuweisungen' => ['data' => fn (): array => $target() + ['rolle' => 'governance.data_protection_officer', 'bereich_typ' => 'organization',
                'gueltig_ab' => now('UTC')->toDateString(), 'grundlage' => 'SP-2027-2'], 'unchanged' => $assignments],
        ], as: 'Organisations-Admin', tooLow: $office, foreign: 'Organisations-Admin, andere Schule');
        $this->guard($matrix, ['POST /verwaltung/rechte/zuweisungen/konto/{step}' => ['params' => ['step' => 'sperren'], 'data' => $target]], as: 'Organisations-Admin', tooLow: $office,
            because: 'Name eines Schritts, kein Datensatz; sperrt nur in der eigenen Schule');
        $this->guard($matrix, ['POST /verwaltung/rechte/zuweisungen/{id}/{step}' => ['params' => ['id' => '{assignment}', 'step' => 'entziehen'], 'data' => ['bestaetigt' => true]]],
            as: 'Organisations-Admin', tooLow: $office, foreign: 'Organisations-Admin, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/rechte/ueberpruefung'], as: 'Organisations-Admin', tooLow: $office);
        $this->guard($matrix, ['POST /verwaltung/rechte/ueberpruefung/{id}' => ['params' => ['id' => '{assignment}']]], as: 'Organisations-Admin', tooLow: $office, foreign: 'Organisations-Admin, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/rechte/vorschlaege'], as: 'Organisations-Admin', tooLow: $office);
        $this->guard($matrix, ['POST /verwaltung/rechte/vorschlaege/{id}/{step}' => ['params' => ['id' => '{proposal}', 'step' => 'ablehnen']]],
            as: 'Organisations-Admin', tooLow: $office, foreign: 'Organisations-Admin, andere Schule');

        $notPresident = [...$office, 'Organisations-Admin', 'Informationssicherheit'];
        $this->guard($matrix, ['GET /verwaltung/rechte/schulpraesidium', 'POST /verwaltung/rechte/schulpraesidium/entsperren' => ['data' => $target]], as: 'Schulpräsidium', tooLow: $notPresident,
            because: 'öffnet nur den Organisations-Admin der eigenen Schule; die Antwort ist für jede Kennung gleich');
        $this->guard($matrix, ['POST /verwaltung/rechte/schulpraesidium/{step}/{id}' => ['params' => ['step' => 'halt', 'id' => '{hold}'],
            // das Schulpräsidium bestätigt nur, wenn ausser der antragstellenden Person niemand das Recht hat
            'data' => function (): array {
                DB::table('access_assignments')->where('function_role', 'governance.security_officer')->delete();
                DB::table('access_manifest_releases')->update(['created_at' => now()->subDays(40)]);
                DB::table('access_manifest_releases')->whereNotNull('decided_at')->update(['decided_at' => now()->subDays(40)]);
                DB::table('processing_restriction_watch')->delete();

                return [];
            },
            'unchanged' => fn (): mixed => DB::table('security_hold_requests')->where('id', $this->values['hold'])->value('state')]],
            as: 'Schulpräsidium', tooLow: $notPresident, foreign: 'Schulpräsidium, andere Schule');

        // die Informationssicherheit darf ansehen, aber nichts ändern
        $this->guard($matrix, ['GET /verwaltung/rechte/zuordnung'], as: 'Datenverantwortung', tooLow: $office);
        $this->guard($matrix, ['GET /verwaltung/rechte/zuordnung/{id}' => ['params' => ['id' => '{mapping}']]], as: 'Datenverantwortung', tooLow: $office, foreign: 'Datenverantwortung, andere Schule');
        $this->guard($matrix, ['POST /verwaltung/rechte/zuordnung', 'POST /verwaltung/rechte/zuordnung/zuruecksetzen'],
            as: 'Datenverantwortung', tooLow: [...$office, 'Informationssicherheit']);
        $this->guard($matrix, [
            'POST /verwaltung/rechte/zuordnung/{id}/{step}' => ['params' => ['id' => '{mapping}', 'step' => 'einreichen']],
        ], as: 'Datenverantwortung', tooLow: [...$office, 'Informationssicherheit'], foreign: 'Datenverantwortung, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/rechte-freigabe'], as: 'Datenverantwortung', tooLow: $office);
        $this->guard($matrix, ['POST /verwaltung/rechte-freigabe'], as: 'Datenverantwortung', tooLow: [...$office, 'Informationssicherheit']);
        $this->guard($matrix, ['POST /verwaltung/rechte-freigabe/{id}/{step}' => ['params' => ['id' => '{release}', 'step' => 'ablehnen']]],
            as: 'Schulpräsidium', tooLow: [...$office, 'Informationssicherheit'], foreign: 'Schulpräsidium, andere Schule');

        return $matrix;
    }

    /** @return array<string, string> */
    public function exceptions(): array
    {
        return array_fill_keys([
            'GET /verwaltung/rechte', 'POST /verwaltung/rechte/export', 'GET /verwaltung/rechte/inspektor', 'POST /verwaltung/rechte/inspektor',
            'GET /verwaltung/rechte/plattform', 'POST /verwaltung/rechte/plattform', 'POST /verwaltung/rechte/plattform/fachlich', 'POST /verwaltung/rechte/plattform/ident',
            'POST /verwaltung/rechte/plattform/vorschlag/{id}/{step}', 'POST /verwaltung/rechte/plattform/{id}/{step}', 'GET /verwaltung/rechte/protokoll',
            'POST /verwaltung/rechte/protokoll/auskunft', 'POST /verwaltung/rechte/protokoll/datensatz', 'GET /verwaltung/rechte/protokoll/dienste',
            'POST /verwaltung/rechte/protokoll/export', 'POST /verwaltung/rechte/protokoll/zweck', 'GET /verwaltung/rechte/rollen', 'POST /verwaltung/rechte/rollen',
            'GET /verwaltung/rechte/rollen-vergeben', 'POST /verwaltung/rechte/rollen-vergeben', 'POST /verwaltung/rechte/rollen-vergeben/{step}',
            'GET /verwaltung/rechte/rollen/{key}', 'POST /verwaltung/rechte/rollen/{key}/{step}', 'GET /verwaltung/rechte/uebergabe',
            'POST /verwaltung/rechte/uebergabe',
        ], self::SHUT);
    }

    public function test_geschlossene_seiten_sind_fuer_alle_geschlossen(): void
    {
        $this->scene();
        $all = $this->office('Administration');
        $this->assign($all, ...array_values(self::FUNCTIONS));
        $this->assertClosed($all->id);
    }

    protected function scene(): void
    {
        $this->createAccounts();
        foreach ([self::OTHER_SCHOOL, self::OWN_SCHOOL] as $school) {
            ManifestReleases::baseline($school);
        }
        $this->stage(RoleModel::PREPARE);
        foreach ([self::OTHER_SCHOOL, self::OWN_SCHOOL] as $school) {
            $this->openSchool($school);
            foreach (self::FUNCTIONS as $name => $function) {
                $user = $this->account($function);
                $this->holders[$school.$name] = $user->id;
            }
            ManifestReleases::approve(ManifestReleases::release($school, $this->holders[$school.'Datenverantwortung'], false), $this->holders[$school.'Schulpräsidium']);
        }
        $target = User::factory()->role('editor')->withTwoFactor()->create();
        $this->assign($target, 'governance.security_officer');

        $proposal = (string) Str::uuid7();
        DB::table(RoleProposals::TABLE)->insert(['id' => $proposal, 'organization_id' => Organization::id(), 'subject' => $target->id, 'previous_role' => 'editor', 'role' => 'administration.pupils',
            'state' => RoleProposals::OPEN, 'reference' => 'SP-2027-1', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
        $mapping = RoleMappings::draft(Organization::id(), ['board.president' => ['approver', 'manager']], $this->holders[self::OWN_SCHOOL.'Datenverantwortung']);
        RoleMappings::validate($mapping, $this->holders[self::OWN_SCHOOL.'Datenverantwortung']);

        SecurityLog::record('login.failed', Organization::id(), ['count' => 1], null, new Actor('user', $target->id));   // trifft der Halt
        $this->enterHolder(self::OWN_SCHOOL, 'Datenschutz');
        $this->post('/verwaltung/rechte/protokoll/halt', ['schritt' => 'setzen', 'geschaeftsnummer' => 'ISV-2027-1', 'anlass' => 'incident', 'konto' => $target->id,
            'ueberpruefung' => now()->addMonths(3)->toDateString()])->assertSessionHasNoErrors();
        $this->values = [
            'target' => $target->id,
            'assignment' => (string) DB::table('access_assignments')->where('subject', $target->id)->value('id'), 'proposal' => $proposal, 'mapping' => $mapping,
            'hold' => (string) DB::table('security_hold_requests')->value('id'),
            'release' => ManifestReleases::release(Organization::id(), $this->holders[self::OWN_SCHOOL.'Datenverantwortung'], true),
        ];
    }

    private function enterHolder(string $school, string $name): void
    {
        $this->openSchool($school);
        $this->enterAs($this->holders[$school.$name]);
    }
}
