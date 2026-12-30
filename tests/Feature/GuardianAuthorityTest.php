<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\DetailsController;
use App\Http\Controllers\Eltern\OverviewController;
use App\Mail\ParentAccessMail;
use App\Mail\ParentInvitationMail;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureWorkflow;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Form\TransitionFormService;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Process\ParentLetter;
use App\Transition\RelationshipType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Erziehungsberechtigt, informationsberechtigt, acht Beziehungen (#877, U130, Auflagen 2237–2239). Nur erfundene Daten. */
final class GuardianAuthorityTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
    }

    private function authority(TransitionGuardian $guardian, GuardianAuthority $authority): void
    {
        $guardian->forceFill(['authority' => $authority])->save();
    }

    public function test_bestehende_personen_sind_erziehungsberechtigt(): void
    {
        $this->assertSame(GuardianAuthority::Parental, $this->mother->refresh()->authority);
        $this->assertTrue($this->mother->parental());
        $this->assertNull($this->mother->blockedReason());
    }

    public function test_informationsberechtigt_liest_und_meldet_nichts(): void
    {
        $this->authority($this->mother, GuardianAuthority::Information);
        $this->signInParent();

        $overview = $this->assertParentProps($this->get('/eltern/uebersicht')->assertOk(), OverviewController::PROPS);
        $this->assertTrue($overview['read_only']);
        $this->assertTrue($overview['parentReadOnly']);
        $this->assertSame([null], array_values(array_unique(array_column($overview['dates'], 'note'))) ?: [null]);
        $this->assertNull($overview['appointment']);
        $this->assertNull($overview['other_person']);
        $this->assertNull($overview['sections']['booking']);
        $this->assertNull($overview['sections']['response']);
        $this->assertNull($overview['sections']['wishes']);

        $details = $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS);
        $this->assertTrue($details['read_only']);
        $this->assertSame([null, null, null, null, false], [$details['other_person'], $details['sharing'], $details['images'], $details['invitation'], $details['can_report_second']]);
        $this->assertNotEmpty($details['areas']);
        foreach ($details['areas'] as $area) {
            $this->assertNotContains($area['status'], ['check', 'confirmed', 'submitted']);
            foreach ($area['rows'] as $row) {
                $this->assertFalse($row['correctable'], $row['label']);
            }
        }
        $this->assertStringNotContainsString('Vaterteil', (string) json_encode($details, JSON_UNESCAPED_UNICODE));
    }

    /** Jede Route hinter der Anmeldung ausser den drei Leseseiten: neue Routen sind damit von selbst gesperrt. */
    public function test_informationsberechtigt_alle_anderen_wege_gesperrt(): void
    {
        $this->authority($this->mother, GuardianAuthority::Information);
        $this->signInParent();
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'eltern.') || ! collect($route->gatherMiddleware())->contains(fn (mixed $m): bool => is_string($m) && str_contains($m, 'EnsureParentSession')) || in_array($name, ['eltern.overview', 'eltern.class', 'eltern.details'], true)) {
                continue;
            }
            $method = collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first();
            $uri = '/'.preg_replace('/\{[^}]+\}/', $this->student->id, $route->uri());
            $this->call((string) $method, $uri)->assertNotFound();
            $checked++;
        }
        $this->assertGreaterThan(10, $checked);
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_herabgestuft_in_laufender_sitzung(): void
    {
        $this->signInParent();
        $this->get('/eltern/termin')->assertOk();
        $this->authority($this->mother, GuardianAuthority::Information);
        $this->get('/eltern/termin')->assertNotFound();
        $this->post('/eltern/angaben/bestaetigen')->assertNotFound();
        $this->get('/eltern/angaben')->assertOk();
        $this->authority($this->mother, GuardianAuthority::None);
        $this->get('/eltern/angaben')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_keines_von_beiden_kein_zugang_und_keine_mail(): void
    {
        $this->authority($this->mother, GuardianAuthority::None);
        $this->mother->refresh();
        $this->assertFalse($this->mother->receivesMail());
        $this->assertTrue($this->mother->blocked());
        try {
            app(ParentAccessService::class)->issueCode($this->mother, false);
            $this->fail('kein Code ohne Berechtigung');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('weder erziehungs- noch informationsberechtigt', $e->getMessage());
        }
        // ohne «Kontaktangaben geschützt»: Die Mutter ohne Berechtigung sperrt dem Vater nichts
        $this->signInParent($this->father);
        $this->get('/eltern/angaben')->assertInertia(fn (AssertableInertia $p) => $p->where('read_only', false));
    }

    public function test_formular_braucht_eine_erziehungsberechtigte_person(): void
    {
        $service = app(TransitionFormService::class);
        $student = $this->student->refresh();
        $this->assertArrayNotHasKey('guardians.1.authority', $service->missing($student->load('guardians')));
        $this->authority($this->mother, GuardianAuthority::Information);
        $this->assertArrayNotHasKey('guardians.1.authority', $service->missing($student->load('guardians')));
        $this->authority($this->father, GuardianAuthority::None);
        $this->assertArrayHasKey('guardians.1.authority', $service->missing($student->load('guardians')));
    }

    public function test_nur_erziehungsberechtigte_unterschreiben(): void
    {
        $this->authority($this->father, GuardianAuthority::Information);
        $student = $this->student->refresh()->load('guardians');
        $this->assertSame($this->mother->id, OnsiteSignatures::guardian($student, 1)?->id);
        $this->assertNull(OnsiteSignatures::guardian($student, 2));
        $emails = [];
        $plan = app(SignatureWorkflow::class)->plan($student, null);
        array_walk_recursive($plan, function (mixed $value) use (&$emails): void {
            $emails[] = $value;
        });
        $this->assertContains($this->mother->email, $emails);
        $this->assertNotContains($this->father->email, $emails);
        // niemand erziehungsberechtigt: kein Dokument gilt als vollständig unterschrieben
        $this->authority($this->mother, GuardianAuthority::None);
        $this->assertNull(OnsiteSignatures::completedAt($this->student->refresh()->load('guardians'), 'formular'));
    }

    public function test_klassenlehrperson_erfasst_die_berechtigung(): void
    {
        $service = app(TransitionFormService::class);
        $person = ['relationship_type' => 'foster_mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => $this->mother->email, 'mobile_phone' => ''];
        $save = fn (array $first) => $service->save($this->student->refresh(), ['guardians' => ['1' => $first, '2' => null]], $this->student->form()->value('lock_version') ?? 0);
        $save($person + ['authority' => 'information']);
        $this->assertSame([GuardianAuthority::Information, RelationshipType::FosterMother], [$this->mother->refresh()->authority, $this->mother->relationship_type]);
        // ältere offene Seite ohne die Angabe: Die Einschränkung bleibt
        $save($person);
        $this->assertSame(GuardianAuthority::Information, $this->mother->refresh()->authority);
    }

    public function test_bildverwendung_nur_mit_ja_von_erziehungsberechtigten(): void
    {
        foreach ([$this->mother, $this->father] as $guardian) {
            $guardian->forceFill(['image_recording' => true, 'image_sharing' => true, 'image_answered_at' => now()])->save();
        }
        $this->authority($this->father, GuardianAuthority::Information);
        $summary = ImageConsent::summary($this->student->refresh()->load('guardians'));
        $this->assertSame(['yes', 1], [$summary['recording'], $summary['answered']]);
        $this->mother->delete();
        $this->assertSame('open', ImageConsent::summary($this->student->refresh()->load('guardians'))['recording']);
        // ein Nein zählt weiter
        $this->father->forceFill(['image_recording' => false])->save();
        $this->assertSame('no', ImageConsent::summary($this->student->refresh()->load('guardians'))['recording']);
    }

    public function test_verwaltung_setzt_die_berechtigung(): void
    {
        $url = '/verwaltung/kinder/'.$this->student->id.'/eltern/1/berechtigung';
        $this->signIn('reader');
        $this->put($url, ['authority' => 'none'])->assertForbidden();
        $this->signIn('editor');
        $this->put($url, ['authority' => 'unbekannt'])->assertSessionHasErrors('authority');
        $this->put($url, ['authority' => 'information'])->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'nicht unterschreiben'));
        $this->assertSame(GuardianAuthority::Information, $this->mother->refresh()->authority);
        $event = (string) DB::table('security_events')->where('action', 'guardian.authority')->sole()->details;
        $this->assertStringContainsString('information', $event);
        $this->assertStringNotContainsString('Elternteil', $event);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('student.personal.guardians.0.authority', 'information')->has('authorities', 3));
    }

    public function test_gemeldete_person_ohne_rechte_bis_die_schule_entscheidet(): void
    {
        $this->father->delete();
        $this->signInParent();
        $person = ['last_name' => 'Zweitmuster', 'first_name' => 'Zora', 'relationship_type' => 'fathers_partner_f', 'email' => '', 'mobile_phone' => ''];
        $this->post('/eltern/angaben/zweite-person', $person)->assertSessionHasErrors(['authority' => 'Bitte einen Eintrag wählen.']);
        $this->post('/eltern/angaben/zweite-person', ['relationship_type' => 'guardian', 'authority' => 'parental'] + $person)->assertSessionHasErrors('relationship_type');
        $this->post('/eltern/angaben/zweite-person', ['authority' => 'information'] + $person)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn('secretariat');
        $ids = ParentReportItem::query()->where('status', 'open')->pluck('id')->all();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/elternmeldungen/zweite-person/uebernehmen', ['items' => $ids, 'checked' => true])->assertSessionHasNoErrors();
        $second = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', 2)->sole();
        $this->assertSame([GuardianAuthority::Information, RelationshipType::FathersPartnerFemale], [$second->authority, $second->relationship_type]);
    }

    /** @return array<string, array{RelationshipType, string, ?string}> */
    public static function relationships(): array
    {
        return [
            'Mutter' => [RelationshipType::Mother, 'Mutter', 'female'],
            'Vater' => [RelationshipType::Father, 'Vater', 'male'],
            'Pflegemutter' => [RelationshipType::FosterMother, 'Pflegemutter', 'female'],
            'Pflegevater' => [RelationshipType::FosterFather, 'Pflegevater', 'male'],
            'Partnerin des Vaters' => [RelationshipType::FathersPartnerFemale, 'Partnerin des Vaters', 'female'],
            'Partner der Mutter' => [RelationshipType::MothersPartnerMale, 'Partner der Mutter', 'male'],
            'Partnerin der Mutter' => [RelationshipType::MothersPartnerFemale, 'Partnerin der Mutter', 'female'],
            'Partner des Vaters' => [RelationshipType::FathersPartnerMale, 'Partner des Vaters', 'male'],
        ];
    }

    #[DataProvider('relationships')]
    public function test_acht_beziehungen_lassen_sich_speichern(RelationshipType $type, string $label, ?string $gender): void
    {
        $this->mother->forceFill(['relationship_type' => $type])->save();
        $this->assertSame($type, $this->mother->refresh()->relationship_type);
        $this->assertSame([$label, $gender], [$type->label(), $type->gender()]);
        $this->assertContains(['value' => $type->value, 'label' => $label], RelationshipType::parentOptions());
        $this->assertCount(8, RelationshipType::parentOptions());
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_101500_add_authority_to_transition_guardians.php');
        $this->authority($this->mother, GuardianAuthority::None);
        try {
            $migration->down();
            $this->fail('mit Einschränkung nicht zurück');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('zuerst klären', $e->getMessage());
        }
        $this->authority($this->mother, GuardianAuthority::Parental);
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('transition_guardians', 'authority'));
        $migration->up();
        $this->assertSame('parental', DB::table('transition_guardians')->where('id', $this->mother->id)->value('authority'));
        DB::table('transition_guardians')->where('id', $this->mother->id)->update(['relationship_type' => 'foster_mother']);
        $this->assertSame(3, DB::table('transition_guardians')->count());
    }

    /** @param array<string, mixed> $person */
    private function saveForm(array $person): void
    {
        app(TransitionFormService::class)->save($this->student->refresh(), ['guardians' => ['1' => $person, '2' => null]], $this->student->form()->value('lock_version') ?? 0);
    }

    public function test_einschraenkung_hebt_nur_die_verwaltung_auf(): void
    {
        $this->father->delete();
        $person = ['relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => $this->mother->email, 'mobile_phone' => ''];
        $this->authority($this->mother, GuardianAuthority::None);
        // vorher geöffnete Seite der Klassenlehrperson
        $this->saveForm($person + ['authority' => 'parental']);
        $this->assertSame(GuardianAuthority::None, $this->mother->refresh()->authority);
        try {
            $this->saveForm(['last_name' => '']);
            $this->fail('eingeschränkte Person nicht entfernen');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('guardians', $e->errors());
        }
        $this->assertNotNull(TransitionGuardian::query()->find($this->mother->id));
        // jede Änderung steht im Protokoll, auch die der Klassenlehrperson
        $this->authority($this->mother->refresh(), GuardianAuthority::Parental);
        $this->saveForm($person + ['authority' => 'information']);
        $this->assertSame(3, DB::table('security_events')->where('action', 'guardian.authority')->count());
    }

    /** Dieselbe Person nicht ein zweites Mal mit anderen Rechten (#937, Auflage 2238), auch nicht durch Umbenennen. */
    public function test_klassenlehrperson_erfasst_eine_person_nicht_doppelt(): void
    {
        $this->father->delete();
        $this->authority($this->mother, GuardianAuthority::None);
        $mother = ['relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => $this->mother->email, 'mobile_phone' => ''];
        $save = fn (array $second): int => app(TransitionFormService::class)->save($this->student->refresh(), ['guardians' => ['1' => $mother, '2' => ['relationship_type' => 'father', 'mobile_phone' => '', 'authority' => 'parental'] + $second]], $this->student->form()->value('lock_version') ?? 0);
        $rejected = fn (array $second) => $this->assertThrows(fn () => $save($second), ValidationException::class, 'schon erfasst');

        $rejected(['last_name' => 'Elternteil', 'first_name' => 'erika', 'email' => '']);
        $rejected(['last_name' => 'Anders', 'first_name' => 'Eva', 'email' => $this->mother->email]);
        $this->assertSame(1, $this->student->guardians()->count());
        $save(['last_name' => 'Vaterteil', 'first_name' => 'Emil', 'email' => '']);
        $this->assertSame(2, $this->student->guardians()->count());
        $rejected(['last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => '']);
        $this->assertSame('Emil', $this->student->guardians()->where('position', 2)->sole()->first_name);
    }

    public function test_primarschule_sieht_nur_die_eigene_einschraenkung(): void
    {
        DeliveryFields::record(fn () => $this->authority($this->mother, GuardianAuthority::Information));
        $this->assertNotContains('authority', DeliveryFields::hidden($this->mother->refresh()));
        $this->authority($this->mother, GuardianAuthority::None);
        $this->assertContains('authority', DeliveryFields::hidden($this->mother->refresh()));
        $this->assertNotContains('authority', DeliveryFields::hidden($this->father->refresh()));
    }

    public function test_einladung_und_brief_ohne_termin(): void
    {
        $this->authority($this->mother, GuardianAuthority::Information);
        $this->prepareAccess($this->mother);
        $this->travel(2)->minutes();
        $before = Mail::sent(ParentAccessMail::class)->count();
        app(ParentInvitations::class)->invite($this->student->refresh());
        Mail::assertNotSent(ParentInvitationMail::class);
        $this->assertSame($before + 1, Mail::sent(ParentAccessMail::class)->count());
    }

    public function test_nicht_eingeladene_stehen_nicht_auf_brief_und_formular(): void
    {
        $this->authority($this->father, GuardianAuthority::None);
        $student = $this->student->refresh()->load('guardians');
        $lines = implode("\n", (new ReflectionMethod(ParentLetter::class, 'address'))->invoke(null, $student));
        $this->assertStringContainsString('Elternteil', $lines);
        $this->assertStringNotContainsString('Vaterteil', $lines);
    }

    public function test_nein_der_neuen_person_wird_gespeichert(): void
    {
        $this->mother->forceFill(['image_recording' => false, 'image_sharing' => false])->save();
        $this->signInParent();
        $this->put('/eltern/angaben/bildverwendung', ['recording' => '0', 'sharing' => '0'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->mother->refresh()->image_answered_at);
    }

    /** Ohne erziehungsberechtigte Person kein Abschluss, auch wenn gar niemand erfasst ist (#942). */
    public function test_abschluss_ohne_erfasste_person_nicht_moeglich(): void
    {
        $forms = app(TransitionFormService::class);
        $forms->form($this->student);
        $missing = fn (): array => $forms->missing(TransitionStudent::query()->with(['form', 'round', 'placementDecisions', 'signatureRequests', 'onsiteSignatures', 'guardians'])->findOrFail($this->student->id));
        $this->assertArrayNotHasKey('guardians.1.authority', $missing());
        TransitionGuardian::query()->where('transition_student_id', $this->student->id)->delete();
        $this->assertArrayHasKey('guardians.1.authority', $missing());
    }

    /** Frühere Meldungen sind nach einer Herabstufung nicht mehr zu sehen (#943, Auflage 2237). */
    public function test_informationsberechtigt_sieht_keine_frueheren_meldungen(): void
    {
        $this->signInParent();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['mobile_phone' => '+41 79 000 00 09']])->assertSessionHasNoErrors();
        $this->assertSame(1, ParentReportItem::query()->count());
        // eine Meldung schon entschieden, eine noch offen
        ParentReportItem::query()->sole()->forceFill(['status' => ParentReportItem::ACCEPTED, 'new_value' => null, 'decided_at' => now()])->save();
        $this->post('/eltern/angaben/korrektur', ['target' => 'guardian', 'values' => ['mobile_phone' => '+41 79 000 00 08']])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->assertParentProps($this->get('/eltern/angaben'), DetailsController::PROPS)['decided']);
        $this->assertSame(1, $this->assertParentProps($this->get('/eltern/uebersicht'), OverviewController::PROPS)['sections']['details']['open_reports']);

        $this->authority($this->mother, GuardianAuthority::Information);
        $this->assertSame([], $this->assertParentProps($this->get('/eltern/angaben'), DetailsController::PROPS)['decided']);
        $this->assertSame(0, $this->assertParentProps($this->get('/eltern/uebersicht'), OverviewController::PROPS)['sections']['details']['open_reports']);
    }
}
