<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Verwaltung\MunicipalityListController;
use App\Models\AccessLink;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\MemoryXlsx;
use App\Transition\Access\TransitionSession;
use App\Transition\RoundStatus;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\GivesHandoverConsent;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use ZipArchive;

/** Lernende und Personal einer Schulgemeinde als Tabelle (#1029, U187, Auflagen 2630–2643). Nur erfundene Daten. */
final class MunicipalityListTest extends TestCase
{
    use GivesHandoverConsent, RefreshDatabase, RoleModelFixtures;

    private const AHV = '756.1234.5678.90';

    private const ALLERGY = 'GEHEIMALLERGIE';

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000ff';

    private const PATHS = ['lernende', 'lernende/geschuetzt', 'lernende/excel', 'personal', 'personal/excel'];

    private const FULL = ['all' => true, 'protected' => true];

    private SendingMunicipality $municipality;

    private TransitionRound $round;

    private TransitionClass $class;

    private TransitionStudent $student;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->municipality = SendingMunicipality::factory()->create(['domain' => 'schule-a.example']);
        $this->round = TransitionRound::factory()->create(['status' => RoundStatus::Draft]);
        $this->class = $this->klass($this->municipality, '6a');
        $this->student = $this->student($this->class, ['family_name' => 'Muster', 'given_name' => '=1+1', 'born_on' => '2015-03-04', 'street_address' => 'Musterweg 1', 'social_security_number' => self::AHV, 'nationality_code' => 'CH']);
        TransitionStudentDetail::query()->create(['transition_student_id' => $this->student->id, 'gender' => 'female', 'isr' => 'yes', 'personal' => ['place_of_origin' => 'Musterhausen'], 'special' => ['allergies' => self::ALLERGY]]);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'last_name' => 'Muster', 'first_name' => 'Alex']);
        $this->giveHandoverConsent($this->student);
        $this->base = "/verwaltung/schulen/{$this->municipality->id}/einschulungen/{$this->round->id}/listen";
    }

    public function test_seite_enthaelt_nur_die_rechte_und_keine_personen(): void
    {
        $this->signIn('secretariat');
        $this->get("/verwaltung/schulen/{$this->municipality->id}")->assertOk()->assertDontSee('=1+1')->assertDontSee(self::AHV)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('lists', ['students' => true, 'staff' => true, 'protected' => true, 'export' => true]));
        $this->signIn('editor');
        $this->get("/verwaltung/schulen/{$this->municipality->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('lists', ['students' => true, 'staff' => true, 'protected' => false, 'export' => false]));
    }

    public function test_rollen(): void
    {
        $paths = ['lernende', 'lernende/geschuetzt', 'lernende/excel', 'personal', 'personal/excel'];
        foreach (['reader', 'school_head', 'special_needs', 'primary_office'] as $role) {
            $role === 'primary_office'
                ? $this->actingAs(User::factory()->role($role)->withTwoFactor()->create(['sending_municipality_id' => $this->municipality->id]))
                : $this->signIn($role);
            foreach ($paths as $path) {
                $this->postJson("{$this->base}/{$path}")->assertForbidden();
            }
        }
        $this->signIn('editor');
        foreach (['lernende', 'personal'] as $path) {
            $this->postJson("{$this->base}/{$path}")->assertOk();
        }
        foreach (['lernende/geschuetzt', 'lernende/excel', 'personal/excel'] as $path) {
            $this->postJson("{$this->base}/{$path}", ['all' => true, 'protected' => false])->assertForbidden();
        }
        $this->get("{$this->base}/lernende")->assertNotFound();
    }

    public function test_liste_ohne_geschuetzte_angaben_und_nur_diese_schulgemeinde(): void
    {
        $other = SendingMunicipality::factory()->create();
        $this->student($this->klass($other, '6z'), ['family_name' => 'Fremd']);
        $this->signIn('secretariat');
        $response = $this->postJson("{$this->base}/lernende")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee(self::AHV)->assertDontSee(self::ALLERGY)->assertDontSee('Fremd')->assertJsonCount(1, 'rows');
        $response->assertJsonPath('rows.0.guardian1_name', 'Muster Alex')->assertJsonPath('rows.0.nationality', 'Schweiz')->assertJsonPath('rows.0.place_of_origin', 'Musterhausen');
        $this->assertArrayNotHasKey('isr', $response->json('rows.0'));

        $details = $this->events('student_lists.read')->sole();
        $this->assertSame(['personal', 'student_origins', 'student_languages'], $details['groups']);
        $this->assertSame(1, $details['count']);
        $this->assertStringNotContainsString('Muster', (string) json_encode($details));

        // ohne das Recht fehlen Herkunft und Sprache ganz
        $this->signIn('editor');
        $row = $this->postJson("{$this->base}/lernende")->assertOk()->json('rows.0');
        $this->assertSame('Musterweg 1', $row['street_address']);
        foreach (['nationality', 'place_of_origin', 'origin_country', 'first_language', 'colloquial_language'] as $key) {
            $this->assertArrayNotHasKey($key, $row);
        }

        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->postJson("{$this->base}/lernende")->assertNotFound();
        $this->postJson("{$this->base}/personal")->assertNotFound();
    }

    public function test_geschuetzte_angaben_nur_nach_neuer_bestaetigung_und_einmal(): void
    {
        foreach (['secretariat', 'admin'] as $role) {
            $user = $this->signIn($role);
            // eben angemeldet: zählt nicht
            $url = $this->question("{$this->base}/lernende/geschuetzt");
            // Bestätigung für etwas anderes zählt nicht
            $this->confirm($user, '/bestaetigen');
            $url = $this->question("{$this->base}/lernende/geschuetzt");
            $this->confirm($user, $url);
            $this->postJson("{$this->base}/lernende/geschuetzt")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('rows.0.social_security_number', $role === 'secretariat' ? self::AHV : null)->assertJsonPath('rows.0.allergies', self::ALLERGY)->assertJsonPath('rows.0.isr', 'Ja')
                ->assertJsonMissingPath('rows.0.family_name');
            // eingelöst
            $this->question("{$this->base}/lernende/geschuetzt");
        }
        // die AHV-Nummer sieht nur das Sekretariat (#1081)
        $this->assertCount(1, $this->events('social_security_numbers.read'));
        $this->assertCount(2, $this->events('special_details.read'));
        $this->assertStringNotContainsString(self::ALLERGY, (string) json_encode(DB::table('security_events')->pluck('details')));
    }

    public function test_bestaetigung_gilt_nur_fuer_zweck_und_zehn_minuten(): void
    {
        $user = $this->signIn('secretariat');
        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        // Ansicht bestätigt, Datei nicht; die neue Frage ersetzt die alte
        $this->question("{$this->base}/lernende/excel", ['all' => true, 'protected' => true]);
        $this->question("{$this->base}/lernende/geschuetzt");

        // ohne geschützte Angaben bestätigt gilt nicht für die Datei mit ihnen
        $this->confirm($user, $this->question("{$this->base}/lernende/excel", ['all' => true, 'protected' => false]));
        $this->question("{$this->base}/lernende/excel", ['all' => true, 'protected' => true]);

        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        $this->travel(11)->minutes();
        $this->question("{$this->base}/lernende/geschuetzt");
        $this->assertCount(0, $this->events('social_security_numbers.read'));
    }

    public function test_bestaetigung_bei_ident_zaehlt_nur_wenn_sie_danach_eintrifft(): void
    {
        $this->signIn('secretariat');
        $before = now()->subMinute()->getTimestamp();
        $this->withSession([StepUp::SESSION => $before]);
        $url = $this->question("{$this->base}/lernende/geschuetzt");
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $tab = ['auth.purpose_confirmation_tab' => ['id' => $query['bestaetigung'], 'at' => now()->getTimestamp(), 'before' => $before]];

        $this->withSession($tab)->get('/bestaetigen/fertig')->assertOk();
        $url = $this->question("{$this->base}/lernende/geschuetzt");
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $tab['auth.purpose_confirmation_tab']['id'] = $query['bestaetigung'];
        $this->withSession($tab + [StepUp::SESSION => now()->getTimestamp()])->get('/bestaetigen/fertig')->assertOk();
        $this->postJson("{$this->base}/lernende/geschuetzt")->assertOk();
    }

    public function test_excel_der_lernenden(): void
    {
        $user = $this->signIn('admin');
        $export = function (bool $all, bool $protected) use ($user): array {
            $body = ['all' => $all, 'protected' => $protected];
            $this->confirm($user, $this->question("{$this->base}/lernende/excel", $body));

            return $this->rows($this->postJson("{$this->base}/lernende/excel", $body)->assertOk()->assertHeader('Content-Type', MemoryXlsx::MIME)->assertHeader('Cache-Control', 'no-store, private'));
        };
        [$head, $row] = $export(false, false);
        $this->assertContains('Kontaktschutz', $head);
        $this->assertNotContains('Adresse', $head);
        $this->assertNotContains('AHV-Nummer', $head);
        // Text bleibt Text, Datum ist ein Datum
        $this->assertSame('=1+1', $row[1]);
        $this->assertSame('2015-03-04', $row[2] instanceof \DateTimeInterface ? $row[2]->format('Y-m-d') : $row[2]);

        [$head, $row] = $export(true, true);
        $this->assertNotContains('AHV-Nummer', $head);
        $this->assertNotContains(self::AHV, $row);
        $this->assertSame(self::ALLERGY, $row[array_search('Allergien', $head, true)]);
        $this->assertContains('Adresse', $head);

        $exported = $this->events('student_lists.exported');
        $this->assertSame(['main', 'all'], $exported->pluck('scope')->all());
        $this->assertSame([false, true], $exported->pluck('protected')->all());
        $this->assertCount(0, $this->events('social_security_numbers.read'));
    }

    public function test_personal(): void
    {
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id, 'family_name' => 'Lehr', 'note' => 'EIGENENOTIZ']);
        $foreign = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id, 'family_name' => 'Zuzug', 'note' => 'FREMDNOTIZ']);
        foreach ([$teacher, $foreign] as $person) {
            TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $person->id]);
        }
        AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id, 'expires_at' => now()->addMonth()]);
        SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'given_name' => 'Sam', 'family_name' => 'Kopf', 'email' => 'kopf@schule-a.example']);
        $office = User::factory()->role('primary_office')->create(['sending_municipality_id' => $this->municipality->id, 'name' => 'Kim Amt']);
        PrimaryOfficeProfile::query()->forceCreate(['user_id' => $office->id, 'given_name' => 'Kim', 'family_name' => 'Amt', 'note' => 'AMTSNOTIZ', 'contact_for' => 'AMTSTHEMA']);

        $user = $this->signIn('secretariat');
        $response = $this->postJson("{$this->base}/personal")->assertOk()->assertDontSee('FREMDNOTIZ')->assertDontSee('AMTSNOTIZ')->assertDontSee('AMTSTHEMA')->assertSee('EIGENENOTIZ');
        $this->assertSame(['Amt', 'Kopf', 'Lehr', 'Zuzug'], array_column($response->json('rows'), 'family_name'));
        $this->assertSame(['Schulverwaltung', 'Schulleitung', 'Klassenlehrperson', 'Klassenlehrperson'], array_column($response->json('rows'), 'role'));
        $response->assertJsonPath('rows.2.access', 'eingeladen')->assertJsonPath('rows.2.students', 1)->assertJsonPath('rows.3.access', 'kein Zugang');

        $rows = $this->rows($this->staffFile($user));
        $this->assertNotContains('Notiz', $rows[0]);
        $this->assertStringNotContainsString('NOTIZ', (string) json_encode($rows));
        $this->assertCount(5, $rows);
        $this->assertCount(1, $this->events('municipality_staff.exported'));

        // eingelöst
        $this->question("{$this->base}/personal/excel");
    }

    /** Auflage 2632: Jeder Eintrag steht vor der Ausgabe; fehlt nur einer davon, geht nichts heraus. */
    public function test_ohne_protokolleintrag_gehen_keine_daten_heraus(): void
    {
        $broken = null;
        DB::beforeExecuting(function (string $query, array $bindings) use (&$broken): void {
            if ($broken !== null && str_starts_with($query, 'insert into "security_events"') && in_array($broken, $bindings, true)) {
                throw new \RuntimeException('Protokoll nicht erreichbar');
            }
        });
        TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id, 'family_name' => 'Lehrgeheim']);
        foreach ([
            ['lernende', [], ['student_lists.read']],
            ['lernende/geschuetzt', [], ['social_security_numbers.read', 'special_details.read']],
            ['lernende/excel', self::FULL, ['student_lists.read', 'special_details.read', 'student_lists.exported']],
            ['personal', [], ['municipality_staff.listed']],
            ['personal/excel', [], ['municipality_staff.exported']],
        ] as [$path, $body, $actions]) {
            foreach ($actions as $action) {
                $user = $this->signIn('secretariat');
                if (in_array($path, ['lernende/geschuetzt', 'lernende/excel', 'personal/excel'], true)) {
                    $this->confirm($user, $this->question("{$this->base}/{$path}", $body));
                }
                $broken = $action;
                $response = $this->postJson("{$this->base}/{$path}", $body);
                $broken = null;
                $this->assertSame(500, $response->getStatusCode(), "{$path} ohne {$action}");
                $this->assertNotSame(MemoryXlsx::MIME, $response->headers->get('Content-Type'));
                foreach (['Musterweg', self::AHV, self::ALLERGY, 'Lehrgeheim'] as $secret) {
                    $this->assertStringNotContainsString($secret, (string) $response->getContent(), "{$path} ohne {$action}");
                }
            }
        }
        // Gegenprobe: mit Protokoll geht es wieder
        $this->postJson("{$this->base}/personal")->assertOk()->assertSee('Lehrgeheim');
    }

    public function test_abgeschlossene_einschulung_gibt_nichts_mehr_heraus(): void
    {
        $user = $this->signIn('secretariat');
        // schon bestätigt und dann abgeschlossen: Die Bestätigung hilft nicht
        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->assertAllNotFound($this->base);
    }

    public function test_schulgemeinde_oder_einschulung_einer_anderen_organisation(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $round = TransitionRound::factory()->create(['status' => RoundStatus::Draft]);
        DB::table('sending_municipalities')->where('id', $municipality->id)->update(['organization_id' => self::OTHER_ORGANIZATION]);
        DB::table('transition_rounds')->where('id', $round->id)->update(['organization_id' => self::OTHER_ORGANIZATION]);
        $this->signIn('admin');
        $this->assertAllNotFound("/verwaltung/schulen/{$municipality->id}/einschulungen/{$this->round->id}/listen");
        $this->assertAllNotFound("/verwaltung/schulen/{$this->municipality->id}/einschulungen/{$round->id}/listen");
    }

    public function test_export_je_rolle_mit_und_ohne_geschuetzte_angaben(): void
    {
        foreach (['secretariat', 'admin'] as $role) {
            foreach ([[false, false], [true, false], [false, true], [true, true]] as [$all, $protected]) {
                [$head, $row] = $this->export($this->signIn($role), $all, $protected);
                $this->assertSame($all, in_array('Adresse', $head, true), $role);
                $this->assertSame($all, in_array('Nationalität', $head, true), $role);
                foreach (['ISR', 'Allergien'] as $label) {
                    $this->assertSame($protected, in_array($label, $head, true), "{$role}: {$label}");
                }
                // nie in der Excel-Datei, auch nicht beim Sekretariat (#1081, Auflage 2750)
                $this->assertNotContains('AHV-Nummer', $head, $role);
                $this->assertNotContains(self::AHV, $row, $role);
                $this->assertContains('Kontaktschutz', $head, $role);
                $this->assertSame([], preg_grep('/Abteilung|Zuteilung|Elternerklärung|Sonderpädagog|Notiz/u', $head), $role);
            }
        }
        foreach (['editor', 'reader', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->assertNoExport($role);
        }
        foreach (User::PRIMARY_OFFICE_ROLES as $role) {
            $this->signInAs(User::factory()->role($role)->withTwoFactor()->create(['sending_municipality_id' => $this->municipality->id]));
            $this->assertNoExport($role);
        }
        $this->assertCount(8, $this->events('student_lists.exported'));
        $this->assertCount(0, $this->events('social_security_numbers.read'));
    }

    public function test_angaben_zum_export_sind_pflicht(): void
    {
        $this->signIn('secretariat');
        $this->postJson("{$this->base}/lernende/excel")->assertUnprocessable()->assertJsonValidationErrors(['all', 'protected']);
        $this->postJson("{$this->base}/lernende/excel", ['all' => true, 'protected' => 'vielleicht'])->assertUnprocessable()->assertJsonValidationErrors(['protected']);
    }

    /** Klassenlehrperson: ohne Anmeldung (Zugang per Link) und mit eigenem Konto über EduKSX-Ident. */
    public function test_klassenlehrperson_erreicht_die_listen_nicht(): void
    {
        $link = AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'expires_at' => now()->addMonth()]);
        $this->withSession([TransitionSession::KEY => ['link' => $link->id]]);
        foreach (self::PATHS as $path) {
            $this->postJson("{$this->base}/{$path}", self::FULL)->assertUnauthorized();
        }
        foreach (self::PATHS as $path) {
            $this->signInAs(User::factory()->role(User::TRANSITION_TEACHER)->create(['ident_only_at' => now()]));
            $response = $this->postJson("{$this->base}/{$path}", self::FULL);
            $this->assertContains($response->getStatusCode(), [303, 401, 403], $path);
            $response->assertDontSee('Muster');
        }
    }

    public function test_neues_rollenmodell_schulverwaltung_und_leitung(): void
    {
        $this->switchOn();
        foreach (['administration.pupils', 'administration.pupils_head'] as $function) {
            $user = $this->login($this->account($function));
            $this->get("/verwaltung/schulen/{$this->municipality->id}")->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('lists', ['students' => true, 'staff' => true, 'protected' => true, 'export' => true]));
            $this->postJson("{$this->base}/lernende")->assertOk()->assertJsonPath('rows.0.nationality', 'Schweiz')->assertDontSee(self::AHV);

            // alte Anmeldung: weiter die Frage, nicht «Kein Zugriff»
            $this->withSession([TwoFactor::SESSION_CONFIRMED => TwoFactor::staleAt()]);
            $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
            $this->postJson("{$this->base}/lernende/geschuetzt")->assertOk()->assertJsonPath('rows.0.social_security_number', $function === 'administration.pupils' ? self::AHV : null);
            [$head, $row] = $this->export($user, true, true);
            $this->assertSame(self::ALLERGY, $row[array_search('Allergien', $head, true)]);
            $this->postJson("{$this->base}/personal")->assertOk();
            $this->staffFile($user);
        }
        $abilities = array_column($this->entries(), 'ability');
        foreach (['student_lists.read_ahv_sensitive', 'student_lists.read_special_details', 'student_lists.export', 'student_origins.read_protected', 'student_languages.read_protected'] as $ability) {
            $this->assertContains($ability, $abilities);
        }
        $this->assertStringNotContainsString(self::AHV, (string) json_encode($this->entries()));
    }

    public function test_neues_rollenmodell_ohne_rechte(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.clerk'));
        $this->postJson("{$this->base}/lernende")->assertOk()->assertJsonMissingPath('rows.0.nationality');
        $this->postJson("{$this->base}/personal")->assertOk();
        $this->assertNoExport('administration.clerk');

        foreach (['pedagogy.principal', 'administration.special_needs', 'ict.system_admin', 'org_admin', 'board.president'] as $function) {
            $this->login($this->account($function));
            $this->assertAllForbidden($function);
        }
        // die bisherige Rolle allein gibt nichts mehr
        $this->login(User::factory()->role('admin')->withTwoFactor()->create());
        $this->assertAllForbidden('bisherige Rolle admin');
    }

    /** Einen Super-Admin führt die Registry nicht (AD9): Rechteverwaltung, Technik und Genehmigung geben die Listen auch zusammen nicht. */
    public function test_kein_super_admin(): void
    {
        foreach ([MunicipalityListController::PROTECTED, 'student_lists.read_ahv_sensitive', 'student_lists.export'] as $ability) {
            $this->assertFalse(Abilities::superAdminAllows($ability), $ability);
        }
        // «Test Alle Rollen» ausserhalb des Testmodus
        $this->signInAs(User::factory()->role(User::TEST_ALL)->withTwoFactor()->create(['is_test_persona' => true, 'email' => 'alle@testpersonen.registry.example']));
        foreach (self::PATHS as $path) {
            $this->assertContains($this->postJson("{$this->base}/{$path}", self::FULL)->getStatusCode(), [401, 403], $path);
        }
        $this->switchOn();
        $this->login($this->account('org_admin', 'ict.system_admin', 'board.president'));
        $this->assertAllForbidden('alle Funktionen ohne Fachrecht');
    }

    public function test_bestaetigung_gilt_nur_fuer_diese_schulgemeinde_und_einschulung(): void
    {
        $user = $this->signIn('secretariat');
        $municipality = SendingMunicipality::factory()->create();
        $round = TransitionRound::factory()->create(['status' => RoundStatus::Draft]);
        foreach ([[$municipality->id, $this->round->id], [$this->municipality->id, $round->id]] as [$otherMunicipality, $otherRound]) {
            foreach (['lernende/geschuetzt' => [], 'lernende/excel' => self::FULL] as $path => $body) {
                $this->confirm($user, $this->question("/verwaltung/schulen/{$otherMunicipality}/einschulungen/{$otherRound}/listen/{$path}", $body));
                $this->question("{$this->base}/{$path}", $body);
            }
        }
        $this->assertCount(0, $this->events('social_security_numbers.read'));
    }

    public function test_export_bestaetigung_gilt_einmal_und_frische_anmeldung_zaehlt_nicht(): void
    {
        foreach ([['all' => true, 'protected' => true], ['all' => false, 'protected' => false]] as $body) {
            $user = $this->signIn('secretariat');
            $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp(), TwoFactor::SESSION_STEP_UP => now()->getTimestamp()]);
            $url = $this->question("{$this->base}/lernende/excel", $body);
            // falscher Code und fremde Kennung bestätigen nichts
            $this->postJson($url, ['code' => 'falsch'])->assertUnprocessable();
            $this->confirm($user, '/bestaetigen?bestaetigung='.str_repeat('x', 40));
            $this->confirm($user, $this->question("{$this->base}/lernende/excel", $body));
            $this->postJson("{$this->base}/lernende/excel", $body)->assertOk();
            $this->question("{$this->base}/lernende/excel", $body);
        }
        $this->assertCount(2, $this->events('student_lists.exported'));
    }

    public function test_kontaktschutz_steht_in_jeder_ausgabe(): void
    {
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $user = $this->signIn('secretariat');
        $this->postJson("{$this->base}/lernende")->assertOk()->assertJsonPath('rows.0.contact_protected', 'geschützt');
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$all, $protected]) {
            [$head, $row] = $this->export($user, $all, $protected);
            $this->assertSame('geschützt', $row[array_search('Kontaktschutz', $head, true)]);
        }

        // ohne «Einschulungen bearbeiten» (heute keine Rolle mit dieser Seite) fehlen die Angaben, der Vermerk bleibt
        $roles = (array) config('eduksx.access.roles');
        $roles['editor'] = array_values(array_diff((array) $roles['editor'], ['transition_rounds.write']));
        config(['eduksx.access.roles' => $roles]);
        $this->signIn('editor');
        $this->postJson("{$this->base}/lernende")->assertOk()->assertJsonPath('rows.0.contact_protected', 'geschützt')
            ->assertJsonPath('rows.0.street_address', null)->assertJsonPath('rows.0.phone', null)->assertDontSee('Musterweg');
    }

    public function test_keine_zustellung_und_nicht_eintretende_sind_gekennzeichnet(): void
    {
        TransitionGuardian::query()->where('transition_student_id', $this->student->id)->update(['no_delivery_at' => now()]);
        $this->student($this->class, ['family_name' => 'Ohneeintritt', 'not_entering_at' => now()]);
        TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id])->id]);
        $user = $this->signIn('secretariat');
        $this->postJson("{$this->base}/lernende")->assertOk()->assertJsonPath('rows.0.contact_protected', 'keine Zustellung an Eltern 1')->assertJsonPath('rows.0.status', null)
            ->assertJsonPath('rows.1.status', 'tritt nicht ein');
        [$head, , $row] = $this->export($user, false, false);
        $this->assertSame('tritt nicht ein', $row[array_search('Stand', $head, true)]);
        $this->postJson("{$this->base}/personal")->assertOk()->assertJsonPath('rows.0.students', 1);
    }

    /** Lehrplan, externe Schule und Schulart können auf Förderung schliessen lassen (2633). */
    public function test_schulfelder_mit_hinweis_auf_foerderung_sind_geschuetzt(): void
    {
        TransitionStudentDetail::query()->where('transition_student_id', $this->student->id)->sole()
            ->forceFill(['schooling' => ['curriculum' => 'LEHRPLANX', 'curriculum_status' => 'STATUSX', 'external_school' => 'SCHULEX', 'bista_school_type' => 'ARTX'], 'special' => ['isr_text' => 'ISRTEXTX']])->save();
        $values = ['LEHRPLANX', 'STATUSX', 'SCHULEX', 'ARTX', 'ISRTEXTX'];
        $user = $this->signIn('secretariat');
        $list = (string) $this->postJson("{$this->base}/lernende")->assertOk()->getContent();
        $file = (string) json_encode($this->export($user, true, false));
        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        $protected = (string) $this->postJson("{$this->base}/lernende/geschuetzt")->assertOk()->getContent();
        foreach ($values as $value) {
            $this->assertStringNotContainsString($value, $list);
            $this->assertStringNotContainsString($value, $file);
            $this->assertStringContainsString($value, $protected);
        }
        $this->assertSame($this->municipality->id, $this->events('special_details.read')->sole()['municipality_id']);
    }

    /** Eine gleichzeitige Anfrage schreibt den alten Stand der Sitzung zurück, oder das Konto wechselt in derselben Sitzung (2634). */
    public function test_eingeloeste_bestaetigung_bleibt_eingeloest_und_gilt_nur_fuer_das_konto(): void
    {
        $user = $this->signIn('secretariat');
        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        $entry = ['auth.purpose_confirmation' => session('auth.purpose_confirmation')];
        $this->postJson("{$this->base}/lernende/geschuetzt")->assertOk();
        $this->withSession($entry);
        $this->question("{$this->base}/lernende/geschuetzt");

        $this->confirm($user, $this->question("{$this->base}/lernende/geschuetzt"));
        $entry = ['auth.purpose_confirmation' => session('auth.purpose_confirmation')];
        $this->signIn('secretariat');
        $this->withSession($entry);
        $this->question("{$this->base}/lernende/geschuetzt");
    }

    public function test_formeln_bleiben_text_und_notiz_nie_in_der_datei(): void
    {
        $texts = ['=HYPERLINK("https://boese.example";"x")', '+41 44 000 00 00', '-2+3', '@SUM(A1:A9)', '<b>&"Ä\'', "\t=1+1"];
        foreach ($texts as $i => $text) {
            $student = $this->student($this->class, ['family_name' => 'Zeile'.$i, 'given_name' => $text, 'born_on' => '2015-01-01']);
            TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'special' => ['allergies' => $text]]);
            $this->giveHandoverConsent($student);
        }
        $user = $this->signIn('secretariat');
        $body = self::FULL;
        $this->confirm($user, $this->question("{$this->base}/lernende/excel", $body));
        $response = $this->postJson("{$this->base}/lernende/excel", $body)->assertOk();
        $rows = $this->rows($response);
        $allergies = array_search('Allergien', $rows[0], true);
        $this->assertSame($texts, array_column(array_slice($rows, 2), 1));
        $this->assertSame($texts, array_column(array_slice($rows, 2), $allergies));
        $this->assertNoFormula($response);

        TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id, 'family_name' => '=2+2', 'note' => 'EIGENENOTIZ']);
        $response = $this->staffFile($user);
        $this->assertSame('=2+2', $this->rows($response)[1][0]);
        $this->assertStringNotContainsString('NOTIZ', mb_strtoupper($this->assertNoFormula($response)));
    }

    private function signInAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    /** @return TestResponse<Response> */
    private function staffFile(User $user): TestResponse
    {
        $this->confirm($user, $this->question("{$this->base}/personal/excel"));

        return $this->postJson("{$this->base}/personal/excel")->assertOk();
    }

    /** @return list<list<mixed>> */
    private function export(User $user, bool $all, bool $protected): array
    {
        $body = ['all' => $all, 'protected' => $protected];
        $this->confirm($user, $this->question("{$this->base}/lernende/excel", $body));

        return $this->rows($this->postJson("{$this->base}/lernende/excel", $body)->assertOk());
    }

    private function assertNoExport(string $who): void
    {
        foreach ([['lernende/geschuetzt', []], ['lernende/excel', ['all' => false, 'protected' => false]], ['lernende/excel', self::FULL], ['personal/excel', []]] as [$path, $body]) {
            $this->assertSame(403, $this->postJson("{$this->base}/{$path}", $body)->getStatusCode(), "{$who}: {$path}");
        }
    }

    private function assertAllForbidden(string $who): void
    {
        foreach (self::PATHS as $path) {
            $this->assertSame(403, $this->postJson("{$this->base}/{$path}", self::FULL)->getStatusCode(), "{$who}: {$path}");
        }
    }

    private function assertAllNotFound(string $base): void
    {
        foreach (self::PATHS as $path) {
            $this->assertSame(404, $this->postJson("{$base}/{$path}", self::FULL)->getStatusCode(), $path);
        }
    }

    /**
     * Keine Formel im Blatt; gibt dessen XML zurück.
     *
     * @param  TestResponse<Response>  $response
     */
    private function assertNoFormula(TestResponse $response): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'liste-');
        try {
            file_put_contents($path, (string) $response->getContent());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
        } finally {
            @unlink($path);
        }
        $this->assertStringContainsString('<sheetData>', $xml);
        $this->assertDoesNotMatchRegularExpression('/<f[ >]/', $xml);

        return $xml;
    }

    /** @param  array<string, bool>  $body */
    private function question(string $path, array $body = []): string
    {
        return (string) $this->postJson($path, $body)->assertStatus(423)->assertDontSee(self::AHV)->json('url');
    }

    private function confirm(User $user, string $url): void
    {
        $user->refresh()->forceFill(['two_factor_last_step' => null])->save();
        $this->postJson($url, ['code' => Totp::code((string) $user->two_factor_secret)])->assertNoContent();
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<list<mixed>>
     */
    private function rows(TestResponse $response): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'liste-');
        try {
            file_put_contents($path, (string) $response->getContent());
            $reader = new Reader;
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_values($row->toArray());
                }
            }
            $reader->close();

            return $rows;
        } finally {
            @unlink($path);
        }
    }

    /** @return Collection<int, array<string, mixed>> */
    private function events(string $action): Collection
    {
        return DB::table('security_events')->where('action', $action)->orderBy('id')->pluck('details')->map(fn (string $d): array => (array) json_decode($d, true));
    }

    private function klass(SendingMunicipality $municipality, string $name): TransitionClass
    {
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $municipality->id]);

        return TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => $name]);
    }

    /** @param  array<string, mixed>  $data */
    private function student(TransitionClass $class, array $data): TransitionStudent
    {
        return TransitionStudent::factory()->create(['transition_class_id' => $class->id] + $data);
    }
}
