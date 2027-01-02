<?php

namespace Tests\Feature;

use App\Documents\DocumentTemplates;
use App\Models\DeliveredStudent;
use App\Models\MunicipalityDelivery;
use App\Models\PlacementDecision;
use App\Models\SecondTalkRequest;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Retention\Categories\HandoverCategory;
use App\Transition\Bista;
use App\Transition\ClassStatus;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverSheets;
use App\Transition\ReopenReason;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RestrictsStudents;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Antwort der Eltern erfassen, Blätter und Löschen der weiteren Angaben (#1081, UT13). Nur erfundene Daten. */
final class HandoverRecordingTest extends TestCase
{
    use RefreshDatabase, RestrictsStudents, RoleModelFixtures, TransitionFixtures;

    private TransitionGuardian $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'first_name' => 'Nora', 'last_name' => 'Beispiel']);
        $form = TransitionForm::factory()->create(['transition_student_id' => $this->student->id]);
        $form->forceFill(['remarks' => 'KOEDER-Bemerkung', 'has_attachments' => true, 'special_needs_required' => true, 'special_attention_note' => 'KOEDER-Augenmerk'])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $this->student->id]);
        foreach ([1, 2] as $stage) {
            PlacementDecision::query()->create(['transition_student_id' => $this->student->id, 'stage' => $stage])
                ->forceFill(['division' => 'A', 'conversation_remark' => 'KOEDER-Gespräch', 'file_note' => $stage === 2 ? 'KOEDER-Notiz' : null])->save();
        }
        TransitionStudentDetail::query()->create(['transition_student_id' => $this->student->id, 'gender' => 'female', 'isr' => 'yes',
            'personal' => ['call_name' => 'Lia', 'place_of_origin' => 'Musterhausen'], 'schooling' => ['external_school' => 'KOEDER-Schule', 'division' => 'A'], 'special' => ['allergies' => 'KOEDER-Nüsse']]);
    }

    private function student(): TransitionStudent
    {
        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    private function url(string $path = '/eltern/1/einwilligung'): string
    {
        return '/uebertritt/kinder/'.$this->student->id.$path;
    }

    private function complete(): void
    {
        TransitionForm::query()->where('transition_student_id', $this->student->id)->toBase()->update(['submitted_at' => now()]);
        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
    }

    /** @return array{int, int, int, int} */
    private function nightly(): array
    {
        $count = (new HandoverCategory)->process($this->round, CarbonImmutable::now(), true);

        return [$count->deleted, $count->deferredAppeal, $count->deferredRestricted, $count->failed];
    }

    private function assertErased(): void
    {
        $student = $this->student();
        $this->assertNotNull($student->handover_erased_at);
        $this->assertSame(0, $student->measures()->count());
        $this->assertNull($student->form->remarks);
        $this->assertNull($student->form->special_attention_note);
        $this->assertFalse($student->form->has_attachments);
        $this->assertFalse((bool) $student->form->special_needs_required);
        foreach ($student->placementDecisions as $decision) {
            $this->assertNull($decision->conversation_remark);
            $this->assertNull($decision->file_note);
            $this->assertSame('A', $decision->division, 'Zuteilung bleibt');
        }
        $this->assertSame(['female', null, ['call_name' => 'Lia'], ['division' => 'A'], null],
            [$student->details->gender, $student->details->isr, $student->details->personal, $student->details->schooling, $student->details->special]);
        $this->assertNotContains('isr', Bista::missing($student->bista_missing_mask));
    }

    private function assertKept(): void
    {
        $this->assertNull($this->student()->handover_erased_at);
        $this->assertSame('KOEDER-Bemerkung', $this->student()->form->remarks);
    }

    public function test_lehrperson_erfasst_ein_ja_nur_ab_unterschriebenem_blatt(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['consent' => ''])->assertSessionHasErrors('consent');
        $this->put($this->url(), ['consent' => '1'])->assertSessionHasErrors('signed');
        $this->put($this->url(), ['consent' => '1', 'signed' => true])->assertSessionHasNoErrors();
        $this->assertSame(HandoverConsent::YES, HandoverConsent::state($this->student()));
        $this->assertNotNull($this->student()->handover_informed_at);
        $this->get($this->url(''))->assertInertia(fn (AssertableInertia $p) => $p->where('handover.state', 'yes')->where('handover.persons.0.answer', 'yes')
            ->where('handover.editable', true)->where('remarks.remarks', 'KOEDER-Bemerkung'));
        $this->complete();
        $this->put($this->url(), ['consent' => '0'])->assertSessionHasErrors('consent');
        $this->assertSame([1, 0, 0, 0], $this->nightly(), 'nur das Kind ohne Antwort');
        $this->assertKept();
    }

    public function test_nein_loescht_sofort_und_laesst_nichts_mehr_erfassen(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['consent' => '0'])->assertSessionHasNoErrors();
        $this->assertErased();
        $page = $this->get($this->url(''))->assertOk();
        $page->assertInertia(fn (AssertableInertia $p) => $p->where('handover.collects', false)->where('remarks', null)->where('special_needs_page', false));
        $this->assertStringNotContainsString('KOEDER', (string) $page->getContent());
        $this->get($this->url('/weitere-angaben.pdf'))->assertNotFound();

        // eine früher geöffnete Seite
        $forms = app(TransitionFormService::class);
        $forms->save($this->student(), ['guardians' => [1 => ['relationship_type' => 'mother', 'last_name' => 'Beispiel', 'first_name' => 'Nora']], 'ze1' => ['division' => 'B', 'conversation_remark' => 'neu', 'has_attachments' => true], 'remarks' => ['remarks' => 'neu'],
            'schooling' => ['external_school' => 'neu', 'reviewed' => true], 'special_needs_required' => true], TransitionFormService::version($this->student()));
        $student = $this->student();
        $this->assertSame([null, false, null, 'B'], [$student->form->remarks, $student->form->has_attachments, $student->placementDecisions->firstWhere('stage', 1)->conversation_remark, $student->placementDecisions->firstWhere('stage', 1)->division]);
        $this->assertArrayNotHasKey('external_school', $student->details->schooling);

        // mit einem Ja geht es weiter, Gelöschtes kommt nicht zurück
        $this->put($this->url(), ['consent' => '1', 'signed' => true])->assertSessionHasNoErrors();
        $this->assertTrue(HandoverConsent::collects($this->student()));
        $this->assertNull($this->student()->form->remarks);
        $this->assertSame(1, DB::table('security_events')->where('action', 'handover_consent.erased')->count());
    }

    public function test_ohne_antwort_loescht_der_taegliche_lauf_nach_dem_abschluss_der_klasse(): void
    {
        $this->assertSame([0, 0, 0, 0], $this->nightly());
        $this->assertKept();
        $this->complete();
        $this->assertSame($this->class->students()->count(), $this->nightly()[0], 'alle Kinder ohne Ja, nicht nur jene mit Angaben');
        $this->assertErased();
        $this->assertSame([0, 0, 0, 0], $this->nightly());

        app(TransitionFormService::class)->reopen($this->student(), ReopenReason::cases()[0]);
        $this->assertTrue(HandoverConsent::collects($this->student()), 'wieder geöffnet');
    }

    public function test_rekurs_und_einschraenkung_sperren_zuerst_und_loeschen_danach(): void
    {
        $this->signInTeacher();
        $this->complete();
        $decision = new PlacementDecision;
        $decision->forceFill(['transition_student_id' => $this->student->id, 'stage' => 3, 'referred_on' => now()->subDay()->toDateString()])->save();
        $this->assertFalse(HandoverConsent::answer($this->guardian, false));
        $this->assertKept();
        $this->assertFalse(HandoverConsent::collects($this->student()));
        $this->assertStringNotContainsString('KOEDER', (string) $this->get($this->url(''))->assertOk()->getContent(), 'auch für die Klassenlehrperson gesperrt');
        $this->assertSame(1, $this->nightly()[1]);
        $decision->delete();
        $this->restrictStudent($this->student);
        $this->assertSame(1, $this->nightly()[2]);
        $this->assertKept();
    }

    private function signature(string $kind): SignatureRequest
    {
        $request = new SignatureRequest;
        $request->forceFill(['transition_student_id' => $this->student->id, 'document_kind' => $kind, 'status' => 'sent', 'provider' => 'fake', 'initiated_by_type' => 'user', 'sent_at' => now(), 'includes_second_stage' => false])->save();

        return $request;
    }

    public function test_unterschrift_der_beilage_wird_zurueckgezogen(): void
    {
        $request = $this->signature(SignatureRequest::KIND_SPECIAL_NEEDS);
        $form = $this->signature(SignatureRequest::KIND_FORM);
        HandoverConsent::answer($this->guardian, false);
        $this->assertSame('withdrawn', $request->refresh()->status);
        $this->assertSame('sent', $form->refresh()->status);
    }

    public function test_blaetter_nennen_nur_was_sie_duerfen(): void
    {
        $this->signInTeacher();
        $this->get($this->url('/einwilligung.pdf?person=1'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($this->url('/einwilligung.pdf?person=2'))->assertNotFound();
        $this->get($this->url('/weitere-angaben.pdf'))->assertOk();
        $entries = json_encode(HandoverSheets::entries($this->student()), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['KOEDER-Bemerkung', 'KOEDER-Gespräch', 'KOEDER-Notiz', 'KOEDER-Schule'] as $expected) {
            $this->assertStringContainsString($expected, $entries);
        }
        $this->assertStringNotContainsString('Nüsse', $entries, 'sieht die Klassenlehrperson nicht');
        // geänderter Text heisst neue Fassung in HandoverConsent::TEXT
        $this->assertSame(['2027-01' => 'a423cd0dbd580186'], [HandoverConsent::TEXT => substr(hash('sha256', HandoverSheets::CONSENT), 0, 16)]);
        $this->assertSame([], DocumentTemplates::missing(HandoverSheets::CONSENT, ['kind' => 'x', 'person' => 'x', 'schule' => 'x', 'kontakt' => 'x']));
    }

    public function test_sekretariat_erfasst_widerruf_auch_nach_dem_abschluss_der_einschulung(): void
    {
        HandoverConsent::answer($this->guardian, true);
        $this->complete();
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $url = '/verwaltung/kinder/'.$this->student->id.'/eltern/1/einwilligung';
        $this->login(User::factory()->role('editor')->withTwoFactor()->create());
        $this->put($url, ['consent' => '1', 'signed' => true])->assertSessionHasErrors('consent');
        $this->put($url, ['consent' => '0'])->assertSessionHasNoErrors();
        $this->assertErased();
        $this->login(User::factory()->role('reader')->withTwoFactor()->create());
        $this->put($url, ['consent' => '0'])->assertForbidden();
    }

    public function test_frueheres_nein_faellt_erst_mit_neuem_ja_aller_weg(): void
    {
        $second = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'first_name' => 'Urs', 'last_name' => 'Muster']);
        HandoverConsent::answer($this->guardian, true);
        HandoverConsent::answer($second, false);
        $this->travel(1)->minutes();
        $second->refresh()->delete();
        $this->assertSame(HandoverConsent::NO, HandoverConsent::state($this->student()), 'das frühere Ja genügt nicht');
        $this->travel(1)->minutes();
        $third = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'first_name' => 'Ida', 'last_name' => 'Muster']);
        $this->signInTeacher();
        $this->put($this->url(), ['consent' => '1', 'signed' => true])->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'gilt weiter'));
        $this->assertSame(HandoverConsent::NO, HandoverConsent::state($this->student()));
        $this->assertTrue(HandoverConsent::props($this->student())['earlier_refusal']);
        HandoverConsent::answer($third->refresh(), true);
        $this->assertSame(HandoverConsent::YES, HandoverConsent::state($this->student()));
        $this->assertTrue(HandoverConsent::collects($this->student()));
        $this->assertContains('isr', Bista::missing($this->student()->bista_missing_mask), 'wieder zu erfassen');
    }

    public function test_ja_nur_mit_elterlicher_sorge_und_schreibfehler_aendern_nichts(): void
    {
        HandoverConsent::answer($this->guardian, true);
        $this->guardian->refresh()->forceFill(['last_name' => 'Beispiell'])->save();
        $this->assertSame(HandoverConsent::YES, HandoverConsent::state($this->student()));
        $this->guardian->refresh()->forceFill(['first_name' => 'Petra', 'last_name' => 'Anders'])->save();
        $this->assertSame(HandoverConsent::OPEN, HandoverConsent::state($this->student()));
        $this->guardian->refresh()->forceFill(['details' => ['custody' => 'no']])->save();
        $this->signInTeacher();
        $this->put($this->url(), ['consent' => '1', 'signed' => true])->assertSessionHasErrors('consent');
        $this->assertFalse(HandoverConsent::props($this->student())['persons'][0]['printable']);
    }

    public function test_nachricht_zum_zweitgespraech_und_gelieferter_stand_werden_mitgeloescht(): void
    {
        $request = new SecondTalkRequest;
        $request->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'message' => 'KOEDER-Nachricht', 'requested_at' => now()])->save();
        $delivery = MunicipalityDelivery::query()->create(['invited_at' => now(), 'due_on' => now()->addMonth()->toDateString(), 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->class->school->sending_municipality_id]);
        (new DeliveredStudent)->forceFill(['municipality_delivery_id' => $delivery->id, 'transition_student_id' => $this->student->id,
            'payload' => ['given_name' => 'Zoë', 'external_school' => 'KOEDER'], 'protected_payload' => ['nationality_code' => 'CH', 'allergies' => 'KOEDER']])->save();
        HandoverConsent::answer($this->guardian, false);
        $this->assertNull($request->refresh()->message);
        $entry = DeliveredStudent::query()->sole();
        $this->assertSame([['given_name' => 'Zoë'], ['nationality_code' => 'CH']], [$entry->payload, $entry->protected_payload]);
    }
}
