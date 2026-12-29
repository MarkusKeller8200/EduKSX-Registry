<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Eltern\DetailsController;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\SendingMunicipality;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Form\TransitionFormService;
use App\Transition\Import\ImportPreparer;
use App\Transition\Parents\AddressRelease;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Adresse des Kindes im Elternzugang, Haken der Schulverwaltung Primar und «Schule und Unterricht» bei der Klassenlehrperson
 * (#874, U124, Auflagen 2229–2233). Nur erfundene Daten.
 */
final class ParentDetailsAddressTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const HOME = ['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->student->forceFill(self::HOME + ['phone' => '099 111 22 33'])->save();
        TransitionStudentDetail::query()->where('transition_student_id', $this->student->id)->delete();
        (new TransitionStudentDetail)->forceFill([
            'transition_student_id' => $this->student->id,
            'personal' => ['emergency1_person' => 'Nora Notfall'],
            'schooling' => ['curriculum' => 'Lehrplanmuster', 'external_school' => 'Externmuster', 'entry_on' => '2021-08-16'],
        ])->save();
        $this->father->forceFill(['details' => ['street_address' => 'Anderweg 9', 'postal_code' => '8889', 'locality' => 'Musterdorf']])->save();
    }

    /** @return array{status: string, rows: array<string, mixed>, correctable: bool} */
    private function contact(): array
    {
        $props = $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS);
        $area = collect($props['areas'])->firstWhere('key', 'contact');

        return ['status' => $area['status'], 'rows' => collect($area['rows'])->pluck('value', 'field')->all(), 'correctable' => collect($area['rows'])->contains('correctable', true)];
    }

    private function released(): bool
    {
        return $this->father->refresh()->address_released_at !== null;
    }

    public function test_fehlende_adresse_uebernimmt_der_server_aus_den_eigenen_angaben(): void
    {
        $this->student->forceFill(['street_address' => null, 'postal_code' => null, 'locality' => null])->save();
        $this->signInParent($this->father);
        $this->assertSame(['status' => 'info', 'rows' => ['street_address' => null, 'postal_code' => null, 'locality' => null], 'correctable' => false], $this->contact());
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['street_address' => 'Fremdweg 7']])->assertNotFound();

        // Werte aus der Anfrage zählen nicht
        $this->post('/eltern/angaben/adresse', ['street_address' => 'Fremdweg 7'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['locality' => 'Musterdorf', 'postal_code' => '8889', 'street_address' => 'Anderweg 9'],
            ParentReportItem::query()->get()->pluck('new_value', 'field')->sortKeys()->all());
        $this->assertSame('submitted', $this->contact()['status']);
        $this->assertNull($this->student->refresh()->street_address, 'erst das Sekretariat übernimmt');
    }

    public function test_ohne_eigene_adresse_oder_mit_schutz_nichts_zu_uebernehmen(): void
    {
        $this->student->forceFill(['street_address' => null, 'postal_code' => null, 'locality' => null])->save();
        $this->father->forceFill(['details' => null])->save();
        $this->signInParent($this->father);
        $this->assertSame('hidden', $this->contact()['status']);
        $this->post('/eltern/angaben/adresse')->assertNotFound();
        $this->father->forceFill(['details' => self::HOME])->save();
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $this->assertSame('hidden', $this->contact()['status']);
        $this->post('/eltern/angaben/adresse')->assertNotFound();
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_haken_zeigt_nur_die_adresse_und_nur_zum_lesen(): void
    {
        $this->signInParent($this->father);
        $this->assertSame('hidden', $this->contact()['status']);
        AddressRelease::set($this->father, true);
        $this->assertSame(['status' => 'info', 'rows' => self::HOME, 'correctable' => false], $this->contact());
        $json = (string) json_encode($this->get('/eltern/angaben')->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
        foreach (['099 111 22 33', 'Nora Notfall', '"6a"', 'Erika', 'erika.elternteil'] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        foreach (['street_address', 'phone', 'emergency1_phone'] as $field) {
            $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => [$field => 'x']])->assertNotFound();
        }
        $this->post('/eltern/angaben/bestaetigen', ['area' => 'contact'])->assertNotFound();
        $this->post('/eltern/angaben/adresse')->assertNotFound();

        // Schutz geht vor, auch jener bei der anderen Person
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame('hidden', $this->contact()['status']);
    }

    /** @return array<string, array{string, array<string, mixed>, bool}> */
    public static function changes(): array
    {
        return [
            'Strasse des Kindes' => ['student', ['street_address' => 'Neuweg 2'], false],
            'Ort des Kindes' => ['student', ['locality' => 'Neudorf'], false],
            'Schutz am Kind' => ['student', ['contact_protected_at' => '2026-12-29 10:00:00'], false],
            'Schulgemeinde' => ['student', ['sending_municipality_id' => 'neu'], false],
            'keine Zustellung' => ['guardian', ['no_delivery_at' => '2026-12-29 10:00:00'], false],
            'kein Elternzugang' => ['access', ['no_access_at' => '2026-12-29 10:00:00'], false],
            'Telefon des Kindes' => ['student', ['phone' => '099 000 00 00'], true],
            'Name der Person' => ['guardian', ['last_name' => 'Neuperson'], false],
            'E-Mail der Person' => ['guardian', ['email' => 'neu@eltern.example'], false],
            'Mobile der Person' => ['guardian', ['mobile_phone' => '079 000 00 12'], true],
        ];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('changes')]
    public function test_haken_faellt_mit_neuer_adresse_person_oder_schutz_weg(string $target, array $values, bool $stays): void
    {
        AddressRelease::set($this->father, true);
        if (isset($values['sending_municipality_id'])) {
            $values['sending_municipality_id'] = SendingMunicipality::factory()->create()->id;
            $values['transition_class_id'] = null;
        }
        if ($target === 'access') {
            $this->prepareAccess($this->mother);
        }
        $record = match ($target) {
            'student' => $this->student->refresh(),
            'access' => ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole(),
            default => $this->father->refresh(),
        };
        $record->forceFill($values)->save();
        $this->assertSame($stays, $this->released());
        $this->assertSame($stays ? 1 : 2, DB::table('security_events')->where('action', 'guardian.address_released')->where('details', 'like', '%'.$this->father->id.'%')->count());
    }

    public function test_haken_setzt_nur_die_schulverwaltung_der_eigenen_gemeinde(): void
    {
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->student->sending_municipality_id]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now()])->save();
        $office = User::factory()->withTwoFactor()->make(['role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $this->student->sending_municipality_id, 'last_login_on' => today()])->save();
        $delivery->forceFill(['invited_user_id' => $office->id])->save();
        $this->actingAs($office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        // die Lieferung hat Kind und Personen selbst erfasst (RS9)
        TransitionStudent::query()->toBase()->update(['delivery_fields' => json_encode(DeliveryFields::STUDENT)]);
        TransitionGuardian::query()->toBase()->update(['delivery_fields' => json_encode(DeliveryFields::GUARDIAN)]);
        $url = '/primar/einschulungen/'.$this->round->id.'/kinder/'.$this->student->id;
        $save = function (bool $released, array $extra = []) use ($url): void {
            $student = $this->student->refresh();
            $this->put($url, $extra + [
                'family_name' => $student->family_name, 'given_name' => $student->given_name, 'born_on' => $student->born_on->toDateString(),
                'class_id' => $student->transition_class_id, 'lock_version' => $student->lock_version, 'phone' => $student->phone,
                'guardians' => $student->guardians()->orderBy('position')->get()->map(fn (TransitionGuardian $g): array => [
                    'relationship' => $g->relationship_type->value, 'last_name' => $g->last_name, 'first_name' => $g->first_name, 'email' => $g->email,
                    'mobile_phone' => $g->mobile_phone, 'address_released' => $g->id === $this->father->id && $released,
                ])->all(),
            ] + self::HOME)->assertSessionHasNoErrors()->assertRedirect();
        };
        $save(true);
        $this->assertTrue($this->released());
        $this->assertNull($this->mother->refresh()->address_released_at);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('student.guardians.0.address_released', false)->where('student.guardians.1.address_released', true));
        $save(true);
        // neue Adresse und Haken in einem Schritt: kein Konflikt, die Eingabe gilt
        $save(true, ['street_address' => 'Neuweg 2']);
        $this->assertTrue($this->released());
        $save(false);
        $this->assertFalse($this->released());
        // Adresse von der Sek: Die Primarschule sieht sie nicht und gibt sie nicht frei
        $this->student->refresh()->forceFill(['street_address' => 'Sekweg 3'])->save();
        $save(true);
        $this->assertFalse($this->released());
        $events = DB::table('security_events')->where('action', 'guardian.address_released')->pluck('details');
        $this->assertCount(4, $events, 'unverändert ergibt keinen Eintrag');
        $this->assertStringNotContainsString('Musterweg', $events->implode(' '));

        // die Klassenlehrperson sieht und setzt den Haken nicht
        AddressRelease::set($this->father->refresh(), true);
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertDontSee('address_released');
    }

    /** Die Sekundarschule entfernt den Haken, setzen kann sie ihn nicht (#881). */
    public function test_sekundarschule_entfernt_den_haken(): void
    {
        AddressRelease::set($this->father, true);
        $url = '/verwaltung/kinder/'.$this->student->id.'/eltern/'.$this->father->position.'/adressfreigabe';
        $this->signIn('reader');
        $this->delete($url)->assertForbidden();
        $this->assertTrue($this->released());
        $this->signIn('editor');
        $this->delete($url)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertFalse($this->released());
        $this->delete($url)->assertSessionHasNoErrors();
        $this->put($url, ['released' => '1'])->assertNotFound();
        $this->assertCount(2, DB::table('security_events')->where('action', 'guardian.address_released')->get());
    }

    /** @return array<string, array{string, bool, bool}> */
    public static function spellings(): array
    {
        return [
            'gleich' => ['Bachstrasse 5', true, false],
            'abgekürzt' => ['Bachstr. 5', true, false],
            'andere Strasse' => ['Buchstrasse 5', false, true],
            'Tippfehler' => ['Bachstarsse 5', false, true],
            'andere Hausnummer' => ['Bachstrasse 6', false, false],
            'ganz anders' => ['Lindenallee 5', false, false],
        ];
    }

    #[DataProvider('spellings')]
    public function test_nur_schreibweisen_oeffnen_aehnliche_meldet_die_verwaltung(string $street, bool $visible, bool $similar): void
    {
        $this->student->forceFill(['street_address' => 'Bachstrasse 5'])->save();
        $this->father->forceFill(['details' => ['street_address' => $street] + self::HOME])->save();
        $this->assertSame([$visible, $similar], [ChildAddress::visibleTo($this->father, $this->student), ChildAddress::similar($this->father, $this->student)]);
        $this->signIn('secretariat');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $p) => $p->where('similar_addresses', $similar ? ['Emil Vaterteil'] : []));
    }

    public function test_klassenlehrperson_prueft_schule_und_unterricht(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->get($url)->assertOk()->assertDontSee('Lehrplanmuster')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('schooling', ['external_school' => 'Externmuster', 'previous_school_location' => '', 'entry_on' => '2021-08-16', 'kindergarten_entry_on' => '', 'reviewed' => false]));
        $save = fn (array $schooling) => $this->put($url, [
            'lock_version' => TransitionFormService::version($this->student->newQuery()->with('form')->findOrFail($this->student->id)),
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12'],
        ] + ($schooling === [] ? [] : ['schooling' => $schooling]));

        $save(['external_school' => '', 'previous_school_location' => 'Musterdorf', 'entry_on' => '2021-08-16', 'kindergarten_entry_on' => '2019-08-19', 'reviewed' => true])->assertSessionHasNoErrors();
        $stored = fn (): array => $this->student->refresh()->details()->sole()->schooling;
        $this->assertEquals(['curriculum' => 'Lehrplanmuster', 'previous_school_location' => 'Musterdorf', 'entry_on' => '2021-08-16', 'kindergarten_entry_on' => '2019-08-19'], $stored());
        $at = $this->student->schooling_reviewed_at;
        $this->assertNotNull($at);

        // ohne den Block bleibt alles; Lehrplan lässt sich nicht einschleusen
        $save([])->assertSessionHasNoErrors();
        $this->assertTrue($this->student->refresh()->schooling_reviewed_at?->equalTo($at));
        $save(['curriculum' => 'anders'])->assertSessionHasErrors('schooling');
        $save(['entry_on' => 'gestern'])->assertSessionHasErrors('schooling.entry_on');
        $this->assertSame('Lehrplanmuster', $stored()['curriculum']);
    }

    public function test_meldung_zurueck_auf_die_geltende_angabe_und_schweiz_ohne_herkunftsland(): void
    {
        $this->student->forceFill(['nationality_code' => 'DE'])->save();
        $this->student->details()->sole()->forceFill(['personal' => ['place_of_origin' => 'Deutschland', 'origin_country' => 'Deutschland']])->save();
        $this->signInParent($this->father);
        $report = fn (string $country) => $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['nationality_code' => $country]])->assertSessionHasNoErrors();
        $report('Italien');
        $this->assertSame(1, ParentReportItem::query()->count());
        $report('Deutschland');
        $this->assertSame(0, ParentReportItem::query()->count());
        $report('Schweiz');
        $this->flushSession();
        app(ParentReports::class)->accept(ParentReportItem::query()->sole(), $this->signIn('secretariat'));
        $this->assertSame('CH', $this->student->refresh()->nationality_code);
        $this->assertArrayNotHasKey('origin_country', $this->student->details()->sole()->personal ?? []);
    }

    public function test_divers_im_import(): void
    {
        $method = new \ReflectionMethod(ImportPreparer::class, 'gender');
        foreach (['divers' => 'diverse', 'D' => 'diverse', 'w' => 'female', 'm' => 'male', 'unklar' => null] as $text => $value) {
            $this->assertSame($value, $method->invoke(new ImportPreparer, $text), $text);
        }
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_101300_add_schooling_review_and_address_release.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('transition_guardians', 'address_released_at') || Schema::hasColumn('transition_students', 'schooling_reviewed_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('transition_guardians', 'address_released_at') && Schema::hasColumn('transition_students', 'schooling_reviewed_at'));
    }
}
