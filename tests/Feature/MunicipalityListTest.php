<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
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
use App\Transition\RoundStatus;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Lernende und Personal einer Schulgemeinde als Tabelle (#1029, U187, Auflagen 2630–2643). Nur erfundene Daten. */
final class MunicipalityListTest extends TestCase
{
    use RefreshDatabase;

    private const AHV = '756.1234.5678.97';

    private const ALLERGY = 'GEHEIMALLERGIE';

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
                ->assertJsonPath('rows.0.social_security_number', self::AHV)->assertJsonPath('rows.0.allergies', self::ALLERGY)->assertJsonPath('rows.0.isr', 'Ja')
                ->assertJsonMissingPath('rows.0.family_name');
            // eingelöst
            $this->question("{$this->base}/lernende/geschuetzt");
        }
        $this->assertCount(2, $this->events('social_security_numbers.read'));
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
        $this->assertSame(self::AHV, $row[array_search('AHV-Nummer', $head, true)]);
        $this->assertSame(self::ALLERGY, $row[array_search('Allergien', $head, true)]);
        $this->assertContains('Adresse', $head);

        $exported = $this->events('student_lists.exported');
        $this->assertSame(['main', 'all'], $exported->pluck('scope')->all());
        $this->assertSame([false, true], $exported->pluck('protected')->all());
        $this->assertCount(1, $this->events('social_security_numbers.read'));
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

        $this->signIn('secretariat');
        $response = $this->postJson("{$this->base}/personal")->assertOk()->assertDontSee('FREMDNOTIZ')->assertDontSee('AMTSNOTIZ')->assertDontSee('AMTSTHEMA')->assertSee('EIGENENOTIZ');
        $this->assertSame(['Amt', 'Kopf', 'Lehr', 'Zuzug'], array_column($response->json('rows'), 'family_name'));
        $this->assertSame(['Schulverwaltung', 'Schulleitung', 'Klassenlehrperson', 'Klassenlehrperson'], array_column($response->json('rows'), 'role'));
        $response->assertJsonPath('rows.2.access', 'eingeladen')->assertJsonPath('rows.2.students', 1)->assertJsonPath('rows.3.access', 'kein Zugang');

        $rows = $this->rows($this->postJson("{$this->base}/personal/excel")->assertOk());
        $this->assertNotContains('Notiz', $rows[0]);
        $this->assertStringNotContainsString('NOTIZ', (string) json_encode($rows));
        $this->assertCount(5, $rows);
        $this->assertCount(1, $this->events('municipality_staff.exported'));

        $this->withSession([TwoFactor::SESSION_CONFIRMED => TwoFactor::staleAt()])->postJson("{$this->base}/personal/excel")->assertStatus(423);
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
