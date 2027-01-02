<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Primar\StudentsController;
use App\Models\DeliveredStudent;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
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
use App\Retention\Categories\PersonalCategory;
use App\Retention\RetentionCatalog;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Import\ImportFields;
use App\Transition\Process\NotEnteringService;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Listen der Primarschulgemeinde bis zum Abschluss ihrer Lieferung (#1031, DB-Standard RS12, Auflagen 2698–2707): Sie zeigen nur, was die
 * Gemeinde selbst geliefert hat. Alle Namen, Adressen und Nummern sind erfunden.
 */
final class DeliveryListTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    private SendingSchool $school;

    private TransitionClass $class;

    private User $office;

    private MunicipalityDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.office_email' => 'sekretariat@sek.example', 'registry.teacher_email.allowed_domains' => []]);
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'contact_email' => 'schulverwaltung@beispielhausen.example']);
        $this->school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id, 'name' => 'Schulhaus Lindenhof']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6a']);
        $this->office = $this->officeOf($this->municipality, 'p.meier@beispielhausen.example');
        $this->delivery = $this->deliveryOf($this->municipality, $this->office);
        $this->enter($this->office);
    }

    private function officeOf(SendingMunicipality $municipality, string $email): User
    {
        $office = User::factory()->withTwoFactor()->make(['email' => $email, 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();

        return $office;
    }

    private function deliveryOf(SendingMunicipality $municipality, User $office): MunicipalityDelivery
    {
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $office->id])->save();

        return $delivery;
    }

    private function enter(User $user): void
    {
        $this->flushSession()->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function url(string $path = ''): string
    {
        return '/primar/einschulungen/'.$this->round->id.$path;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function child(array $overrides = []): array
    {
        return $overrides + [
            'family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'born_on' => '2015-04-12', 'external_ref' => 'E-1001',
            'nationality_code' => 'Schweiz', 'first_language_code' => 'Deutsch', 'street_address' => 'Erfundenweg 3',
            'postal_code' => '9999', 'locality' => 'Beispielhausen', 'phone' => '000 000 00 00',
            'class_id' => $this->class->id,
            'guardians' => [
                ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'eva.sonnenberg@familie.example', 'mobile_phone' => '000 111 22 33'],
            ],
        ];
    }

    private function record(): TransitionStudent
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();

        return TransitionStudent::query()->sole();
    }

    /** @param  array<string, mixed>  $overrides */
    private function change(TransitionStudent $student, array $overrides = []): void
    {
        $this->put($this->url('/kinder/'.$student->id), $this->child($overrides + ['lock_version' => $student->refresh()->lock_version]))->assertSessionHasNoErrors();
    }

    private function list(string $kind = 'lernende'): TestResponse
    {
        return $this->postJson($this->url('/listen/'.$kind));
    }

    /** @return array<string, string|null> */
    private function row(): array
    {
        $rows = $this->list()->assertOk()->json('rows');
        $this->assertCount(1, $rows);

        return $rows[0];
    }

    private function import(string $content): void
    {
        $location = (string) $this->post($this->url('/liste'), ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content)])->assertRedirect()->headers->get('Location');
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertRedirect();
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_erfasstes_kind_steht_in_der_liste_ohne_geschuetzte_angaben(): void
    {
        $student = $this->record();
        $response = $this->list()->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $row = $response->json('rows.0');
        $this->assertSame(
            ['Sonnenberg', 'Lia', '2015-04-12', '6a', 'Schulhaus Lindenhof', 'Erfundenweg 3', 'Sonnenberg Eva', '000 111 22 33', 'eva.sonnenberg@familie.example'],
            [$row['family_name'], $row['given_name'], $row['born_on'], $row['class'], $row['school'], $row['street_address'], $row['guardian1_name'], $row['guardian1_mobile_phone'], $row['guardian1_email']],
        );
        $this->assertNotSame($student->id, $row['id']);
        $this->assertStringNotContainsString($student->id, (string) $response->getContent());
        $keys = implode(' ', array_column($response->json('columns'), 'key'));
        foreach (['social_security', 'nationality', 'language', 'origin', 'isr', 'remark', 'authority', 'status', 'missing', 'protected', 'withheld'] as $word) {
            $this->assertStringNotContainsString($word, $keys);
        }
        // auch gespeichert steht davon nichts, und der Inhalt ist verschlüsselt
        $payload = DeliveredStudent::query()->sole()->payload;
        $this->assertSame([], array_intersect(array_keys($payload), ['nationality_code', 'first_language_code', 'social_security_number', 'isr', 'guardian1_authority']));
        $this->assertStringNotContainsString('Sonnenberg', (string) DB::table('delivered_students')->value('payload'));
    }

    public function test_arbeit_der_sek_aendert_die_antwort_nicht(): void
    {
        $student = $this->record();
        $before = $this->list()->getContent();
        $student->fill(['family_name' => 'Talweg', 'phone' => '000 999 99 99', 'street_address' => 'Anderswo 1'])->save();
        TransitionGuardian::query()->sole()->fill(['email' => 'neu@familie.example', 'last_name' => 'Talweg'])->save();
        $student->guardians()->create(['position' => 2, 'relationship_type' => 'father', 'last_name' => 'Ergänzt', 'first_name' => 'Max']);
        $this->class->fill(['name' => '6x'])->save();
        // ein Kind der Sek in derselben Gemeinde fehlt ohne Hinweis
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $this->assertSame($before, $this->list()->getContent());

        app(NotEnteringService::class)->mark($student->refresh());
        $this->assertSame($before, $this->list()->getContent());
        $this->assertSame(1, DeliveredStudent::query()->count());
    }

    public function test_eingaben_der_gemeinde_aendern_nur_was_sie_eingibt(): void
    {
        $student = $this->record();
        $student->fill(['phone' => '000 999 99 99'])->save();
        $this->change($student, ['street_address' => 'Neuweg 7', 'phone' => '']);
        $row = $this->row();
        $this->assertSame(['Neuweg 7', '000 000 00 00'], [$row['street_address'], $row['phone']]);

        // Umbenennen, umteilen, Klasse löschen
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6b', 'school_id' => $this->school->id, 'lock_version' => $this->class->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->put($this->url('/schulhaeuser/'.$this->school->id), ['name' => 'Schulhaus Birkenhof', 'lock_version' => $this->school->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(['6b', 'Schulhaus Birkenhof'], [$this->row()['class'], $this->row()['school']]);
        $second = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6c']);
        $student->refresh()->forceFill(['transition_class_id' => null])->save();   // die Sek nimmt es aus der Klasse: in der Liste unverändert
        $this->assertSame('6b', $this->row()['class']);
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$student->id], 'class_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame('6c', $this->row()['class']);

        // Person entfernen und eine andere erfassen: nichts von der ersten bleibt
        $this->change($student, ['class_id' => $second->id, 'guardians' => [['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max']]]);
        $row = $this->row();
        $this->assertSame(['Sonnenberg Max', null, null], [$row['guardian1_name'], $row['guardian1_email'], $row['guardian1_mobile_phone']]);
        $this->change($student, ['class_id' => $second->id, 'guardians' => []]);
        $this->assertNull($this->row()['guardian1_name']);
    }

    public function test_geloeschtes_kind_verschwindet(): void
    {
        $student = $this->record();
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasNoErrors();
        $this->list()->assertOk()->assertJsonCount(0, 'rows');
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_klasse_allein_legt_keinen_eintrag_an(): void
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$student->id], 'class_id' => $this->class->id])->assertSessionHasNoErrors();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['gender' => 'female']);
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_bista_nachtrag_kommt_ohne_ahv_nummer_herkunft_und_sprache_dazu(): void
    {
        $this->post($this->url('/kinder'), $this->child(['nationality_code' => '']))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['gender' => 'female', 'nationality_code' => 'Portugal', 'social_security_number' => $ahv, 'isr' => 'no'])->assertSessionHasNoErrors();
        $this->assertSame('weiblich', $this->row()['gender']);
        $payload = (string) json_encode(DeliveredStudent::query()->sole()->payload);
        $this->assertStringNotContainsString($ahv, $payload);
        $this->assertStringNotContainsString('PT', $payload);
    }

    public function test_import_der_gemeinde_schreibt_und_ein_zweiter_fuellt_nur_leeres(): void
    {
        $head = 'Name;Vorname;Geburtsdatum;Strasse;PLZ;Ort;Telefon;Nationalität;AHV-Nummer;Name Mutter;Vorname Mutter';
        $ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->import("{$head}\r\nNeuimport;Lou;12.03.2015;Erfundenweg 1;9999;Beispielhausen;;Portugal;{$ahv};Neuimport;Eva\r\n");
        $this->assertSame(['Neuimport', 'Erfundenweg 1', null], [$this->row()['family_name'], $this->row()['street_address'], $this->row()['phone']]);
        $this->assertStringNotContainsString($ahv, (string) json_encode(DeliveredStudent::query()->sole()->payload));

        // die Sek hat die Nummer schon ergänzt; die Gemeinde liefert sie nach: Ihre Liste zeigt ihre Nummer
        TransitionStudent::query()->sole()->fill(['phone' => '000 999 99 99'])->save();
        $this->import("{$head}\r\nNeuimport;Lou;12.03.2015;Anderer Weg 2;8888;Anderswo;000 222 33 44;;;Neuimport;Eva\r\n");
        $row = $this->row();
        $this->assertSame(['Erfundenweg 1', '9999', '000 222 33 44'], [$row['street_address'], $row['postal_code'], $row['phone']]);
        $this->assertSame('000 999 99 99', TransitionStudent::query()->sole()->phone);
    }

    public function test_import_folgt_klasse_person_und_eigenem_namen(): void
    {
        $head = 'Name;Vorname;Geburtsdatum;Telefon;Schulhaus;Klasse;Name Mutter;Vorname Mutter;E-Mail Mutter;Name Vater;Vorname Vater';
        $this->import("{$head}\r\nNeuimport;Lou;12.03.2015;;schulhaus lindenhof;6A;Neuimport;Eva;;;\r\n");
        $this->assertSame(['6a', 'Schulhaus Lindenhof'], [$this->row()['class'], $this->row()['school']]);
        // die Sek benennt um, danach die Gemeinde: Die Liste folgt ihr
        $this->class->refresh()->fill(['name' => '6x'])->save();
        $this->assertSame('6a', $this->row()['class']);
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6b', 'school_id' => $this->school->id, 'lock_version' => $this->class->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('6b', $this->row()['class']);

        // die Sek korrigiert den Vornamen; die zweite Datei nennt die Mutter auf dem anderen Platz
        $student = TransitionStudent::query()->sole();
        $entry = DeliveredStudent::query()->sole();
        $student->fill(['given_name' => 'Louise'])->save();
        DeliveryFields::record(fn () => DeliveredState::recording($this->round->id, $this->municipality->id)?->repeated($student, [
            'family_name' => 'Neuimport', 'given_name' => 'Lou', 'born_on' => '2015-03-12', 'phone' => '000 222 33 44', 'class' => '6z',
            'guardian1_last_name' => 'Neuimport', 'guardian1_first_name' => 'Max', 'guardian2_last_name' => 'Neuimport', 'guardian2_first_name' => 'Eva', 'guardian2_email' => 'eva@familie.example',
        ]));
        $row = $this->row();
        $this->assertSame(['000 222 33 44', '6b', 'Neuimport Eva', 'eva@familie.example', null], [$row['phone'], $row['class'], $row['guardian1_name'], $row['guardian1_email'], $row['guardian2_name']]);

        // ein anderes Kind füllt nichts
        DeliveryFields::record(fn () => DeliveredState::recording($this->round->id, $this->municipality->id)?->repeated($student, ['family_name' => 'Anders', 'given_name' => 'Lou', 'born_on' => '2015-03-12', 'locality' => 'Anderswo']));
        $this->assertSame($entry->refresh()->payload['phone'], '000 222 33 44');
        $this->assertNull($this->row()['locality']);

        $this->delete($this->url('/klassen/'.$this->class->id))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$this->row()['class'], $this->row()['school']]);
    }

    public function test_erneuter_import_zu_bestehenden_kindern(): void
    {
        $head = 'Name;Vorname;Geburtsdatum;Telefon;Schulhaus;Klasse;Name Mutter;Vorname Mutter;Externe ID';
        // von der Sek erfasst und in eine andere Klasse eingeteilt: Die Liste nennt die gelieferte Klasse und folgt ihr
        $other = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6c']);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $other->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id,
            'family_name' => 'Neuimport', 'given_name' => 'Lou', 'born_on' => '2015-03-12', 'external_ref' => 'E-77', 'phone' => null]);
        $this->import("{$head}\r\nNeuimport;Lou;12.03.2015;;Schulhaus Lindenhof;6a;Neuimport;Eva;E-77\r\n");
        $this->assertSame('6a', $this->row()['class']);
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6b', 'school_id' => $this->school->id, 'lock_version' => $this->class->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('6b', $this->row()['class']);

        // die Gemeinde übernimmt die Korrektur der Sek in ihre Datei
        $student->refresh()->fill(['given_name' => 'Louise'])->save();
        $this->assertSame('Lou', $this->row()['given_name']);
        $this->import("{$head}\r\nNeuimport;Louise;12.03.2015;000 222 33 44;Schulhaus Lindenhof;6b;Neuimport;Eva;E-77\r\n");
        $this->assertSame(['Louise', '000 222 33 44', '6b'], [$this->row()['given_name'], $this->row()['phone'], $this->row()['class']]);
    }

    public function test_zweite_person_rueckt_nach(): void
    {
        $student = $this->record();
        $max = ['relationship' => 'father', 'last_name' => 'Talweg', 'first_name' => 'Max', 'email' => 'max.talweg@familie.example'];
        $this->change($student, ['guardians' => [$this->child()['guardians'][0], $max]]);
        $this->assertSame('Talweg Max', $this->row()['guardian2_name']);
        $this->change($student, ['guardians' => [$max]]);
        $row = $this->row();
        $this->assertSame(['Talweg Max', 'max.talweg@familie.example', null, null], [$row['guardian1_name'], $row['guardian1_email'], $row['guardian1_mobile_phone'], $row['guardian2_name']]);
    }

    public function test_umbenennen_stellt_entfernte_kontakte_nicht_wieder_her(): void
    {
        $student = $this->record();
        $student->forceFill(['contact_protected_at' => now()])->save();
        $done = false;
        // «nicht eintretend» läuft an, nachdem das Umbenennen die Einträge gesucht hat
        DB::listen(function ($query) use (&$done, $student): void {
            if (! $done && str_starts_with($query->sql, 'select "id" from "delivered_students"')) {
                $done = true;
                DeliveredState::keepProtection($student->id);
            }
        });
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6b', 'school_id' => $this->school->id, 'lock_version' => $this->class->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertTrue($done);
        $payload = DeliveredStudent::query()->sole()->payload;
        $this->assertSame(['6b', true, false], [$payload['class'], $payload['contacts_withheld'] ?? null, isset($payload['street_address'])]);
    }

    public function test_meldung_beim_aendern_einer_person_ist_bei_jedem_vermerk_gleich(): void
    {
        $student = $this->record();
        $guardian = TransitionGuardian::query()->sole();
        $access = (new ParentAccess)->forceFill(['transition_student_id' => $student->id, 'transition_guardian_id' => $guardian->id]);
        $access->save();
        foreach (['student', 'guardian', 'access'] as $mark) {
            $student->refresh()->forceFill(['contact_protected_at' => $mark === 'student' ? now() : null])->save();
            $guardian->refresh()->forceFill(['no_delivery_at' => $mark === 'guardian' ? now() : null])->save();
            $access->refresh()->forceFill(['no_access_at' => $mark === 'access' ? now() : null])->save();
            $this->assertNull($this->row()['street_address'], $mark);
            $this->put($this->url('/kinder/'.$student->id), $this->child(['guardians' => [], 'lock_version' => $student->refresh()->lock_version]))
                ->assertSessionHasErrors(['student' => StudentsController::GUARDIAN_COMPLETED]);
        }
    }

    public function test_loeschfrist_entfernt_die_kopie(): void
    {
        $student = $this->record();
        $erase = new \ReflectionMethod(PersonalCategory::class, 'erase');
        $erase->invoke(app(PersonalCategory::class), $student, CarbonImmutable::now());
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_neue_frist_nach_dem_ablauf_zeigt_frueheres_nicht(): void
    {
        $this->record();
        $this->delivery->refresh()->forceFill(['due_on' => now()->subDays(40)->toDateString()])->save();
        app(MunicipalityDeliveries::class)->changeDue($this->office, $this->delivery->refresh(), now()->addDays(5));
        $this->assertSame(0, DeliveredStudent::query()->count());
        $this->list()->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_ohne_eingabe_der_gemeinde_entsteht_nichts(): void
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $this->assertNull(DeliveredState::recording($this->round->id, $this->municipality->id));
        $student->fill(['phone' => '000 999 99 99'])->save();
        $this->list()->assertOk()->assertJsonCount(0, 'rows');

        // ausgeschaltet: Die Erfassung geht, die Kopie nicht
        config(['registry.features.delivery_lists' => false]);
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_schutz_leert_die_kontakte_in_liste_und_seite_ohne_hinweis(): void
    {
        $student = $this->record();
        $student->forceFill(['contact_protected_at' => now()])->save();
        $response = $this->list();
        $row = $response->json('rows.0');
        $this->assertSame(['Sonnenberg', '6a', 'Sonnenberg Eva'], [$row['family_name'], $row['class'], $row['guardian1_name']]);
        foreach (['street_address', 'postal_code', 'locality', 'phone', 'guardian1_email', 'guardian1_mobile_phone', 'guardian1_address'] as $key) {
            $this->assertNull($row[$key], $key);
        }
        $this->assertStringNotContainsString('chutz', (string) $response->getContent());
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.values.street_address', null)->where('student.values.phone', null)->where('student.guardians.0.email', null))
            ->assertDontSee('Erfundenweg 3');

        // die Seite speichert leere Felder: Der Bestand verliert nichts
        $this->change($student, ['street_address' => '', 'postal_code' => '', 'locality' => '', 'phone' => '']);
        $this->assertSame('Erfundenweg 3', $student->refresh()->street_address);
        // aus der Kopie sind sie entfernt und kehren nach dem Aufheben nicht zurück (Auflage 2725)
        $student->forceFill(['contact_protected_at' => null])->save();
        $this->assertNull($this->row()['street_address']);
    }

    public function test_schutz_ueberdauert_nicht_eintretend_und_die_entfernte_person(): void
    {
        $student = $this->record();
        $guardian = TransitionGuardian::query()->sole();
        $access = ParentAccess::query()->where('transition_guardian_id', $guardian->id)->first() ?? new ParentAccess;
        $access->forceFill(['transition_student_id' => $student->id, 'transition_guardian_id' => $guardian->id, 'no_access_at' => now()])->save();
        $this->assertNull($this->row()['street_address']);
        app(NotEnteringService::class)->mark($student->refresh());
        $row = $this->row();
        $this->assertSame(['Sonnenberg', null, null, null], [$row['family_name'], $row['street_address'], $row['phone'], $row['guardian1_email']]);
        $this->assertStringNotContainsString('Erfundenweg', (string) json_encode(DeliveredStudent::query()->sole()->payload));
    }

    public function test_ende_der_lieferung_sperrt_und_loescht(): void
    {
        $student = $this->record();
        $student->forceFill(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->save();
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
        $this->post($this->url('/abschliessen'))->assertSessionHasNoErrors();
        $this->assertSame(0, DeliveredStudent::query()->count());
        $this->list()->assertNotFound();
        $this->list('personal')->assertNotFound();
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page->where('lists', []));

        // wieder geöffnet: Früheres erscheint nicht
        $run = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        MunicipalityDeliveries::reopenAfterImport($run, $this->office);
        $this->list()->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_ablauf_sperrt_sofort_und_der_taegliche_lauf_loescht(): void
    {
        $this->record();
        $this->travelTo($this->delivery->due_on->copy()->addDays(31)->startOfDay());
        $this->enter($this->office);
        $this->list()->assertNotFound();
        $this->assertSame(1, DeliveredStudent::query()->count());
        $this->artisan('registry:lieferungen-abschliessen')->assertSuccessful();
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_abgleich_loescht_auch_nach_ruecksicherung_archiv_und_ausschalten(): void
    {
        $this->record();
        $this->assertSame(0, DeliveredState::sweep());
        $copy = (array) DB::table('delivered_students')->first();
        $delivery = DB::table('municipality_deliveries');
        $municipality = DB::table('sending_municipalities');
        foreach ([
            fn () => $delivery->update(['delivered_at' => now(), 'completed_at' => now()]),
            fn () => $delivery->update(['ended_at' => now()]),
            fn () => $municipality->update(['archived_at' => now()]),
            fn () => config(['registry.features.delivery_lists' => false]),
        ] as $end) {
            $end();
            $this->assertSame(1, DeliveredState::sweep());
            DB::table('delivered_students')->insert($copy);
            $delivery->update(['ended_at' => null, 'completed_at' => null]);
            $municipality->update(['archived_at' => null]);
        }
    }

    public function test_ende_der_einschulung_andere_gemeinde_und_loeschfrist(): void
    {
        $student = $this->record();
        $copy = (array) DB::table('delivered_students')->first();
        MunicipalityDeliveries::endRound($this->round);
        $this->assertSame(0, DeliveredStudent::query()->count());

        DB::table('delivered_students')->insert($copy);
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf']);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $other->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6z']);
        $student->forceFill(['transition_class_id' => $class->id])->save();
        $this->assertSame(0, DeliveredStudent::query()->count());

        DB::table('delivered_students')->insert($copy);
        $this->assertContains('delivered_students', RetentionCatalog::all()['personal']['tables']);
        $student->delete();
        $this->assertSame(0, DeliveredStudent::query()->count());
    }

    public function test_fremde_gemeinde_und_ausgeschaltet_ergeben_404(): void
    {
        $this->record();
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
        $office = $this->officeOf($other, 'office@musterdorf.example');
        $this->enter($office);
        $this->list()->assertNotFound();
        $this->deliveryOf($other, $office);
        $this->list()->assertOk()->assertJsonCount(0, 'rows');

        $this->enter($this->office);
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page->where('lists', [['id' => $this->round->id, 'name' => $this->round->name, 'classes' => [], 'rights' => [], 'releasable' => true]]));
        config(['registry.features.delivery_lists' => false]);
        $this->list()->assertNotFound();
        $this->list('personal')->assertNotFound();
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page->where('lists', null));
    }

    public function test_abruf_steht_mit_allen_kindern_im_protokoll_oder_gibt_nichts_aus(): void
    {
        $students = TransitionStudent::factory()->count(101)->create(['transition_class_id' => $this->class->id, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        foreach ($students as $student) {
            (new DeliveredStudent)->forceFill(['municipality_delivery_id' => $this->delivery->id, 'transition_student_id' => $student->id, 'payload' => ['family_name' => 'Erfunden']])->save();
        }
        $this->list()->assertOk()->assertJsonCount(101, 'rows');
        $events = DB::table('security_events')->where('action', 'delivery_lists.students_read')->pluck('details')->map(fn (string $d): array => (array) json_decode($d, true));
        $this->assertCount(2, $events);
        $this->assertCount(1, $events->pluck('read_id')->unique());
        $this->assertEqualsCanonicalizing($students->modelKeys(), $events->pluck('student_ids')->flatten()->all());
        $this->assertStringNotContainsString('Erfunden', (string) $events->toJson());

        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'security_events')) {
                throw new \RuntimeException('Protokoll nicht erreichbar');
            }
        });
        $this->assertStringNotContainsString('Erfunden', (string) $this->list()->assertStatus(500)->getContent());
    }

    public function test_personal_zeigt_nur_die_eigenen_personen(): void
    {
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf']);
        $teacher = fn (SendingMunicipality $m, string $family, string $email): TransitionTeacher => TransitionTeacher::query()->create([
            'transition_round_id' => $this->round->id, 'sending_municipality_id' => $m->id, 'family_name' => $family, 'given_name' => 'Anna', 'email' => $email,
        ]);
        $own = $teacher($this->municipality, 'Blum', 'a.blum@beispielhausen.example');
        $foreign = $teacher($other, 'Fremd', 'a.fremd@musterdorf.example');
        foreach ([$own, $foreign] as $t) {
            TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $t->id]);
        }
        SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'given_name' => 'Hanna', 'family_name' => 'Hausleitung', 'email' => 'leitung@beispielhausen.example']);
        $response = $this->list('personal')->assertOk();
        $rows = collect($response->json('rows'))->keyBy('role');
        $this->assertSame(['Blum', '6a', 'Schulhaus Lindenhof'], [$rows['Klassenlehrperson']['family_name'], $rows['Klassenlehrperson']['classes'], $rows['Klassenlehrperson']['school']]);
        $this->assertSame('Hausleitung', $rows['Schulleitung']['family_name']);
        $this->assertSame($this->office->email, $rows['Schulverwaltung']['email']);
        $this->assertCount(3, $response->json('rows'));
        $this->assertStringNotContainsString('remd', (string) $response->getContent());
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery_lists.staff_read')->count());
    }

    public function test_auskunft_nennt_den_gelieferten_stand(): void
    {
        $student = $this->record();
        $this->change($student, ['guardians' => [
            ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'eva.sonnenberg@familie.example'],
            ['relationship' => 'father', 'last_name' => 'Talweg', 'first_name' => 'Max', 'email' => 'max.talweg@familie.example'],
        ]]);
        $admin = User::factory()->create(['role' => 'admin']);
        $delivered = function (array $report): string {
            $category = collect($report['categories'])->firstWhere('key', 'delivered');
            $this->assertNotNull($category);

            return (string) json_encode($category['entries'], JSON_UNESCAPED_UNICODE);
        };
        [$eva, $max] = $student->guardians()->orderBy('position')->get()->all();
        $own = $delivered(SubjectAccessReport::forStudent($admin, $student->refresh(), 'guardian_1', 'AUS-1', false));
        $this->assertStringContainsString('Erfundenweg 3', $own);
        $this->assertStringContainsString('eva.sonnenberg@familie.example', $own);
        $this->assertStringNotContainsString('Talweg', $own);
        $child = $delivered(SubjectAccessReport::forStudent($admin, $student, SubjectAccessReport::REQUESTER_STUDENT, 'AUS-1', false));
        $this->assertStringContainsString('Erfundenweg 3', $child);
        $this->assertStringNotContainsString('familie.example', $child);
        $person = $delivered(SubjectAccessReport::forGuardian($admin, $student, $max, 'AUS-1'));
        $this->assertStringContainsString('max.talweg@familie.example', $person);
        $this->assertStringNotContainsString('Sonnenberg', $person);

        // Plätze in der Kopie vertauscht: eigene Angaben nach Name, die andere Person ohne falsche Beschriftung
        $entry = DeliveredStudent::query()->sole();
        $swapped = [];
        foreach ($entry->payload as $key => $value) {
            $swapped[strtr($key, ['guardian1_' => 'guardian2_', 'guardian2_' => 'guardian1_'])] = $value;
        }
        $entry->forceFill(['payload' => $swapped])->save();
        $own = $delivered(SubjectAccessReport::forStudent($admin, $student->refresh(), 'guardian_1', 'AUS-1', false));
        $this->assertStringContainsString('eva.sonnenberg@familie.example', $own);
        $this->assertStringNotContainsString('max.talweg', $own);
        $this->assertStringNotContainsString('gesuchstellende', $own);

        // die Sek korrigiert den Namen: Hinweis statt «Keine Angaben»
        $max->fill(['last_name' => 'Talweger'])->save();
        $this->assertStringContainsString('anderem Namen', $delivered(SubjectAccessReport::forGuardian($admin, $student->refresh(), $max, 'AUS-1')));

        $student->forceFill(['contact_protected_at' => now()])->save();
        $this->assertStringNotContainsString('Erfundenweg', $delivered(SubjectAccessReport::forStudent($admin, $student, 'guardian_1', 'AUS-1', false)));
    }

    /** Jede Eingabe der Gemeinde läuft über `ManualEntry::write`; kommt eine neue dazu, muss sie die Kopie mitführen (Auflage 2700). */
    public function test_alle_eingaben_der_gemeinde_sind_bekannt(): void
    {
        $calls = [];
        foreach (glob(app_path('Http/Controllers/Primar/*.php')) ?: [] as $file) {
            $count = substr_count((string) file_get_contents($file), 'entry->write(');
            if ($count > 0) {
                $calls[basename($file, '.php')] = $count;
            }
        }
        $this->assertSame(['ClassesController' => 10, 'SchoolHeadsController' => 3, 'StudentsController' => 5], $calls);
    }
}
