<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Http\Controllers\Eltern\DetailsController;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Angaben im Elternzugang nach der Vorlage V8 (#841, U121, Auflagen 2213–2217): Berechtigung je Feld, Schutz der Kontaktangaben,
 * Freigabe für die andere Person, Meldung je Bereich, Übernahme mit eigenen Rechten. Nur erfundene Daten.
 */
final class ParentDetailsTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const HOME = ['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen'];

    /** nur bei gleicher Adresse */
    private const HOME_VALUES = ['Musterweg 1', '099 111 22 33', '079 111 22 33', 'kind@eltern.example', 'Nora Notfall', '079 222 33 44', 'Vorjahresschule', '"6a"'];

    /** nie im Elternzugang */
    private const NEVER = ['Glutenmuster', 'Konfessionsmuster', 'Niveaumuster', 'Titelmuster', 'BISTAMUSTER', 'EXTERN-77'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->student->forceFill(self::HOME + ['phone' => '099 111 22 33', 'nationality_code' => 'IT', 'external_ref' => 'EXTERN-77'])->save();
        TransitionStudentDetail::query()->where('transition_student_id', $this->student->id)->delete();
        (new TransitionStudentDetail)->forceFill([
            'transition_student_id' => $this->student->id,
            'gender' => 'female',
            'personal' => ['call_name' => 'Zoeli', 'email' => 'kind@eltern.example', 'mobile_phone' => '079 111 22 33', 'moved_in_on' => '2020-08-01', 'title' => 'Titelmuster',
                'emergency1_person' => 'Nora Notfall', 'emergency1_phone' => '079 222 33 44', 'image_use' => 'erlaubt'],
            'schooling' => ['curriculum' => 'Regelklasse', 'previous_school_location' => 'Vorjahresschule', 'division' => 'Niveaumuster', 'bista_school_type' => 'BISTAMUSTER'],
            'special' => ['allergies' => 'Glutenmuster', 'religion' => 'Konfessionsmuster'],
        ])->save();
        $this->mother->forceFill(['details' => self::HOME + ['phone' => '044 111 11 11', 'custody' => 'yes', 'title' => 'Titelmuster']])->save();
        $this->father->forceFill(['details' => ['street_address' => 'Anderweg 9', 'postal_code' => '8889', 'phone' => '044 999 99 99', 'custody' => 'yes']])->save();
    }

    /** @return array<string, mixed> */
    private function details(): array
    {
        return $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS);
    }

    /** @param array<string, mixed> $props */
    private static function text(array $props): string
    {
        return (string) json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>|null
     */
    private static function row(array $props, string $label): ?array
    {
        return collect($props['areas'])->flatMap(fn (array $a): array => $a['rows'])->firstWhere('label', $label);
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private static function states(array $props): array
    {
        return collect($props['areas'])->pluck('status', 'key')->all();
    }

    private function access(TransitionGuardian $guardian): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $guardian->id)->firstOrFail();
    }

    private function report(string $target, array $values): TestResponse
    {
        return $this->post('/eltern/angaben/korrektur', ['target' => $target, 'values' => $values]);
    }

    public function test_gleiche_adresse_sieht_kontakt_und_schule_nie_besondere_angaben(): void
    {
        $this->signInParent();
        $props = $this->details();
        $json = self::text($props);
        foreach (self::HOME_VALUES as $value) {
            $this->assertStringContainsString($value, $json, $value);
        }
        foreach ([...self::NEVER, (string) $this->student->social_security_number, '044 999 99 99', 'Anderweg'] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        $this->assertSame(['weiblich', 'Italien', '01.08.2020'], [self::row($props, 'Geschlecht')['value'], self::row($props, 'Nationalität')['value'], self::row($props, 'Zuzugsdatum')['value']]);
        $this->assertSame(['Ja', 'erlaubt'], [self::row($props, 'Sorgeberechtigt')['value'], self::row($props, 'Bildverwendung')['value']]);
        $this->assertSame('Erfasst (hier nicht angezeigt)', self::row($props, 'AHV-Nummer')['value']);
        $this->assertFalse(self::row($props, 'AHV-Nummer')['correctable']);
        $this->assertSame(array_fill_keys(['child', 'contact', 'school', 'guardians', 'emergency'], 'check'), self::states($props));
    }

    public function test_andere_adresse_sorgeberechtigt_oeffnet_nichts(): void
    {
        $this->signInParent($this->father);
        $props = $this->details();
        $json = self::text($props);
        foreach ([...self::HOME_VALUES, ...self::NEVER, 'Elternteil', 'erika.elternteil'] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        $this->assertSame(['hidden', 'hidden'], [self::states($props)['contact'], self::states($props)['emergency']]);
        $this->assertSame('Zoeli', self::row($props, 'Rufname')['value']);
        $this->assertSame('Regelklasse', self::row($props, 'Klassenlehrplan')['value']);
        foreach (['street_address', 'email', 'mobile_phone', 'emergency1_phone', 'moved_in_on'] as $field) {
            $this->report('student', [$field => 'x'])->assertNotFound();
        }
        $this->post('/eltern/angaben/bestaetigen', ['area' => 'contact'])->assertNotFound();

        // die eigene Adresse nur gemeldet: öffnet nichts, bis das Sekretariat sie übernimmt
        $this->report('guardian', ['street_address' => 'Musterweg 1', 'postal_code' => '8888'])->assertSessionHasNoErrors();
        $this->assertSame('hidden', self::states($this->details())['contact']);
    }

    /** @return array<string, array{string}> */
    public static function protections(): array
    {
        return ['Vermerk am Kind' => ['student'], 'keine Zustellung bei der anderen Person' => ['delivery'], 'kein Elternzugang bei der anderen Person' => ['access']];
    }

    #[DataProvider('protections')]
    public function test_schutz_verbirgt_sofort_und_sieht_aus_wie_eine_andere_adresse(string $kind): void
    {
        // beide am gleichen Ort und freigegeben: ohne Schutz wäre alles sichtbar
        $this->father->forceFill(['details' => self::HOME])->save();
        $this->confirmAddress($this->father);
        $this->access($this->father)->forceFill(['contact_shared_at' => now()])->save();
        $this->signInParent();
        $this->assertSame('Emil Vaterteil', $this->details()['other_person']['name']);
        match ($kind) {
            'student' => $this->student->forceFill(['contact_protected_at' => now()])->save(),
            'delivery' => $this->father->forceFill(['no_delivery_at' => now()])->save(),
            default => $this->access($this->father)->forceFill(['no_access_at' => now()])->save(),
        };
        $protected = $this->details();
        foreach ([...self::HOME_VALUES, 'Vaterteil', 'emil.vaterteil'] as $value) {
            $this->assertStringNotContainsString($value, self::text(['areas' => array_filter($protected['areas'], fn (array $a): bool => $a['key'] !== 'guardians'), 'other' => $protected['other_person']]), $value);
        }
        $this->report('student', ['phone' => '1'])->assertNotFound();

        // ohne Schutz, aber andere Adresse und keine Freigabe: gleiche Antwort
        $this->student->forceFill(['contact_protected_at' => null])->save();
        $this->father->forceFill(['no_delivery_at' => null, 'details' => null])->save();
        $this->access($this->father)->forceFill(['no_access_at' => null, 'contact_shared_at' => null])->save();
        $this->student->forceFill(['street_address' => 'Anderswo 3'])->save();
        $plain = $this->details();
        unset($protected['session'], $plain['session']);
        unset($protected['errors'], $plain['errors']);
        $this->assertSame($plain, $protected);
    }

    public function test_andere_person_bei_gleicher_adresse_sofort_sonst_nach_freigabe(): void
    {
        $this->signInParent();
        $this->assertSame(['recorded' => true, 'name' => null, 'email' => null], $this->details()['other_person']);
        // die eigene Freigabe zeigt nichts von der anderen Person
        $this->put('/eltern/angaben/freigabe', ['share' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->details()['sharing']);
        $this->assertNull($this->details()['other_person']['name']);

        $this->flushSession();
        $this->signInParent($this->father);
        $this->assertSame(['recorded' => true, 'name' => 'Erika Elternteil', 'email' => 'erika.elternteil@eltern.example'], $this->details()['other_person']);
        $this->assertStringNotContainsString('+41 79 000 00 01', self::text($this->details()));
        $this->access($this->mother)->forceFill(['contact_shared_at' => null])->save();
        $this->assertNull($this->details()['other_person']['name']);
        // zusammen wohnend laut Gemeindeliste: ohne Freigabe
        $this->father->forceFill(['details' => ['street_address' => 'Musterweg  1', 'postal_code' => '8888']])->save();
        $this->assertSame('Erika Elternteil', $this->details()['other_person']['name']);
    }

    public function test_bereich_melden_alles_oder_nichts_und_stand(): void
    {
        $this->signInParent();
        $this->report('student', ['call_name' => 'Zoe', 'born_on' => 'gestern'])->assertSessionHasErrors('values.born_on')->assertSessionDoesntHaveErrors('values.call_name');
        $this->report('student', ['call_name' => ' '])->assertSessionHasErrors('report');
        $this->assertSame(0, ParentReportItem::query()->count());
        $this->report('student', ['call_name' => 'Zoe', 'nationality_code' => 'Portugal', 'all_given_names' => ''])->assertSessionHasNoErrors();
        $props = $this->details();
        $this->assertSame(2, ParentReportItem::query()->count());
        $this->assertSame('submitted', self::states($props)['child']);
        $this->assertSame(['Zoeli', 'Zoe'], [self::row($props, 'Rufname')['value'], self::row($props, 'Rufname')['reported']]);

        $this->post('/eltern/angaben/bestaetigen', ['area' => 'contact'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', self::states($this->details())['contact']);
        $this->assertNull($this->access($this->mother)->personal_data_confirmed_at, 'ein Bereich ist nicht alles');

        // übernommen bzw. abgelehnt: nach der Ablehnung ist der Bereich nochmals zu prüfen
        $this->travel(1)->minutes();
        $user = $this->secretariat();
        $reports = app(ParentReports::class);
        $reports->accept(ParentReportItem::query()->where('field', 'nationality_code')->sole(), $user);
        $this->assertSame('PT', $this->student->refresh()->nationality_code);
        $reports->reject(ParentReportItem::query()->where('field', 'call_name')->sole(), $user);
        $this->flushSession();
        $this->signInParentAgain();
        $this->assertSame('check', self::states($this->details())['child']);
        $this->travel(1)->minutes();
        $this->post('/eltern/angaben/bestaetigen')->assertSessionHasNoErrors();
        $this->assertSame(array_fill_keys(['child', 'contact', 'school', 'guardians', 'emergency'], 'confirmed'), self::states($this->details()));
        $this->assertNotNull($this->access($this->mother)->personal_data_confirmed_at);
    }

    private function secretariat(): User
    {
        $this->flushSession();

        return $this->signIn('secretariat');
    }

    public function test_uebernahme_schreibt_jedes_feld_an_seinen_ort(): void
    {
        $this->signInParent();
        $this->report('student', ['origin_country' => 'Italien', 'first_language_code' => 'Fantasiesprache', 'gender' => 'male', 'emergency2_person' => 'Nino Notfall', 'image_note' => 'Bitte keine Bilder'])->assertSessionHasNoErrors();
        $this->report('guardian', ['work_phone' => '044 123 45 67', 'born_on' => '1985-05-05', 'custody_note' => 'Bitte prüfen'])->assertSessionHasNoErrors();
        $user = $this->secretariat();
        $open = fn (): array => ParentReportItem::query()->where('status', 'open')->pluck('id')->all();
        $page = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertOk()->viewData('page')['props'];
        $this->assertCount(8, $page['messages']);
        $this->assertSame(2, collect($page['messages'])->where('kind', 'note')->count());
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/uebernehmen', ['items' => $open()])->assertSessionHasNoErrors();
        $details = $this->student->refresh()->details()->sole();
        $this->assertSame('male', $details->gender);
        $this->assertSame(['Italien', 'Nino Notfall', 'Fantasiesprache', 'Zoeli', 'erlaubt'], array_map(fn (string $k): ?string => $details->personal[$k] ?? null, ['origin_country', 'emergency2_person', 'first_language_text', 'call_name', 'image_use']));
        $this->assertNull($this->student->first_language_code);
        $guardian = $this->mother->refresh()->details;
        $this->assertSame(['044 123 45 67', '1985-05-05', 'yes', 'Musterweg 1'], [$guardian['work_phone'], $guardian['born_on'], $guardian['custody'], $guardian['street_address']]);
        $this->assertStringNotContainsString('Bitte', self::text([$details->personal, $guardian]), 'Hinweise ändern nichts');
        $this->assertSame([], $open());
    }

    public function test_ahv_nummer_nur_nachtragen_und_nur_mit_recht_uebernehmen(): void
    {
        $this->student->forceFill(['social_security_number' => null])->save();
        $this->signInParent();
        $this->report('student', ['social_security_number' => '756.1234.5678.90'])->assertSessionHasErrors('values.social_security_number');
        $this->report('student', ['social_security_number' => '756.9217.0769.85'])->assertSessionHasNoErrors();
        $props = $this->details();
        $row = self::row($props, 'AHV-Nummer');
        $this->assertSame([null, true, null], [$row['value'], $row['pending'], $row['reported']]);
        $this->assertStringNotContainsString('9217', self::text($props));
        $item = ParentReportItem::query()->sole();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen';

        // ohne Recht für die AHV-Nummer: nur «gemeldet», Übernehmen gesperrt
        $this->flushSession();
        $admin = $this->signIn('admin');
        if (! AccountRights::has($admin, 'transition_students.write_ahv_sensitive')) {
            $this->assertStringNotContainsString('9217', self::text($this->get($url)->assertOk()->viewData('page')['props']));
            $this->post('/verwaltung/elternmeldungen/'.$item->id.'/uebernehmen')->assertSessionHasErrors('report');
        }
        $this->assertNull($this->student->refresh()->social_security_number);
        try {
            app(ParentReports::class)->accept($item, null);
            $this->fail('ohne Person darf niemand die AHV-Nummer übernehmen');
        } catch (ValidationException) {
        }

        $this->secretariat();
        $before = DB::table('security_events')->where('action', 'social_security_numbers.read')->count();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('messages.0.changes.0.reported', '756.9217.0769.85')->where('messages.0.blocked', null));
        $this->assertSame($before + 1, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());
        $this->post('/verwaltung/elternmeldungen/'.$item->id.'/uebernehmen')->assertSessionHasNoErrors();
        $this->assertSame('756.9217.0769.85', $this->student->refresh()->social_security_number);
        $this->assertStringNotContainsString('9217', (string) DB::table('security_events')->pluck('details')->implode(' '));
    }

    public function test_kontaktschutz_setzen_nur_verwaltung_ohne_wert_im_protokoll(): void
    {
        $url = '/verwaltung/kinder/'.$this->student->id;
        $this->signInTeacher();
        $this->put($url.'/kontaktschutz', ['protected' => true])->assertRedirect();
        $this->assertNull($this->student->refresh()->contact_protected_at);
        $this->secretariat();
        $this->put($url.'/kontaktschutz', ['protected' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($this->student->refresh()->contact_protected_at);
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->where('contact_protected', true));
        $this->put($url.'/kontaktschutz', ['protected' => false])->assertSessionHasNoErrors();
        $this->assertNull($this->student->refresh()->contact_protected_at);
        $this->assertSame(2, DB::table('security_events')->where('action', 'student.contact_protected')->count());
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_101000_extend_parent_details.php');
        $this->signInParent();
        $this->report('student', ['call_name' => 'Zoe'])->assertSessionHasNoErrors();
        try {
            $migration->down();
            $this->fail('down() darf Meldungen nicht verlieren');
        } catch (\RuntimeException) {
        }
        ParentReportItem::query()->delete();
        $migration->down();
        $migration->up();
        $this->report('student', ['call_name' => 'Zoe'])->assertSessionHasNoErrors();
    }
}
