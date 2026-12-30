<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Support\HomeRoute;
use App\Transition\Bista;
use App\Transition\Form\ReviewState;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Kinder der eigenen Gemeinde nach dem Hochladen (#159 Teil B, Paket I2): Liste mit BISTA-Ampel, Kinder «ohne Klasse»
 * zuteilen, BISTA nachtragen, «Lieferung abschliessen» mit Sperre (Entscheide 1–3). Alle Namen und Nummern sind
 * erfunden; die gültige AHV-Nummer entsteht aus einer erfundenen Basis (StudentsWithoutClassTest).
 */
final class PrimaryDeliveryTest extends TestCase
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
            'delivered_at' => now(), 'delivered_by_id' => $this->office->id,
        ])->save();
        $this->actingAs($this->office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    /** Kind der Gemeinde ohne Klasse; ohne weitere Angaben fehlen AHV, Geschlecht und ISR. */
    private function student(string $family, ?SendingMunicipality $municipality = null, ?TransitionClass $class = null): TransitionStudent
    {
        return TransitionStudent::factory()->create([
            'transition_class_id' => $class?->id,
            'transition_round_id' => $this->round->id,
            'sending_municipality_id' => ($municipality ?? $this->municipality)->id,
            'family_name' => $family,
            'given_name' => 'Mia',
        ]);
    }

    /** Alle BISTA-Angaben vollständig (ISR «nein» zählt als gefüllt, Entscheid 1). */
    private function complete(TransitionStudent $student): void
    {
        $student->forceFill(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->save();
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'isr' => 'no']);
    }

    private function url(string $path = ''): string
    {
        return '/primar/einschulungen/'.$this->round->id.$path;
    }

    public function test_angemeldete_personen_landen_von_der_anmeldeseite_auf_ihrer_startseite(): void
    {
        $this->get('/anmelden')->assertRedirect('/anmelden/ziel');
        $this->assertSame(route('primar.index'), HomeRoute::for($this->office));
        $this->get('/anmelden/ziel')->assertRedirect(route('primar.index'));
    }

    public function test_ohne_zweiten_faktor_endet_die_weiterleitung_auf_dem_anmeldeformular(): void
    {
        session()->forget(TwoFactor::SESSION_CONFIRMED);
        $this->get('/anmelden')->assertRedirect('/anmelden/ziel');
        $this->get('/anmelden/ziel')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/anmelden')->assertOk();
    }

    public function test_liste_zeigt_nur_kinder_der_eigenen_gemeinde_ohne_werte(): void
    {
        $this->student('Ohneklasse');
        $this->student('Mitklasse', class: $this->class)->forceFill(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->save();
        $this->student('Fremdgemeinde', $this->other);

        $response = $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('primar/kinder')
            ->has('students', 2)
            ->where('students.0.family_name', 'Mitklasse')
            ->where('students.0.class', '6a')
            ->where('students.0.missing', ['gender', 'isr'])
            ->where('students.1.family_name', 'Ohneklasse')
            ->where('students.1.class_id', null)
            ->where('students.1.missing', ['social_security_number', 'gender', 'isr'])
            ->where('delivery.bista_incomplete', 2)
            ->where('delivery.can_complete', false)
            ->has('classes', 1));
        // keine Werte aus K2/K3 in der Seite
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('Fremdgemeinde', $content);
        $this->assertStringNotContainsString('756.0000', $content);
        $this->assertStringNotContainsString('"CH"', $content);
    }

    public function test_ohne_lieferauftrag_oder_als_sek_kein_zugriff(): void
    {
        $student = $this->student('Ohneklasse');
        $this->delivery->delete();
        $this->get($this->url('/kinder'))->assertNotFound();
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$student->id], 'class_id' => $this->class->id])->assertNotFound();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['gender' => 'female'])->assertNotFound();
        $this->post($this->url('/abschliessen'))->assertNotFound();

        $this->signIn('editor');
        $this->get($this->url('/kinder'))->assertForbidden();
    }

    public function test_kinder_ohne_klasse_einer_bestehenden_klasse_zuteilen(): void
    {
        $first = $this->student('Erstes');
        $second = $this->student('Zweites');

        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$first->id, $second->id], 'class_id' => $this->class->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($this->class->id, $first->refresh()->transition_class_id);
        $this->assertSame($this->class->id, $second->refresh()->transition_class_id);
        $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.class', '6a'));
    }

    public function test_neue_klasse_im_neuen_schulhaus_und_gleicher_name_wird_verknuepft(): void
    {
        $first = $this->student('Erstes');
        $second = $this->student('Zweites');

        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$first->id], 'class_name' => '6b', 'school_name' => 'Schulhaus Rebberg'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $class = TransitionClass::query()->where('name', '6b')->firstOrFail();
        $this->assertSame($this->municipality->id, $class->sending_municipality_id);
        $this->assertSame($class->id, $first->refresh()->transition_class_id);

        // gleicher Name (normalisiert): bestehendes Schulhaus und bestehende Klasse
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$second->id], 'class_name' => '6 B', 'school_name' => 'schulhaus rebberg'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($class->id, $second->refresh()->transition_class_id);
        $this->assertSame(2, SendingSchool::query()->where('sending_municipality_id', $this->municipality->id)->count());
    }

    public function test_zuteilen_nur_eigene_kinder_ohne_klasse_und_eigene_klassen(): void
    {
        $own = $this->student('Eigenes');
        $foreign = $this->student('Fremdgemeinde', $this->other);
        $assigned = $this->student('Mitklasse', class: $this->class);
        $otherSchool = SendingSchool::factory()->create(['sending_municipality_id' => $this->other->id]);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $otherSchool->id, 'name' => '6c']);

        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$own->id, $foreign->id], 'class_id' => $this->class->id])->assertNotFound();
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$assigned->id], 'class_id' => $this->class->id])->assertNotFound();
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$own->id], 'class_id' => $otherClass->id])->assertSessionHasErrors('class_id');
        $this->post($this->url('/kinder/klasse'), ['student_ids' => [$own->id], 'class_name' => '6d', 'school_id' => $otherSchool->id])->assertSessionHasErrors('school_id');
        $this->assertNull($own->refresh()->transition_class_id);
        $this->assertNull($foreign->refresh()->transition_class_id);
    }

    public function test_bista_nur_fehlende_felder_nachtragen(): void
    {
        $student = $this->student('Nachtrag');
        $this->assertSame(Bista::BITS['social_security_number'] | Bista::BITS['gender'] | Bista::BITS['isr'], $student->bista_missing_mask);

        // falsche Prüfziffer wird abgelehnt
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['social_security_number' => '756.0000.0000.00'])
            ->assertSessionHasErrors('social_security_number');
        // vorhandene Felder werden nicht überschrieben
        $this->put($this->url('/kinder/'.$student->id.'/bista'), [
            'family_name' => 'Anders', 'nationality_code' => 'DE', 'gender' => 'male',
        ])->assertSessionHasNoErrors();
        $student->refresh();
        $this->assertSame('Nachtrag', $student->family_name);
        $this->assertSame('CH', $student->nationality_code);
        $this->assertSame('male', $student->details?->gender);
        $this->assertSame(Bista::BITS['social_security_number'] | Bista::BITS['isr'], $student->bista_missing_mask);

        $this->put($this->url('/kinder/'.$student->id.'/bista'), [
            'social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber(), 'isr' => 'no',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $student->refresh()->bista_missing_mask);

        // geprüftes Formular (#691, Auflage 1905): AHV-Nummer steht nicht darauf, die Erstsprache schon
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $form->forceFill(['submitted_at' => now(), 'reviewed_at' => now()])->save();
        $student->forceFill(['social_security_number' => null, 'first_language_code' => null])->save();
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->assertSessionHasNoErrors();
        $this->assertSame(ReviewState::Reviewed, ReviewState::of($form->refresh()));
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['first_language_code' => 'Deutsch'])->assertSessionHasNoErrors();
        $this->assertSame(ReviewState::Changed, ReviewState::of($form->refresh()));

        // nichts mehr offen
        $this->put($this->url('/kinder/'.$student->id.'/bista'), ['gender' => 'female'])->assertSessionHasErrors('bista');
        $this->assertSame('male', $student->refresh()->details?->gender);
    }

    public function test_abschliessen_gesperrt_bis_eintretende_kinder_vollstaendig(): void
    {
        $entering = $this->student('Eintretend');
        $notEntering = $this->student('Nichteintretend');
        $notEntering->forceFill(['not_entering_at' => now()])->save();

        $this->post($this->url('/abschliessen'))->assertSessionHasErrors('delivery');
        $this->assertNull($this->delivery->refresh()->completed_at);

        // nicht eintretende Kinder zählen nicht (Entscheid 2); ISR «nein» zählt als gefüllt (Entscheid 1)
        $this->complete($entering);
        $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('delivery.bista_incomplete', 0)->where('delivery.can_complete', true)
            // Schulleitung fehlt: Hinweis, aber keine Sperre
            ->where('delivery.schools_without_head', ['Schulhaus Lindenhof']));
        $this->post($this->url('/abschliessen'))->assertRedirect('/primar')->assertSessionHasNoErrors();

        $this->delivery->refresh();
        $this->assertNotNull($this->delivery->completed_at);
        $this->assertSame($this->office->id, $this->delivery->completed_by_id);
        $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('secondaryHouses')
            ->where('deliveries.0.completed_on', today()->toDateString())
            ->where('deliveries.0.bista_incomplete', 0));
    }

    public function test_kinder_ohne_klasse_sperren_den_abschluss_nicht(): void
    {
        $this->complete($this->student('Ohneklasse'));
        $this->post($this->url('/abschliessen'))->assertSessionHasNoErrors();
        $this->assertNotNull($this->delivery->refresh()->completed_at);
    }

    public function test_abschliessen_erst_nach_dem_hochladen(): void
    {
        $this->delivery->forceFill(['delivered_at' => null, 'delivered_by_id' => null])->save();
        $this->post($this->url('/abschliessen'))->assertSessionHasErrors('delivery');
        $this->assertNull($this->delivery->refresh()->completed_at);
    }

    public function test_neuer_import_setzt_den_abschluss_zurueck(): void
    {
        $this->delivery->forceFill(['completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $content = "Name;Vorname;Geburtsdatum;Name Mutter;Nationalität;Erstsprache\r\nNeuimport;Lou;12.03.2015;Elternteil;Portugal;Portugiesisch\r\n";
        $location = (string) $this->post($this->url('/liste'), [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $content),
        ])->assertRedirect()->headers->get('Location');
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])->assertRedirect();
        // Vorschau kündigt das Wiederöffnen an; ohne Bestätigung wird nichts übernommen (#903, Auflage 2261)
        $this->get('/primar/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page->where('reopens', true));
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertRedirect('/primar/importe/'.$run->id.'/vorschau')->assertSessionHasErrors('confirm_reopen');
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertNotNull($this->delivery->refresh()->completed_at);

        // Wiederöffnen in derselben Transaktion wie die Bestätigung, nicht erst danach (#950)
        $outside = DB::transactionLevel();
        $levels = [];
        DB::listen(function ($query) use (&$levels): void {
            if (str_starts_with($query->sql, 'update "municipality_deliveries"')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $this->post('/primar/importe/'.$run->id.'/uebernehmen', ['confirm_reopen' => true])->assertRedirect('/primar/importe/'.$run->id.'/ergebnis');
        $this->assertNotSame([], $levels);
        $this->assertGreaterThan($outside, min($levels));
        // Ausnahme RS9: kein Schreibrecht je Gruppe nötig, das Protokoll nennt sie trotzdem
        $applied = (array) json_decode((string) DB::table('security_events')->where('action', 'imports.applied')->value('details'), true);
        $this->assertSame([['languages', 'origins'], []], [$applied['written_groups'], $applied['denied_groups']]);

        $this->delivery->refresh();
        $this->assertNull($this->delivery->completed_at);
        $this->assertNull($this->delivery->completed_by_id);
        $this->assertNotNull($this->delivery->delivered_at);
    }

    public function test_import_der_sek_setzt_den_abschluss_zurueck(): void
    {
        $this->delivery->forceFill(['completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $this->signIn('editor');
        $content = "Name;Vorname;Geburtsdatum;Name Mutter\r\nSekimport;Ida;12.03.2015;Elternteil\r\n";
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $content),
            'sending_municipality_id' => $this->municipality->id,
        ])->assertRedirect();
        $run = ImportRun::query()->where('sending_municipality_id', $this->municipality->id)->firstOrFail();
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertRedirect();
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $this->assertNull($this->delivery->refresh()->completed_at);
    }

    public function test_inzwischen_erfasstes_kind_fuehrt_zurueck_und_liefert_noch_nichts(): void
    {
        $this->delivery->forceFill(['delivered_at' => null, 'delivered_by_id' => null])->save();
        $this->post('/primar/einschulungen/'.$this->round->id.'/liste', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', "Name;Vorname;Geburtsdatum;Name Mutter\r\nMuster;Lia;12.03.2015;Muster\r\n"),
        ])->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();
        TransitionStudent::factory()->create([
            'transition_class_id' => null, 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id,
            'family_name' => 'Muster', 'given_name' => 'Lia', 'born_on' => '2015-03-12',
        ]);

        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertRedirect('/primar/importe/'.$run->id.'/vorschau')
            ->assertSessionHasErrors(['recheck' => 'Noch nichts importiert. 1 Kind dieser Liste ist inzwischen schon erfasst, zum Beispiel durch einen anderen Import. Bitte die Zeilen nochmals prüfen und danach importieren.']);
        $this->assertNull($this->delivery->refresh()->delivered_at);
        $this->assertSame(1, TransitionStudent::query()->count());
    }

    public function test_erneuter_import_nach_dem_abschluss_ueberschreibt_nichts(): void
    {
        $student = $this->student('Muster', class: $this->class);
        $student->forceFill(['born_on' => '2015-03-12', 'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen'])->save();
        $this->delivery->forceFill(['completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $content = "Name;Vorname;Geburtsdatum;Name Mutter;Adresse;PLZ;Ort\r\nMuster;Mia;12.03.2015;Muster;Andere Strasse 9;9999;Anderswo\r\n";
        $this->post($this->url('/liste'), ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content)])->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();
        $this->post('/primar/importe/'.$run->id.'/uebernehmen', ['confirm_reopen' => true])->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertSame(['Musterweg 1', '8888', 'Musterhausen', $this->class->id], [$student->street_address, $student->postal_code, $student->locality, $student->transition_class_id]);
        $this->assertSame(1, TransitionStudent::query()->count());
    }

    public function test_startseite_nennt_den_stand_der_lieferung(): void
    {
        $state = function (string $expected, bool $continues = false): void {
            $this->get('/primar')->assertInertia(fn (AssertableInertia $page) => $page
                ->where('deliveries.0.state', $expected)
                ->where('deliveries.0.continue_url', fn (?string $url): bool => ($url !== null) === $continues));
        };
        $this->delivery->forceFill(['delivered_at' => null, 'delivered_by_id' => null])->save();
        $state('not_started');

        // ein Import der Sekundarschule verrät sich hier nicht (Auflage 250)
        $run = new ImportRun(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $run->forceFill(['started_by_id' => User::factory()->create(['role' => 'editor'])->id, 'status' => 'mapping', 'file_sha256' => str_repeat('a', 64), 'file_format' => 'csv', 'file_encoding' => 'utf-8', 'source_columns' => []])->save();
        $state('not_started');
        $run->forceFill(['started_by_id' => $this->office->id])->save();
        $state('in_progress', true);

        $this->delivery->forceFill(['delivered_at' => now(), 'delivered_by_id' => $this->office->id])->save();
        $student = $this->student('Lücke', class: $this->class);
        $state('incomplete');
        $this->complete($student);
        $state('in_progress');
        $this->delivery->forceFill(['due_on' => now()->subDay()->toDateString()])->save();
        $state('overdue');
        $this->delivery->forceFill(['completed_at' => now(), 'completed_by_id' => $this->office->id])->save();
        $state('completed');
        // nach Ablauf bleibt ein eigener Abschluss sichtbar, sonst ist die Lieferung geschlossen
        $this->delivery->forceFill(['due_on' => now()->subDays(40)->toDateString()])->save();
        $state('completed');
        $this->delivery->forceFill(['completed_automatically' => true])->save();
        $state('expired');
    }

    public function test_ungueltige_ahv_nummer_heisst_ungueltig_ohne_wert(): void
    {
        $wrong = substr(StudentsWithoutClassTest::validSocialSecurityNumber(), 0, -1);
        $digit = (int) substr(StudentsWithoutClassTest::validSocialSecurityNumber(), -1);
        $number = $wrong.(($digit + 1) % 10);
        $this->student('Falsch')->forceFill(['social_security_number' => $number])->save();
        $this->student('Leer');
        // «nicht eintretend» bleibt unerkennbar (Auflage 1435)
        $this->student('Weg')->forceFill(['social_security_number' => $number, 'not_entering_at' => now()])->save();

        $response = $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.missing', ['social_security_number', 'gender', 'isr'])
            ->where('students.0.invalid', ['social_security_number'])
            ->where('students.1.invalid', [])
            ->where('students.2.missing', [])
            ->where('students.2.invalid', []));
        $this->assertStringNotContainsString($number, (string) $response->getContent());

        // geschlossen lässt sich nichts mehr korrigieren: nur noch «fehlt» (Auflage 2262)
        $this->delivery->forceFill(['due_on' => now()->subDays(40)->toDateString()])->save();
        $this->get($this->url('/kinder'))->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.invalid', []));
    }
}
