<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Primar\StudentsController;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Bista;
use App\Transition\ClassStatus;
use App\Transition\Form\ReviewState;
use App\Transition\Manual\ManualEntry;
use App\Transition\RoundStatus;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Primar-Verwaltung erfasst von Hand (#180, Plan p180, Auflagen 500–514): Schulhäuser, Klassen, Klassenlehrpersonen
 * und Kinder – nur eigene Gemeinde, offen, nicht abgeschlossen; Dubletten, fremde LP, Löschregeln, Notiz, «geliefert».
 * Alle Namen, Adressen und Nummern sind erfunden; E-Mails nur an .example.
 */
final class PrimaryManualEntryTest extends TestCase
{
    use RefreshDatabase;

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

    private function teacher(SendingMunicipality $municipality, string $email = 'a.blum@beispielhausen.example', string $family = 'Blum'): TransitionTeacher
    {
        return TransitionTeacher::query()->create([
            'transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id,
            'family_name' => $family, 'given_name' => 'Anna', 'email' => $email,
        ]);
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $this->assertTrue(Schema::hasColumn('transition_teachers', 'note'));
        // spätere Migrationen (z. B. Klasseneinteilung #31) mit zurückrollen
        $first = DB::table('migrations')->where('migration', '2026_12_12_010100_add_note_to_transition_teachers')->value('id');
        $this->assertNotNull($first);
        $steps = DB::table('migrations')->where('id', '>=', $first)->count();
        $this->artisan('migrate:rollback', ['--step' => $steps, '--force' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('transition_teachers', 'note'));
        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('transition_teachers', 'note'));
    }

    public function test_kind_erfassen_ergibt_dasselbe_wie_ein_import_und_setzt_geliefert_einmal(): void
    {
        // Meldung ohne Namen des Kindes
        $this->post($this->url('/kinder'), $this->child())->assertRedirect($this->url('/kinder'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Kind erfasst.');

        $student = TransitionStudent::query()->sole();
        $this->assertSame($this->class->id, $student->transition_class_id);
        $this->assertSame($this->municipality->id, $student->sending_municipality_id);
        $this->assertNull($student->import_run_id);
        $this->assertSame('CH', $student->nationality_code);
        $this->assertSame('de', $student->first_language_code);
        // BISTA-Ampel wie nach dem Import: AHV, Geschlecht und ISR fehlen
        $this->assertSame(['social_security_number', 'gender', 'isr'], Bista::missing($student->bista_missing_mask));
        $guardian = TransitionGuardian::query()->sole();
        $this->assertSame(1, $guardian->position);
        $this->assertSame('eva.sonnenberg@familie.example', $guardian->email);
        // Historie mit Quelle «web», verschlüsselte Felder nur «geändert»
        $history = DB::table('data_changes')->where('subject_type', 'transition_students')->sole();
        $this->assertSame('web', $history->source);
        $this->assertStringNotContainsString('Erfundenweg', (string) $history->changes);

        $this->delivery->refresh();
        $this->assertNotNull($this->delivery->delivered_at);
        $this->assertNull($this->delivery->import_run_id);
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'delivery_received')->count());

        // zweites Kind: keine zweite Mitteilung (Auflage 512)
        $this->post($this->url('/kinder'), $this->child(['family_name' => 'Talweg', 'external_ref' => 'E-1002', 'guardians' => []]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'delivery_received')->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery.delivered')->count());
        $this->assertSame(2, TransitionStudent::query()->count());
        $this->assertSame(2, DB::table('security_events')->where('action', 'delivery.student_created')->count());
        // Startseite und Liste zeigen das Kind
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page->where('deliveries.0.students', 2));
    }

    public function test_pflicht_laengen_codelisten_und_geburtsdatum_wie_import(): void
    {
        $this->post($this->url('/kinder'), $this->child([
            'family_name' => '', 'born_on' => '2001-01-01', 'nationality_code' => 'Atlantis', 'external_ref' => '756.1234.5678.97',
            'guardians' => [['last_name' => '', 'first_name' => 'Eva', 'email' => 'kein-mail']],
        ]))->assertSessionHasErrors(['family_name', 'external_ref', 'guardians.0.email']);
        $this->post($this->url('/kinder'), $this->child(['born_on' => '2001-01-01', 'nationality_code' => 'Atlantis', 'guardians' => [['first_name' => 'Eva']]]))
            ->assertSessionHasErrors(['born_on', 'nationality_code', 'guardians.0.last_name']);
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertNull($this->delivery->refresh()->delivered_at);
    }

    public function test_dubletten_nur_in_der_eigenen_gemeinde_und_ohne_werte(): void
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        // gleicher Name, Vorname, Geburtsdatum
        $this->post($this->url('/kinder'), $this->child(['external_ref' => 'E-2000']))->assertSessionHasErrors('family_name');
        $message = (string) session('errors')?->first('family_name');
        $this->assertStringNotContainsString('Sonnenberg', $message);
        // gleiche externe ID
        $this->post($this->url('/kinder'), $this->child(['family_name' => 'Talweg']))->assertSessionHasErrors('external_ref');
        // dasselbe Kind in einer anderen Gemeinde ist keine Dublette
        TransitionStudent::query()->delete();
        TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->other->id,
            'family_name' => 'Sonnenberg', 'given_name' => 'Lia', 'born_on' => '2015-04-12', 'external_ref' => 'E-1001',
        ]);
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
    }

    public function test_bola_fremde_gemeinde_ergibt_404(): void
    {
        $otherSchool = SendingSchool::factory()->create(['sending_municipality_id' => $this->other->id, 'name' => 'Schulhaus Fremd']);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $otherSchool->id, 'name' => '6x']);
        $otherStudent = TransitionStudent::factory()->create(['transition_class_id' => $otherClass->id, 'family_name' => 'Fremdkind']);
        $otherTeacher = $this->teacher($this->other, 'z.fern@musterdorf.example', 'Fern');

        $this->get($this->url('/kinder/'.$otherStudent->id))->assertNotFound();
        $this->put($this->url('/kinder/'.$otherStudent->id), $this->child())->assertNotFound();
        $this->delete($this->url('/kinder/'.$otherStudent->id))->assertNotFound();
        $this->put($this->url('/schulhaeuser/'.$otherSchool->id), ['name' => 'Neu'])->assertNotFound();
        $this->delete($this->url('/schulhaeuser/'.$otherSchool->id))->assertNotFound();
        $this->put($this->url('/klassen/'.$otherClass->id), ['name' => '6y', 'school_id' => $otherSchool->id])->assertNotFound();
        $this->delete($this->url('/klassen/'.$otherClass->id))->assertNotFound();
        $this->post($this->url('/klassen/'.$otherClass->id.'/lehrpersonen'), ['teacher_id' => $otherTeacher->id])->assertNotFound();
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), ['teacher_id' => $otherTeacher->id])->assertNotFound();
        $this->put($this->url('/lehrpersonen/'.$otherTeacher->id), ['given_name' => 'X', 'family_name' => 'Y'])->assertNotFound();
        $this->delete($this->url('/lehrpersonen/'.$otherTeacher->id))->assertNotFound();
        // Klasse einer fremden Gemeinde für das eigene Kind: Fehler am Feld
        $this->post($this->url('/kinder'), $this->child(['class_id' => $otherClass->id]))->assertSessionHasErrors('class_id');
        $this->post($this->url('/klassen'), ['name' => '6z', 'school_id' => $otherSchool->id])->assertSessionHasErrors('school_id');

        // ohne Lieferauftrag oder in geschlossener Einschulung: alles 404
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->get($this->url('/klassen'))->assertNotFound();
        $this->get($this->url('/kinder/neu'))->assertNotFound();
        $this->post($this->url('/kinder'), $this->child())->assertNotFound();
        $this->post($this->url('/schulhaeuser'), ['name' => 'Schulhaus Neu'])->assertNotFound();
        $this->assertSame(1, TransitionStudent::query()->count());
    }

    public function test_sek_konto_hat_keinen_zugang(): void
    {
        $this->signIn('admin');
        $this->get($this->url('/klassen'))->assertForbidden();
        $this->post($this->url('/kinder'), $this->child())->assertForbidden();
    }

    public function test_nach_dem_abschluss_gesperrt_und_nur_lesbar(): void
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Sonnenberg']);
        $this->delivery->forceFill(['delivered_at' => now(), 'completed_at' => now(), 'completed_by_id' => $this->office->id])->save();

        $this->post($this->url('/kinder'), $this->child(['family_name' => 'Talweg']))->assertSessionHasErrors('delivery');
        $this->put($this->url('/kinder/'.$student->id), $this->child())->assertSessionHasErrors('delivery');
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors('delivery');
        $this->post($this->url('/schulhaeuser'), ['name' => 'Schulhaus Neu'])->assertSessionHasErrors('delivery');
        $this->post($this->url('/klassen'), ['name' => '6b', 'school_id' => $this->school->id])->assertSessionHasErrors('delivery');
        $this->get($this->url('/kinder/'.$student->id))->assertRedirect($this->url('/kinder'));
        $this->get($this->url('/kinder/neu'))->assertRedirect($this->url('/kinder'));
        $this->get($this->url('/klassen'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/klassen')->where('editable', false)->has('schools.0.classes', 1));
        $this->assertSame(1, TransitionStudent::query()->count());
        $this->assertSame(1, SendingSchool::query()->count());
    }

    public function test_schulhaus_und_klasse_erfassen_aendern_loeschen(): void
    {
        $this->post($this->url('/schulhaeuser'), ['name' => 'Schulhaus Ahorn'])->assertSessionHasNoErrors();
        $this->post($this->url('/schulhaeuser'), ['name' => 'schulhaus-ahorn'])->assertSessionHasErrors('name');
        $ahorn = SendingSchool::query()->where('name', 'Schulhaus Ahorn')->sole();
        $this->post($this->url('/klassen'), ['name' => '6b', 'school_id' => $ahorn->id])->assertSessionHasNoErrors();
        $this->post($this->url('/klassen'), ['name' => '6 B', 'school_id' => $ahorn->id])->assertSessionHasErrors('name');
        $class = TransitionClass::query()->where('name', '6b')->sole();
        $this->assertSame($this->municipality->id, $class->sending_municipality_id);
        $this->put($this->url('/klassen/'.$class->id), ['name' => '6c', 'school_id' => $this->school->id, 'lock_version' => $class->lock_version])->assertSessionHasNoErrors();
        // veralteter Stand: Meldung statt Überschreiben
        $this->put($this->url('/klassen/'.$class->id), ['name' => '6d', 'school_id' => $this->school->id, 'lock_version' => 0])->assertSessionHasErrors('delivery');
        $this->assertSame('6c', $class->refresh()->name);
        $this->assertSame($this->school->id, $class->sending_school_id);
        $this->put($this->url('/schulhaeuser/'.$ahorn->id), ['name' => 'Schulhaus Ahornweg'])->assertSessionHasNoErrors();
        $this->delete($this->url('/schulhaeuser/'.$this->school->id))->assertSessionHasErrors('school');
        $this->delete($this->url('/schulhaeuser/'.$ahorn->id))->assertSessionHasNoErrors();
        $this->assertNull(SendingSchool::query()->find($ahorn->id));

        // Klasse löschen: Kinder kommen auf «ohne Klasse»
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Sonnenberg']);
        $this->delete($this->url('/klassen/'.$class->id))->assertSessionHasNoErrors();
        $this->assertNull($student->refresh()->transition_class_id);
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery.class_deleted')->count());
        $events = DB::table('security_events')->where('action', 'like', 'delivery.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Ahorn', $events);
        $this->assertStringNotContainsString('"6c"', $events);
    }

    public function test_schulhaus_einer_anderen_einschulung_nicht_umbenennen(): void
    {
        $other = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        TransitionClass::factory()->create(['transition_round_id' => $other->id, 'sending_school_id' => $this->school->id, 'name' => '6a']);
        $this->put($this->url('/schulhaeuser/'.$this->school->id), ['name' => 'Schulhaus Neu'])->assertSessionHasErrors('name');
        $this->assertSame('Schulhaus Lindenhof', $this->school->refresh()->name);
    }

    public function test_klasse_mit_einladung_laesst_sich_nicht_loeschen(): void
    {
        $teacher = $this->teacher($this->municipality);
        TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id]);
        AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id, 'sent_at' => now()]);

        $this->delete($this->url('/klassen/'.$this->class->id))->assertSessionHasErrors(['class' => ManualEntry::CLASS_INVITED]);
        $this->assertNotNull(TransitionClass::query()->find($this->class->id));
        // Name und Schulhaus ändert jetzt die Sek
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6z', 'school_id' => $this->school->id, 'lock_version' => $this->class->lock_version])
            ->assertSessionHasErrors(['class' => ManualEntry::CLASS_INVITED]);
        $this->assertSame('6a', $this->class->refresh()->name);
        // eingeladene LP: nicht lösen, nicht löschen, Adresse nicht ändern
        $this->delete($this->url('/klassen/'.$this->class->id.'/lehrpersonen/'.$teacher->id))->assertSessionHasErrors('teacher');
        $this->delete($this->url('/lehrpersonen/'.$teacher->id))->assertSessionHasErrors('teacher');
        $this->put($this->url('/lehrpersonen/'.$teacher->id), ['given_name' => 'Anna', 'family_name' => 'Blum', 'email' => 'neu@beispielhausen.example'])
            ->assertSessionHasErrors('email');
        $this->assertSame('a.blum@beispielhausen.example', $teacher->refresh()->email);
        // ohne neue Adresse: Name und Notiz ändern geht
        $this->put($this->url('/lehrpersonen/'.$teacher->id), ['given_name' => 'Anna', 'family_name' => 'Blum-Rot', 'note' => 'Montag und Dienstag'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Blum-Rot', $teacher->refresh()->family_name);
        $this->get($this->url('/klassen'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('schools.0.classes.0.deletable', false)
            ->where('schools.0.classes.0.teachers.0.detachable', false)
            ->where('schools.0.classes.0.teachers.0.invited_on', today()->toDateString())
            ->where('teachers.0.invited', true)
            ->where('teachers.0.deletable', false));
    }

    public function test_lehrperson_neu_zuordnen_loesen_loeschen(): void
    {
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Anna', 'family_name' => 'Blum', 'email' => 'A.Blum@Beispielhausen.example', 'phone' => '000 222 33 44',
            'note' => 'Stellenteilung, Montag bis Mittwoch',
        ])->assertSessionHasNoErrors();
        $teacher = TransitionTeacher::query()->sole();
        $this->assertSame('a.blum@beispielhausen.example', $teacher->email_normalized);
        $this->assertSame($this->municipality->id, $teacher->sending_municipality_id);
        $this->assertSame('Stellenteilung, Montag bis Mittwoch', $teacher->note);
        $this->assertSame([$teacher->id], $this->class->teachers()->pluck('transition_teachers.id')->all());
        // Stellenteilung: zweite LP
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Ben', 'family_name' => 'Kern', 'email' => 'b.kern@beispielhausen.example',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->class->teachers()->count());

        $this->delete($this->url('/lehrpersonen/'.$teacher->id))->assertSessionHasErrors('teacher');
        $this->delete($this->url('/klassen/'.$this->class->id.'/lehrpersonen/'.$teacher->id))->assertSessionHasNoErrors();
        $this->delete($this->url('/lehrpersonen/'.$teacher->id))->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionTeacher::query()->count());
        // Notiz zu lang
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Cleo', 'family_name' => 'Rand', 'email' => 'c.rand@beispielhausen.example', 'note' => str_repeat('x', 201),
        ])->assertSessionHasErrors('note');
    }

    public function test_domain_der_lehrperson_wird_geprueft(): void
    {
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Anna', 'family_name' => 'Blum', 'email' => 'anna@freemail.example',
        ])->assertSessionHasErrors('email');
        $this->assertSame(0, TransitionTeacher::query()->count());
    }

    public function test_fremde_lp_mit_gleicher_adresse_nur_zuordnen_nie_zeigen(): void
    {
        $foreign = $this->teacher($this->other, 'geteilt@beispielhausen.example', 'Fernhaus');
        $foreign->forceFill(['note' => 'Notiz der anderen Gemeinde'])->save();

        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Anders', 'family_name' => 'Name', 'email' => 'Geteilt@beispielhausen.example', 'note' => 'überschreiben',
        ])->assertSessionHasNoErrors();
        $foreign->refresh();
        $this->assertSame('Fernhaus', $foreign->family_name);
        $this->assertSame('Notiz der anderen Gemeinde', $foreign->note);
        $this->assertSame($this->other->id, $foreign->sending_municipality_id);
        $this->assertSame(1, TransitionTeacher::query()->count());
        $this->assertSame([$foreign->id], $this->class->teachers()->pluck('transition_teachers.id')->all());

        $response = $this->get($this->url('/klassen'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('teachers', 0)
            ->where('schools.0.classes.0.teachers.0.name', null)
            ->where('schools.0.classes.0.teachers.0.own', false));
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('Fernhaus', $content);
        $this->assertStringNotContainsString('geteilt@', $content);
        $this->assertStringNotContainsString('Notiz der anderen', $content);
        $this->put($this->url('/lehrpersonen/'.$foreign->id), ['given_name' => 'X', 'family_name' => 'Y'])->assertNotFound();
    }

    public function test_notiz_verschluesselt_nicht_in_historie_und_ereignissen(): void
    {
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Anna', 'family_name' => 'Blum', 'email' => 'a.blum@beispielhausen.example', 'note' => 'Erreichbar bis 16 Uhr',
        ])->assertSessionHasNoErrors();
        $teacher = TransitionTeacher::query()->sole();
        $this->put($this->url('/lehrpersonen/'.$teacher->id), [
            'given_name' => 'Anna', 'family_name' => 'Blum', 'note' => 'Neu erreichbar bis 17 Uhr', 'lock_version' => $teacher->lock_version,
        ])->assertSessionHasNoErrors();

        $raw = (string) DB::table('transition_teachers')->where('id', $teacher->id)->value('note');
        $this->assertStringNotContainsString('17 Uhr', $raw);
        $history = DB::table('data_changes')->where('subject_type', 'transition_teachers')->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString('Uhr', $history);
        $this->assertStringContainsString('"note":"changed"', $history);
        $events = DB::table('security_events')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Uhr', $events);
        $this->assertStringContainsString('note', (string) DB::table('security_events')->where('action', 'delivery.teacher_updated')->value('details'));
        $this->assertArrayNotHasKey('note', $teacher->refresh()->toArray());
    }

    public function test_sek_sieht_notiz_nur_mit_verwaltungsrecht(): void
    {
        $teacher = $this->teacher($this->municipality);
        $teacher->forceFill(['note' => 'Stellenteilung mit Kern'])->save();
        TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id]);

        $this->signIn('reader');
        $response = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('classes.0.teachers.0.note', null));
        $this->assertStringNotContainsString('Stellenteilung mit Kern', (string) $response->getContent());

        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('classes.0.teachers.0.note', 'Stellenteilung mit Kern'));
    }

    public function test_kind_bearbeiten_zeigt_angaben_protokolliert_und_aendert_nur_formularfelder(): void
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $ahv = StudentsWithoutClassTest::validSocialSecurityNumber();
        $student->forceFill(['social_security_number' => $ahv])->save();
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
        TransitionGuardian::query()->where('transition_student_id', $student->id)->update(['import_run_id' => null]);

        $response = $this->get($this->url('/kinder/'.$student->id))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/kind')
            ->where('student.values.street_address', 'Erfundenweg 3')
            ->where('student.guardians.0.first_name', 'Eva')
            ->where('student.deletable', true)
            ->missing('student.values.social_security_number')
            ->missing('student.values.gender'));
        $this->assertStringNotContainsString('756.', (string) $response->getContent());
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery.student_read')->count());

        // Ändern: Klasse weg, zweite Person, andere erste Person
        $this->put($this->url('/kinder/'.$student->id), $this->child([
            'class_id' => '', 'locality' => 'Musterort', 'lock_version' => $student->refresh()->lock_version,
            'guardians' => [
                ['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max'],
                ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'eva.sonnenberg@familie.example'],
            ],
        ]))->assertSessionHasNoErrors()->assertSessionHas('status', 'Angaben gespeichert.');
        $student->refresh();
        $this->assertNull($student->transition_class_id);
        $this->assertSame('Musterort', $student->locality);
        $this->assertSame($ahv, $student->social_security_number);
        $this->assertSame(['female', 'no'], [$student->details?->gender, $student->details?->isr]);
        $this->assertSame(0, $student->bista_missing_mask);
        $this->assertSame(['Max', 'Eva'], $student->guardians()->pluck('first_name')->all());
        $details = (string) DB::table('security_events')->where('action', 'delivery.student_updated')->value('details');
        $this->assertStringContainsString('locality', $details);
        $this->assertStringNotContainsString('Musterort', $details);

        // veralteter Stand: Meldung statt Überschreiben
        $this->put($this->url('/kinder/'.$student->id), $this->child(['lock_version' => 0]))->assertSessionHasErrors('delivery');

        // geprüftes Formular: ohne Änderung bleibt es geprüft, mit Änderung ist es erneut zu prüfen (#691, Auflage 1905)
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $form->forceFill(['submitted_at' => now(), 'reviewed_at' => now()])->save();
        $guardians = [
            ['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max'],
            ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => 'eva.sonnenberg@familie.example'],
        ];
        foreach (['Musterort' => ReviewState::Reviewed, 'Neudorf' => ReviewState::Changed] as $locality => $state) {
            $this->put($this->url('/kinder/'.$student->id), $this->child([
                'class_id' => '', 'locality' => $locality, 'lock_version' => $student->refresh()->lock_version, 'guardians' => $guardians,
            ]))->assertSessionHasNoErrors();
            $this->assertSame($state, ReviewState::of($form->refresh()), $locality);
        }
        // der Anlass bleibt in der Schulverwaltung Sek (Auflage 1902)
        $content = (string) $this->get($this->url('/kinder'))->assertOk()->getContent();
        foreach (['review_cause', 'Erneut prüfen'] as $value) {
            $this->assertStringNotContainsString($value, $content);
        }
    }

    /** #350, Auflage 755: Eine Person mit Vermerk «kein Elternzugang» bleibt, wie sie ist; aufheben kann ihn nur die Sek. */
    public function test_person_mit_vermerk_kein_elternzugang_ist_fuer_die_primar_gesperrt(): void
    {
        // mit den Listen (#1031) gelten die Kontakte bei Schutz wie fremde Angaben: DeliveryListTest
        config(['registry.features.delivery_lists' => false]);
        $this->post($this->url('/kinder'), $this->child(['guardians' => [
            ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva'],
            ['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max'],
        ]]))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $eva = TransitionGuardian::query()->where('first_name', 'Eva')->sole();
        $access = new ParentAccess;
        $access->forceFill(['transition_student_id' => $student->id, 'transition_guardian_id' => $eva->id, 'no_access_at' => now()])->save();
        $eva = ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva'];
        $max = ['relationship' => 'father', 'last_name' => 'Sonnenberg', 'first_name' => 'Max'];
        $put = fn (array $guardians) => $this->put($this->url('/kinder/'.$student->id), $this->child([
            'lock_version' => $student->refresh()->lock_version, 'guardians' => $guardians,
        ]));

        // gesperrt: Name ändern, ersetzen, entfernen (die andere rückt auf), Positionen tauschen, alle entfernen
        foreach ([
            [['last_name' => 'Sonnenberg-Talweg'] + $eva, $max],
            [['first_name' => 'Anna'] + $eva, $max],
            [$max],
            [$max, $eva],
            [$max, ['relationship' => 'mother', 'last_name' => 'Talweg', 'first_name' => 'Anna']],
            [],
        ] as $guardians) {
            $put($guardians)->assertSessionHasErrors(['student' => StudentsController::GUARDIAN_LOCKED]);
        }
        $this->assertNotNull($access->refresh()->no_access_at);
        $this->assertSame(['Eva', 'Max'], $student->guardians()->orderBy('position')->pluck('first_name')->all());
        // die Meldung verrät den Vermerk nicht
        $this->assertStringNotContainsString('Elternzugang', StudentsController::GUARDIAN_LOCKED);

        // erlaubt: Kontaktangaben derselben Person, die zweite Person ändern oder entfernen
        $put([['email' => 'eva.neu@familie.example'] + $eva, ['first_name' => 'Moritz'] + $max])->assertSessionHasNoErrors();
        $put([['email' => 'eva.neu@familie.example'] + $eva])->assertSessionHasNoErrors();
        $this->assertSame($access->id, ParentAccess::query()->whereNotNull('no_access_at')->sole()->id);
        $this->assertSame('eva.neu@familie.example', $access->guardian->refresh()->email);

        // auch das Kind löscht dann nur die Sek
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors(['student' => StudentsController::STUDENT_LOCKED]);
        $this->assertNotNull($access->refresh()->no_access_at);

        // ohne Vermerk ist alles wieder möglich
        $access->forceFill(['no_access_at' => null])->save();
        $put([$max])->assertSessionHasNoErrors();
        $this->assertSame(['Max'], $student->guardians()->pluck('first_name')->all());
    }

    public function test_kind_loeschen_nur_vor_beginn(): void
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $this->delete($this->url('/kinder/'.$student->id))->assertSessionHasErrors('student');
        $this->assertNotNull(TransitionStudent::query()->find($student->id));

        TransitionForm::query()->delete();
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
        $this->delete($this->url('/kinder/'.$student->id))->assertRedirect($this->url('/kinder'))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Kind gelöscht.');
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertSame(0, TransitionGuardian::query()->count());
        // weitere Angaben (Geschlecht, ISR) werden mitgelöscht (Auflage 508)
        $this->assertSame(0, TransitionStudentDetail::query()->count());

        // Kinder aus einem Import: nicht löschen
        $imported = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Importkind']);
        $run = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $imported->forceFill(['import_run_id' => $run->id])->save();
        $this->delete($this->url('/kinder/'.$imported->id))->assertSessionHasErrors('student');
    }

    public function test_feste_menueadressen_fuehren_zum_eigenen_lieferauftrag(): void
    {
        $this->get('/primar/aktuell/kinder')->assertRedirect($this->url('/kinder'));
        $this->get('/primar/aktuell/klassen')->assertRedirect($this->url('/klassen'));
        $this->get('/primar/aktuell/liste')->assertRedirect($this->url('/liste'));
        $this->get('/primar/aktuell/unbekannt')->assertNotFound();
        $this->round->forceFill(['status' => RoundStatus::Closed->value])->save();
        $this->get('/primar/aktuell/kinder')->assertRedirect('/primar');
    }

    public function test_seiten_auch_vor_dem_ersten_import(): void
    {
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deliveries.0.students_url', $this->url('/kinder'))
            ->where('deliveries.0.classes_url', $this->url('/klassen')));
        $this->get($this->url('/kinder'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('delivery.editable', true));
        $this->get($this->url('/kinder/neu'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('primar/kind')->where('student', null));
        $this->get($this->url('/klassen'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('editable', true)->has('schools', 1)->where('schools.0.classes.0.name', '6a')->where('schools.0.deletable', false));
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page->where('rounds.0.classes_url', $this->url('/klassen')));
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery.classes_read')->count());
    }

    public function test_klasse_nicht_offen_ohne_einladung_meldet_den_status(): void
    {
        $this->class->forceFill(['status' => ClassStatus::InProgress])->save();
        $this->put($this->url('/klassen/'.$this->class->id), ['name' => '6z', 'school_id' => $this->school->id])
            ->assertSessionHasErrors(['class' => ManualEntry::CLASS_NOT_PENDING]);
        $this->delete($this->url('/klassen/'.$this->class->id))->assertSessionHasErrors(['class' => ManualEntry::CLASS_NOT_PENDING]);
        $this->assertSame('6a', $this->class->refresh()->name);
        $this->get($this->url('/klassen'))->assertInertia(fn (AssertableInertia $page) => $page->where('schools.0.classes.0.deletable', false));
    }

    public function test_lp_ohne_gemeinde_in_klasse_einer_anderen_gemeinde_bleibt_fremd(): void
    {
        $otherSchool = SendingSchool::factory()->create(['sending_municipality_id' => $this->other->id, 'name' => 'Schulhaus Erle']);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $otherSchool->id, 'name' => '6b']);
        // ältere Sek-LP ohne Gemeinde, einer Klasse von Gemeinde B und der eigenen Klasse zugeordnet (Stellenteilung)
        $shared = TransitionTeacher::query()->create([
            'transition_round_id' => $this->round->id, 'sending_municipality_id' => null,
            'family_name' => 'Fernhaus', 'given_name' => 'Ola', 'email' => 'o.fernhaus@musterdorf.example',
        ]);
        $shared->forceFill(['note' => 'Notiz der anderen Gemeinde'])->save();
        TransitionClassTeacher::query()->create(['transition_class_id' => $otherClass->id, 'transition_teacher_id' => $shared->id]);
        TransitionClassTeacher::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $shared->id]);

        $response = $this->get($this->url('/klassen'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('teachers', 0)
            ->where('schools.0.classes.0.teachers.0.name', null)
            ->where('schools.0.classes.0.teachers.0.own', false));
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('Fernhaus', $content);
        $this->assertStringNotContainsString('o.fernhaus@', $content);
        $this->assertStringNotContainsString('Notiz der anderen', $content);
        // weder ändern noch an die eigene Gemeinde binden, weder löschen noch per ID zuordnen
        $this->put($this->url('/lehrpersonen/'.$shared->id), ['given_name' => 'X', 'family_name' => 'Y', 'note' => 'überschreiben'])->assertNotFound();
        $this->delete($this->url('/lehrpersonen/'.$shared->id))->assertNotFound();
        $shared->refresh();
        $this->assertNull($shared->sending_municipality_id);
        $this->assertSame('Fernhaus', $shared->family_name);
        $this->assertSame('Notiz der anderen Gemeinde', $shared->note);

        // nur der eigenen Klasse zugeordnet: gehört zur Gemeinde und wird beim Ändern gebunden
        TransitionClassTeacher::query()->where('transition_class_id', $otherClass->id)->delete();
        $this->get($this->url('/klassen'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('teachers', 1)->where('schools.0.classes.0.teachers.0.own', true));
        $this->put($this->url('/lehrpersonen/'.$shared->id), ['given_name' => 'Ola', 'family_name' => 'Fernhaus'])->assertSessionHasNoErrors();
        $this->assertSame($this->municipality->id, $shared->refresh()->sending_municipality_id);
    }

    public function test_klassenwechsel_eines_eingeladenen_kindes_abgelehnt(): void
    {
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $class6b = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6b']);
        $teacher = $this->teacher($this->municipality);
        AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id, 'sent_at' => now()]);

        $this->get($this->url('/kinder/'.$student->id))->assertInertia(fn (AssertableInertia $page) => $page->where('student.class_locked', true));
        $this->put($this->url('/kinder/'.$student->id), $this->child(['class_id' => $class6b->id]))
            ->assertSessionHasErrors(['class_id' => StudentsController::CLASS_LOCKED]);
        $this->put($this->url('/kinder/'.$student->id), $this->child(['class_id' => '']))->assertSessionHasErrors('class_id');
        $this->assertSame($this->class->id, $student->refresh()->transition_class_id);
        // gleiche Klasse: übrige Angaben lassen sich ändern
        $this->put($this->url('/kinder/'.$student->id), $this->child(['locality' => 'Musterort']))->assertSessionHasNoErrors();
        $this->assertSame('Musterort', $student->refresh()->locality);

        // offene Klasse, aber Arbeit am Übertritt begonnen: ebenfalls kein Wechsel
        $other = TransitionStudent::factory()->create(['transition_class_id' => $class6b->id, 'family_name' => 'Talweg']);
        TransitionForm::factory()->create(['transition_student_id' => $other->id]);
        $this->put($this->url('/kinder/'.$other->id), $this->child(['family_name' => 'Talweg', 'external_ref' => 'E-2001', 'class_id' => '']))
            ->assertSessionHasErrors('class_id');
        $this->assertSame($class6b->id, $other->refresh()->transition_class_id);
    }

    public function test_abschluss_waehrend_einer_eingabe_lehnt_die_eingabe_ab(): void
    {
        // Lieferauftrag vor dem Abschluss geladen (Eingabe beginnt), dann schliesst ein anderes Konto ab
        $loaded = MunicipalityDelivery::query()->findOrFail($this->delivery->id);
        $this->delivery->forceFill(['delivered_at' => now(), 'completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $called = false;

        try {
            app(ManualEntry::class)->write($this->office, $loaded, function () use (&$called): void {
                $called = true;
            }, deliver: true);
            $this->fail('Eingabe nach dem Abschluss angenommen');
        } catch (ValidationException $e) {
            $this->assertSame([ManualEntry::COMPLETED], $e->errors()['delivery']);
        }
        $this->assertFalse($called);
        $this->assertSame(0, EmailDispatch::query()->where('message_type', 'delivery_received')->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'delivery.delivered')->count());
    }

    public function test_geliefert_erst_nach_dem_commit(): void
    {
        $levels = [];
        DB::listen(function (QueryExecuted $query) use (&$levels): void {
            if (str_contains($query->sql, 'security_events') && in_array('delivery.delivered', $query->bindings, true)) {
                $levels[] = DB::transactionLevel();
            }
        });
        $base = DB::transactionLevel();
        $this->post($this->url('/kinder'), $this->child())->assertSessionHasNoErrors();
        $this->assertNotNull($this->delivery->refresh()->delivered_at);
        // Mitteilung und Sicherheitsereignis erst nach dem Commit der Eingabe, nicht innerhalb der Sperre
        // (SecurityLog schreibt in einer eigenen Transaktion: eine Stufe über der Testtransaktion)
        $this->assertSame([$base + 1], $levels);
    }

    public function test_e_mail_adressen_rfc_und_filter(): void
    {
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), [
            'given_name' => 'Anna', 'family_name' => 'Blum', 'email' => 'anna@localhost',
        ])->assertSessionHasErrors('email');
        $this->post($this->url('/kinder'), $this->child(['guardians' => [
            ['relationship' => 'mother', 'last_name' => 'Sonnenberg', 'first_name' => 'Eva', 'email' => '"eva s"@familie.example'],
        ]]))->assertSessionHasErrors('guardians.0.email');
        $this->assertSame(0, TransitionTeacher::query()->count());
        $this->assertSame(0, TransitionStudent::query()->count());
    }

    public function test_lehrperson_zweimal_zuordnen_ohne_fehler(): void
    {
        $teacher = $this->teacher($this->municipality);
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), ['teacher_id' => $teacher->id])->assertSessionHasNoErrors();
        $this->post($this->url('/klassen/'.$this->class->id.'/lehrpersonen'), ['teacher_id' => $teacher->id])->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionClassTeacher::query()->count());
    }

    public function test_schulleitung_je_schulhaus_erfassen_aendern_und_loeschen(): void
    {
        $this->municipality->forceFill(['domain' => 'beispielhausen.example'])->save();
        $data = ['school_id' => $this->school->id, 'given_name' => 'Rita', 'family_name' => 'Muster', 'email' => 'r.muster@beispielhausen.example'];
        $this->post($this->url('/schulleitungen'), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Schulleitung erfasst.');
        $head = SendingSchoolHead::query()->sole();
        $this->assertSame([$this->round->id, $this->school->id], [$head->transition_round_id, $head->sending_school_id]);
        $this->get($this->url('/klassen'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('heads', [['id' => $head->id] + $data + ['lock_version' => 0]]));

        // keine privaten oder fremden Adressen, kein Schulhaus einer anderen Schulgemeinde
        $this->post($this->url('/schulleitungen'), ['email' => 'rita@musterdorf.example'] + $data)->assertSessionHasErrors('email');
        $foreign = SendingSchool::factory()->create(['sending_municipality_id' => $this->other->id]);
        $this->post($this->url('/schulleitungen'), ['school_id' => $foreign->id, 'email' => 'x.muster@beispielhausen.example'] + $data)->assertSessionHasErrors('school_id');
        $this->assertSame(1, SendingSchoolHead::query()->count());

        $this->put($this->url('/schulleitungen/'.$head->id), ['given_name' => 'Rosa', 'lock_version' => 0] + $data)->assertSessionHasNoErrors();
        $this->assertSame('Rosa', $head->refresh()->given_name);

        // Schulleitung einer anderen Schulgemeinde gibt es hier nicht (404)
        $other = SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $foreign->id,
            'given_name' => 'Otto', 'family_name' => 'Muster', 'email' => 'o.muster@musterdorf.example']);
        $this->put($this->url('/schulleitungen/'.$other->id), ['lock_version' => 0] + $data)->assertNotFound();
        $this->delete($this->url('/schulleitungen/'.$other->id))->assertNotFound();

        // nach dem Abschluss der Lieferung nur lesen
        $this->delivery->forceFill(['delivered_at' => now(), 'completed_at' => now()])->save();
        $this->delete($this->url('/schulleitungen/'.$head->id))->assertSessionHasErrors('delivery');
        $this->delivery->forceFill(['completed_at' => null])->save();
        $this->delete($this->url('/schulleitungen/'.$head->id))->assertSessionHasNoErrors();
        $this->assertSame([$other->id], SendingSchoolHead::query()->pluck('id')->all());
    }
}
