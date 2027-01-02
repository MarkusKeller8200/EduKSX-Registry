<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Primar\StudentsController;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\GuardianAuthority;
use App\Transition\GuardianTwins;
use App\Transition\Import\ImportFields;
use App\Transition\Manual\ManualEntry;
use App\Transition\Process\NotEnteringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RestrictsStudents;
use Tests\TestCase;

/**
 * Sicht der Primarverwaltung (#322 Paket 5c, DB-Standard RS9, Auflagen 1421, 1433–1435): nur selbst erfasste, unveränderte
 * Angaben, bis die Lieferung abgeschlossen ist oder nach der Frist selbsttätig schliesst. Alle Namen sind erfunden.
 */
final class PrimaryDeliverySightTest extends TestCase
{
    use RefreshDatabase, RestrictsStudents;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    private SendingMunicipality $other;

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
        $this->other = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterdorf', 'contact_email' => 'info@musterdorf.example']);
        $this->school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id, 'name' => 'Schulhaus Lindenhof']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6a']);
        $this->office = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $this->office->forceFill(['sending_municipality_id' => $this->municipality->id, 'last_login_on' => today()])->save();
        $this->delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $this->delivery->forceFill([
            'due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $this->office->id,
        ])->save();
        $this->actingAs($this->office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function url(string $path = ''): string
    {
        return '/primar/einschulungen/'.$this->round->id.$path;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed> erfundenes Kind
     */
    private function child(array $overrides = []): array
    {
        return $overrides + [
            'family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'born_on' => '2015-04-12', 'external_ref' => 'E-1001',
            'nationality_code' => 'Schweiz', 'first_language_code' => 'Deutsch', 'street_address' => 'Erfundenweg 3',
            'postal_code' => '9999', 'locality' => 'Beispielhausen', 'phone' => '000 000 00 00',
            'class_id' => $this->class->id,
            'guardians' => [
                ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'Eva.Sonnenberg@familie.example', 'mobile_phone' => '000 111 22 33'],
            ],
        ];
    }

    private function record(): TransitionStudent
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();

        return TransitionStudent::query()->sole();
    }

    /** Eingabe mit dem aktuellen Stand der Sperre. */
    private function change(TransitionStudent $student, array $overrides = []): TestResponse
    {
        return $this->put($this->url('/kinder/'.$student->id), $this->child($overrides + ['lock_version' => $student->refresh()->lock_version]));
    }

    public function test_selbst_erfasstes_ist_sichtbar_bis_es_jemand_aendert(): void
    {
        $student = $this->record();
        $this->assertSame(DeliveryFields::STUDENT, $student->delivery_fields);
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.values.nationality_code', 'CH')->where('student.values.first_language_code', 'de')->where('student.hidden', []));

        // die Sek ändert die Nationalität und speichert die Sprache unverändert mit
        $student->fill(['nationality_code' => 'PT', 'first_language_code' => 'de'])->save();
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.values.nationality_code', null)->where('student.values.first_language_code', 'de')
            ->where('student.hidden', ['nationality_code']))->assertDontSee('"PT"', false);

        // die Gemeinde überschreibt den fremden Wert nicht und erhält ihn auch danach nicht
        $this->change($student, ['nationality_code' => 'Schweiz', 'first_language_code' => 'Portugiesisch'])->assertSessionHasNoErrors();
        $student->refresh();
        $this->assertSame(['PT', 'pt'], [$student->nationality_code, $student->first_language_code]);
        $this->assertSame(['nationality_code'], DeliveryFields::hidden($student));
    }

    public function test_von_der_sek_ergaenztes_bleibt_unsichtbar_leeres_laesst_sich_erfassen(): void
    {
        $this->post($this->url('/kinder'), $this->child(['nationality_code' => '', 'phone' => '']))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $student->fill(['nationality_code' => 'PT'])->save();
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.values.nationality_code', null)->where('student.hidden', ['nationality_code'])->where('student.values.phone', null));

        $this->change($student, ['phone' => '000 999 00 00'])->assertSessionHasNoErrors();
        $this->assertContains('phone', $student->refresh()->delivery_fields ?? []);
        $this->assertSame('PT', $student->nationality_code);
    }

    public function test_bista_nachtrag_gilt_als_selbst_erfasst_und_zeigt_die_ahv_nummer_nie(): void
    {
        $this->post($this->url('/kinder'), $this->child(['nationality_code' => '']))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['nationality_code' => 'Portugal', 'social_security_number' => $ahv])->assertSessionHasNoErrors();
        $this->assertSame($ahv, $student->refresh()->social_security_number);
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.values.nationality_code', 'PT')->where('student.hidden', []))->assertDontSee($ahv);
    }

    /** #1081, Auflage 2754: Eine gesperrte Nummer sieht für die Schulgemeinde aus wie nicht erfasst und lässt sich nicht überschreiben. */
    public function test_gesperrte_ahv_nummer_gilt_nach_dem_nachtrag_als_erledigt(): void
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $student->forceFill(['social_security_number' => $ahv])->save();
        $missing = fn (): bool => in_array('social_security_number', $this->get($this->url('/kinder'))->assertOk()->viewData('page')['props']['students'][0]['missing'], true);
        $this->assertFalse($missing());
        $this->restrictStudent($student);
        $this->assertTrue($missing());
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['social_security_number' => '756.9217.0769.85'])->assertSessionHasNoErrors();
        $this->assertFalse($missing());
        $this->assertSame([$ahv, 'supplement_ignored'], [$student->refresh()->social_security_number, $student->social_security_number_note]);
    }

    public function test_person_und_kontakt_von_der_sek_bleiben_unsichtbar_und_erhalten(): void
    {
        $student = $this->record();
        $eva = TransitionGuardian::query()->sole();
        $eva->fill(['email' => 'neu@familie.example'])->save();
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.guardians.0.first_name', 'Eva')->where('student.guardians.0.email', null)
            ->where('student.guardians.0.hidden', ['email']))->assertDontSee('neu@familie.example');
        // gleiche Person: Kontakt bleibt; ersetzen oder entfernen geht nicht
        $this->change($student)->assertSessionHasNoErrors();
        $this->assertSame('neu@familie.example', $eva->refresh()->email);
        $this->change($student, ['guardians' => []])->assertSessionHasErrors(['student' => StudentsController::GUARDIAN_COMPLETED]);

        // die Sek ändert den Namen: Die Seite zeigt nichts mehr von dieser Person
        $eva->fill(['last_name' => 'Talweg'])->save();
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('student.guardians', 0)->where('student.hidden_guardians', 1))->assertDontSee('Talweg');
        $max = ['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max'];
        $this->change($student, ['guardians' => [$max]])->assertSessionHasNoErrors();
        $this->assertSame(['Eva', 'Max'], $student->guardians()->orderBy('position')->pluck('first_name')->all());
        $this->change($student, ['guardians' => [$max, $max]])->assertSessionHasErrors('student');
        $this->assertSame(2, $student->guardians()->count());
    }

    public function test_abschluss_beendet_die_sicht_auch_wenn_die_lieferung_wieder_oeffnet(): void
    {
        $student = $this->record();
        $student->forceFill(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->save();
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
        $version = $student->refresh()->lock_version;
        $this->post($this->url('/abschliessen'))->assertSessionHasNoErrors();
        $this->assertNull($student->refresh()->delivery_fields);
        $this->assertNull(TransitionGuardian::query()->sole()->delivery_fields);
        $this->assertSame($version, $student->lock_version);
        $event = (array) json_decode((string) DB::table('security_events')->where('action', 'delivery.completed')->value('details'), true);
        $this->assertSame([false, 1], [$event['automatic'], $event['students']]);

        // Import der Sek: Nachtragen geht wieder, die Sicht bleibt zu
        $run = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        MunicipalityDeliveries::reopenAfterImport($run, $this->office);
        $this->assertNull($this->delivery->refresh()->completed_at);
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.hidden', DeliveryFields::STUDENT)->where('student.values.nationality_code', null)
            ->where('student.hidden_guardians', 1)->has('student.guardians', 0));
    }

    public function test_nach_dem_abschluss_kein_nachtrag_und_keine_zuteilung(): void
    {
        $student = TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id,
        ]);
        $this->delivery->forceFill(['delivered_at' => now(), 'completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['gender' => 'female'])->assertSessionHasErrors(['delivery' => ManualEntry::COMPLETED]);
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$student->id], 'class_id' => $this->class->id])->assertSessionHasErrors(['delivery' => ManualEntry::COMPLETED]);
        $this->assertNull($student->refresh()->transition_class_id);
        $this->assertNull($student->details);
    }

    public function test_lieferung_schliesst_nach_der_frist_selbsttaetig_auch_mit_bista_luecken(): void
    {
        $student = $this->record();
        $due = $this->delivery->due_on->copy();
        // letzter Tag der Frist
        $this->travelTo($due->copy()->addDays(30)->setTime(23, 59));
        $this->flushSession()->actingAs($this->office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($this->url('/kinder/'.$student->id))->assertOk();
        $this->artisan('registry:lieferungen-abschliessen')->assertSuccessful();
        $this->assertNull($this->delivery->refresh()->completed_at);

        // danach sofort gesperrt, auch vor dem Lauf
        $this->travelTo($due->copy()->addDays(31)->startOfDay());
        $this->flushSession()->actingAs($this->office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($this->url('/kinder/'.$student->id))->assertRedirect($this->url('/kinder'))->assertSessionHasErrors(['delivery' => ManualEntry::EXPIRED]);
        $this->change($student)->assertSessionHasErrors(['delivery' => ManualEntry::EXPIRED]);
        $this->get($this->url('/liste'))->assertRedirect($this->url('/kinder'))->assertSessionHasErrors('delivery');
        $this->post($this->url('/abschliessen'))->assertSessionHasErrors('delivery');
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page->where('deliveries.0.expired', true));

        $this->artisan('registry:lieferungen-abschliessen')->expectsOutputToContain('Geschlossene Lieferungen: 1.')->assertSuccessful();
        $this->delivery->refresh();
        $this->assertNotNull($this->delivery->completed_at);
        $this->assertTrue($this->delivery->completed_automatically);
        $this->assertNull($student->refresh()->delivery_fields);
        $event = DB::table('security_events')->where('action', 'delivery.completed')->sole();
        $this->assertTrue(((array) json_decode((string) $event->details, true))['automatic']);

        // ein Import der Sek öffnet sie nicht, eine neue Frist schon; Früheres bleibt unsichtbar
        $run = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        MunicipalityDeliveries::reopenAfterImport($run, $this->office);
        $this->assertNotNull($this->delivery->refresh()->completed_at);
        app(MunicipalityDeliveries::class)->changeDue($this->office, $this->delivery, now()->addDays(5));
        $this->assertFalse($this->delivery->refresh()->isClosed());
        $this->assertSame(DeliveryFields::STUDENT, DeliveryFields::hidden($student->refresh()));
    }

    public function test_veraltete_seite_legt_keine_person_doppelt_an(): void
    {
        $student = $this->record();
        $version = $this->get($this->url('/kinder/'.$student->id))->viewData('page')['props']['student']['guardians_version'];
        TransitionGuardian::query()->sole()->fill(['last_name' => 'Talweg'])->save();
        $this->change($student, ['guardians_version' => $version])->assertSessionHasErrors(['delivery' => ManualEntry::STALE]);
        $this->assertSame(1, $student->guardians()->count());
        // ergänzte Angaben der Sek gehen nicht mit dem Kind verloren
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors('student');
    }

    public function test_nachtrag_ueberschreibt_inzwischen_ergaenztes_nicht(): void
    {
        $this->post($this->url('/kinder'), $this->child(['nationality_code' => '']))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        // die Sek ergänzt, nachdem die Anfrage das Kind geladen hat, aber vor der Sperre der Lieferung
        $done = false;
        DB::listen(function ($query) use (&$done, $student): void {
            if (! $done && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'municipality_deliveries')) {
                $done = true;
                TransitionStudent::query()->findOrFail($student->id)->fill(['nationality_code' => 'PT'])->save();
            }
        });
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['nationality_code' => 'Schweiz'])->assertSessionHasErrors('bista');
        $this->assertTrue($done);
        $this->assertSame('PT', $student->refresh()->nationality_code);
    }

    public function test_nicht_eintretend_bleibt_verborgen(): void
    {
        $student = $this->record();
        $student->forceFill(['not_entering_at' => now()])->save();
        $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.missing', [])->missing('students.0.not_entering'));
    }

    public function test_offener_import_nach_der_frist_laesst_sich_nur_verwerfen(): void
    {
        $content = "Name;Vorname;Geburtsdatum;Name Mutter\r\nNeuimport;Lou;12.03.2015;Elternteil\r\n";
        $location = (string) $this->post($this->url('/liste'), ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content)])->headers->get('Location');
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->delivery->forceFill(['due_on' => now()->subDays(40)->toDateString()])->save();
        foreach (['/zuordnung', '/uebernehmen'] as $step) {
            $this->post('/primar/importe/'.$run->id.$step, ['map' => []])->assertRedirect($this->url('/kinder'))->assertSessionHasErrors(['delivery' => ManualEntry::EXPIRED]);
        }
        $this->post('/primar/importe/'.$run->id.'/verwerfen')->assertSessionHasNoErrors();
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertSame(0, $run->rows()->count());
    }

    public function test_stichtag_begrenzt_die_frist_und_neue_frist_hebt_einen_abschluss_nicht_auf(): void
    {
        $this->delivery->forceFill(['due_on' => '2027-07-20'])->save();
        $this->assertSame('2027-08-01 00:00', $this->delivery->closesAt()->format('Y-m-d H:i'));
        $this->delivery->forceFill(['due_on' => now()->subDays(40)->toDateString(), 'delivered_at' => now(), 'completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        app(MunicipalityDeliveries::class)->changeDue($this->office, $this->delivery, now()->addDays(5));
        $this->assertNotNull($this->delivery->refresh()->completed_at);

        $this->travelTo('2027-08-01 00:00:00');
        $this->expectException(ValidationException::class);
        app(MunicipalityDeliveries::class)->changeDue($this->office, $this->delivery, now()->addDays(5));
    }

    public function test_wechsel_der_gemeinde_loescht_die_vermerke(): void
    {
        $student = $this->record();
        $otherSchool = SendingSchool::factory()->create(['sending_municipality_id' => $this->other->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $otherSchool->id, 'name' => '6z']);
        $student->forceFill(['transition_class_id' => $class->id])->save();
        $this->assertSame($this->other->id, $student->refresh()->sending_municipality_id);
        $this->assertNull($student->delivery_fields);
        $this->assertNull(TransitionGuardian::query()->sole()->delivery_fields);
    }

    public function test_liste_der_gemeinde_gilt_als_selbst_erfasst_liste_der_sek_nicht(): void
    {
        $content = "Name;Vorname;Geburtsdatum;Name Mutter;Nationalität;Erstsprache\r\nNeuimport;Lou;12.03.2015;Elternteil;Portugal;Portugiesisch\r\n";
        $import = function (string $upload, string $runs, array $extra = []) use ($content): void {
            $location = (string) $this->post($upload, ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content)] + $extra)->assertRedirect()->headers->get('Location');
            $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
            $this->post($runs.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertRedirect();
            $this->post($runs.$run->id.'/uebernehmen')->assertRedirect();
        };
        $import($this->url('/liste'), '/primar/importe/');
        $student = TransitionStudent::query()->sole();
        $this->assertSame(['nationality_code', 'first_language_code'], $student->delivery_fields);
        $this->assertSame(['relationship_type', 'last_name'], TransitionGuardian::query()->sole()->delivery_fields);
        $student->guardians()->delete();
        $student->delete();

        $this->signIn('secretariat');
        $import('/verwaltung/einschulungen/'.$this->round->id.'/import', '/verwaltung/importe/', ['sending_municipality_id' => $this->municipality->id]);
        $this->assertNull(TransitionStudent::query()->sole()->delivery_fields);
        $this->assertNull(TransitionGuardian::query()->sole()->delivery_fields);
    }

    /** Einschränkung einer Person (#937, Auflage 2238): verschärfen darf die Gemeinde, lockern nur die Sekundarschule. */
    public function test_eingeschraenkte_person_nur_verschaerfen_nie_lockern_oder_entfernen(): void
    {
        $student = $this->record();
        $eva = fn (string $authority, array $more = []): array => ['guardians' => [$more + [
            'relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'Eva.Sonnenberg@familie.example', 'mobile_phone' => '000 111 22 33', 'authority' => $authority,
        ]]];
        $stored = fn (): GuardianAuthority => TransitionGuardian::query()->sole()->authority;
        $error = ['student' => StudentsController::GUARDIAN_RESTRICTED];

        $this->change($student, $eva('information'))->assertSessionHasNoErrors();
        $this->assertSame(GuardianAuthority::Information, $stored());
        $this->change($student, $eva('parental'))->assertSessionHasErrors($error);
        $this->assertSame(GuardianAuthority::Information, $stored());
        // gleiche Stufe speichern geht weiterhin, eine strengere auch
        $this->change($student, $eva('information'))->assertSessionHasNoErrors();
        $this->change($student, $eva('none'))->assertSessionHasNoErrors();
        $this->assertSame(GuardianAuthority::None, $stored());

        // Umwege: lockern, umbenennen, entfernen, ersetzen, Kind löschen und neu erfassen
        $this->change($student, $eva('information'))->assertSessionHasErrors($error);
        $this->change($student, $eva('none', ['first_name' => 'Evelyne']))->assertSessionHasErrors($error);
        $this->change($student, ['guardians' => []])->assertSessionHasErrors($error);
        $this->change($student, ['guardians' => [['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max']]])->assertSessionHasErrors($error);
        // dieselbe Person ein zweites Mal, auch in anderer Schreibweise oder mit derselben Adresse
        foreach ([['last_name' => 'Sonnenberg', 'first_name' => 'Eva'], ['last_name' => 'EVA', 'first_name' => 'Sonnen-Berg'], ['last_name' => 'Sonnenberg', 'first_name' => 'E.', 'email' => 'eva.sonnenberg@familie.example']] as $twin) {
            $guardians = [...$eva('none')['guardians'], $twin + ['relationship' => 'mother', 'authority' => 'parental']];
            $this->change($student, ['guardians' => $guardians])->assertSessionHasErrors(['student' => GuardianTwins::MESSAGE]);
        }
        $this->assertSame(1, $student->guardians()->count());
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors(['student' => StudentsController::STUDENT_LOCKED]);
        $this->assertSame(['Eva', GuardianAuthority::None], [TransitionGuardian::query()->sole()->first_name, $stored()]);
    }

    /** Setzt die Sekundarschule die Einschränkung, verrät sie keine Meldung (Auflage 2238). */
    public function test_einschraenkung_der_sek_bleibt_in_meldungen_verborgen(): void
    {
        $student = $this->record();
        TransitionGuardian::query()->sole()->fill(['authority' => GuardianAuthority::None])->save();
        $error = $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors('student');
        $this->assertStringNotContainsString(StudentsController::STUDENT_LOCKED, (string) json_encode(session('errors')?->get('student'), JSON_UNESCAPED_UNICODE));
        $error->assertRedirect();
        $this->assertSame(1, TransitionStudent::query()->count());
    }

    /** Entfernt die Sekundarschule Angaben, sieht das aus wie jede andere fremde Angabe (#905, Auflage 2401). */
    public function test_entferntes_erscheint_wie_andere_fremde_angaben(): void
    {
        $student = $this->record();
        $eva = TransitionGuardian::query()->sole();
        $student->fill(['phone' => null, 'street_address' => 'Neuweg 1'])->save();
        $eva->fill(['mobile_phone' => null])->save();
        $page = fn (): TestResponse => $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.hidden', ['street_address', 'phone'])->where('student.values.phone', null)
            ->where('student.guardians.0.hidden', ['mobile_phone'])->where('student.guardians.0.mobile_phone', null));
        $page();
        // die Gemeinde schreibt es nicht zurück
        $this->change($student, ['street_address' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, 'Neuweg 1'], [$student->refresh()->phone, $student->street_address]);
        $this->assertNull($eva->refresh()->mobile_phone);
        $page();

        // fehlt eine Pflichtangabe, verlangen Liste und Seite sie gleich
        $student->fill(['nationality_code' => null])->save();
        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page->where('student.hidden', ['street_address', 'phone']));
        $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.missing', fn ($missing): bool => collect($missing)->contains('nationality_code')));

        // erfasst die Sekundarschule wieder etwas, bleibt es verborgen; der Vermerk fällt weg
        $student->fill(['phone' => '000 777 00 00'])->save();
        $this->assertNull($student->refresh()->delivery_withheld);
        $this->assertContains('phone', DeliveryFields::hidden($student));
    }

    /** Entfernt die Sekundarschule Angaben oder eine Person, bringt eine Liste der Primarschule sie nicht zurück (#905, Auflage 2401). */
    public function test_import_der_primar_bringt_entferntes_nicht_zurueck(): void
    {
        $header = "Name;Vorname;Geburtsdatum;Strasse;PLZ;Ort;Telefon;Name Mutter;Vorname Mutter;E-Mail Mutter;Name Vater;Vorname Vater\r\n";
        $row = "Neuimport;Lou;12.03.2015;Musterweg 1;8888;Musterhausen;000 000 00 07;Neuimport;Eva;eva@familie.example;Neuimport;Max\r\n";
        $import = function (string $base, string $runs) use ($header, $row): void {
            $location = (string) $this->post($base, ['file' => UploadedFile::fake()->createWithContent('liste.csv', $header.$row)])->headers->get('Location');
            $run = ImportRun::query()->latest('id')->firstOrFail();
            $this->assertStringContainsString($run->id, $location);
            $this->post($runs.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertRedirect();
            $this->post($runs.$run->id.'/uebernehmen')->assertSessionHasNoErrors();
        };
        $import($this->url('/liste'), '/primar/importe/');
        $student = TransitionStudent::query()->sole();
        $eva = $student->guardians()->where('position', 1)->sole();
        $this->assertSame(['000 000 00 07', 'eva@familie.example'], [$student->phone, $eva->email]);
        $student->fill(['phone' => null, 'street_address' => null])->save();
        $eva->fill(['email' => null])->save();
        $student->guardians()->where('position', 2)->sole()->delete();
        $page = fn () => $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.hidden', ['street_address', 'phone'])->where('student.guardians.0.hidden', ['email'])
            ->has('student.guardians', 1)->where('student.hidden_guardians', 1)->where('student.deletable', false));
        $page();

        $import($this->url('/liste'), '/primar/importe/');
        $this->assertSame([null, null], [$student->refresh()->phone, $student->street_address]);
        $this->assertNull($eva->refresh()->email);
        $this->assertSame(1, $student->guardians()->count());
        $page();
        // ein weiteres Speichern der Sekundarschule behält den Vermerk zur Person
        $student->fill(['locality' => null])->save();
        $this->assertContains('guardian_2', $student->refresh()->delivery_withheld ?? []);

        // die Sekundarschule darf den Platz wieder belegen, der Vermerk fällt weg
        TransitionGuardian::query()->create(['transition_student_id' => $student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Neuimport', 'first_name' => 'Max']);
        $this->assertNotContains('guardian_2', $student->refresh()->delivery_withheld ?? []);
        $this->assertSame([1], DeliveryFields::freePositions($student, $student->guardians()->get()));
    }

    /** Eine entfernte Person verrät sich auch nicht über «Kind löschen» oder den Stand der Personen (2401). */
    public function test_entfernte_person_bleibt_auch_beim_loeschen_verborgen(): void
    {
        $student = $this->record();
        $this->post($this->url('/kinder'), $this->child(['given_name' => 'Zwei', 'born_on' => '2015-05-05', 'external_ref' => 'E-1002']))->assertSessionHasNoErrors();
        $other = TransitionStudent::query()->where('external_ref', 'E-1002')->sole();
        $this->assertTrue(StudentsController::deletable($student));
        foreach ([$student, $other] as $child) {
            $child->guardians()->get()->each(fn (TransitionGuardian $guardian) => $guardian->delete());
        }
        $this->assertFalse(StudentsController::deletable($student->refresh()));
        $version = fn (TransitionStudent $child): string => $this->get($this->url('/kinder/'.$child->id))->viewData('page')['props']['student']['guardians_version'];
        $this->assertNotSame($version($student), $version($other));
    }

    public function test_selbst_geleertes_bleibt_ein_leeres_feld(): void
    {
        $student = $this->record();
        $this->change($student, ['phone' => ''])->assertSessionHasNoErrors();
        $this->assertNull($student->refresh()->delivery_withheld);
        $this->assertSame([], DeliveryFields::hidden($student));
    }

    /** «Nicht eintretend» (#905): Seite, Nachtrag und Speichern verraten nichts und bringen nichts Gelöschtes zurück. */
    public function test_nicht_eintretend_zeigt_die_seite_ohne_leere_felder(): void
    {
        $this->post($this->url('/kinder'), $this->child(['phone' => '']))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        app(NotEnteringService::class)->mark($student);
        $this->assertNull($student->refresh()->delivery_withheld);

        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.hidden', DeliveryFields::STUDENT)
            ->where('student.hidden_guardians', 2)->has('student.guardians', 0)->where('student.deletable', false)
            ->missing('student.not_entering_at'));
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['nationality_code' => 'Schweiz'])->assertSessionHasErrors('bista');
        $this->change($student)->assertSessionHasErrors('student');
        $this->change($student, ['guardians' => []])->assertSessionHasNoErrors();
        $student->refresh();
        $this->assertSame([null, null, null], [$student->nationality_code, $student->street_address, $student->phone]);
        $this->assertSame(0, $student->guardians()->count());
    }

    /** Importprotokoll und Meldung (#908, Auflage 2266): gleich, ob etwas ergänzt wurde, nichts fehlte oder das Kind nicht eintritt. */
    public function test_import_verraet_nicht_was_schon_erfasst_war(): void
    {
        $import = function (string $rows): array {
            $location = (string) $this->post($this->url('/liste'), ['file' => UploadedFile::fake()->createWithContent('liste.csv', "Name;Vorname;Geburtsdatum;Name Mutter;Nationalität\r\n".$rows)])->headers->get('Location');
            $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
            $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertRedirect();
            $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertSessionHasNoErrors();
            $status = (string) session('status');
            $csv = (string) preg_replace('/^.*Importiert am.*$/m', '', $this->get('/primar/importe/'.$run->id.'/protokoll.csv')->assertOk()->streamedContent());

            return [$status, $csv, $run->refresh()];
        };
        $import("Neuimport;Lou;12.03.2015;Elternteil;\r\n");
        $student = TransitionStudent::query()->sole();
        $full = "Neuimport;Lou;12.03.2015;Elternteil;Portugal\r\n";
        [$completed, $completedCsv, $run] = $import($full);
        $this->assertSame('PT', $student->refresh()->nationality_code);
        [$unchanged, $unchangedCsv] = $import($full);
        app(NotEnteringService::class)->mark($student);
        [$notEntering, $notEnteringCsv] = $import($full);

        $this->assertSame([$completed, $completed], [$unchanged, $notEntering]);
        $this->assertSame([$completedCsv, $completedCsv], [$unchangedCsv, $notEnteringCsv]);
        $this->assertStringContainsString('Schon vorhanden', $completedCsv);
        $this->assertStringNotContainsString('ergänzt', $completed.$completedCsv);
        // die Sekundarschule sieht es wie bisher
        $this->signIn('secretariat');
        $this->assertStringContainsString('Schon vorhanden, fehlende Angaben ergänzt', $this->get('/verwaltung/importe/'.$run->id.'/protokoll.csv')->assertOk()->streamedContent());
    }
}
