<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Mail\RoleRequestMail;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\ConversationSlot;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\ParentAccess;
use App\Models\ParentPreliminaryResponse;
use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\RoleRequest;
use App\Models\SecondarySchoolHouse;
use App\Models\SignatureRequest;
use App\Models\SignatureSignee;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\ConversationAppointments;
use App\Transition\SubjectAccess\SubjectAccessPdf;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\Unit\MemoryZipTest;

/**
 * Auskunft nach § 20 IDG (#23, Entscheide U60–U63, Auflagen 930–956; «gelöscht am» aus den Löschfristen #260; Kopien als ZIP
 * #259, Auflagen 1005–1011). Nur erfundene Daten.
 */
final class SubjectAccessTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    private const REMARK = 'ERFUNDENE-GESPRAECHSBEMERKUNG';

    private const WISH_TEXT = 'ERFUNDENER-WUNSCHTEXT';

    private TransitionStudent $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->student->forceFill(['escola_student_id' => 987654, 'escola_link_confirmed_at' => now(), 'street_address' => 'Erfundenweg 7', 'locality' => 'Erfundenstadt'])->save();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'remarks' => 'ERFUNDENE-FORMULARBEMERKUNG'])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => 'disagreed', 'conversation_remark' => self::REMARK,
        ]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'A',
            'referred_on' => '2027-03-20', 'decided_on' => '2027-04-01', 'decision_reference' => 'SP-2027-11', 'appeal_filed_on' => '2027-05-02', 'appeal_outcome' => 'confirmed',
        ]);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother',
            'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika@schule.example', 'mobile_phone' => '000 000 00 01']);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father',
            'last_name' => 'Zweitperson', 'first_name' => 'Zeno', 'email' => 'zeno@schule.example', 'mobile_phone' => '000 000 00 02']);
        PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'transition_round_id' => $this->round->id,
            'kind' => 'not_with_student', 'target_student_id' => $this->other->id, 'content' => null]);
        // bisheriger Freitext «Mit wem» (kann Namen Dritter enthalten)
        PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'transition_round_id' => $this->round->id,
            'kind' => 'companion', 'content' => self::WISH_TEXT]);
        // Testerin nennt Bärtschi in einem eigenen Wunsch
        PlacementWish::factory()->create(['transition_student_id' => $this->other->id, 'transition_round_id' => $this->round->id,
            'kind' => 'with_student', 'target_student_id' => $this->student->id, 'content' => null]);
        PlacementWish::factory()->create(['transition_student_id' => $this->other->id, 'transition_round_id' => $this->round->id,
            'kind' => 'companion', 'content' => 'FREMDER-WUNSCH']);
    }

    public function test_ohne_zusatzrolle_kein_zugang_auch_nicht_fuer_admin(): void
    {
        $this->signIn('admin');
        $this->get($this->url())->assertForbidden();
        $this->post($this->url(), $this->valid())->assertForbidden();
        $this->get('/verwaltung/kinder/'.$this->student->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', false));
        $this->assertNotContains('subject_access.export', Abilities::roles()['admin']);
    }

    public function test_zusatzrolle_gibt_das_recht_und_zeigt_den_abschnitt(): void
    {
        $user = $this->signInWithSubjectAccess('school_head');
        $this->assertSame(['school_head', 'subject_access'], $user->roleNames());
        $this->get('/verwaltung/kinder/'.$this->student->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', true));
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/kinder/auskunft')
            ->has('guardians', 2)
            ->where('omitted', fn ($titles): bool => collect($titles)->contains('AHV-Nummer')));
    }

    public function test_administration_bekommt_die_zusatzrolle_per_antrag_und_exportiert(): void
    {
        // Entscheid 13.12.2026 (Auflagen 925, 926 aufgehoben): Hauptrolle Administration erlaubt, Bestätigung durch eine
        // andere Person der Administration
        $this->signIn('admin');
        $target = User::factory()->role('admin')->withTwoFactor()->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'subject_access', 'mandate_reference' => 'DS-2027/15'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();
        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $this->assertSame('approved', $request->refresh()->status);

        $target->refresh();
        $this->assertSame('admin', $target->role);
        $this->assertTrue($target->hasSubjectAccess());
        $this->assertSame(['admin', 'subject_access'], $target->roleNames());
        $this->actingAs($target)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get('/verwaltung/kinder/'.$this->student->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subject_access', true));
        $this->get($this->url())->assertOk();
        $this->post($this->url(), $this->valid())->assertOk();
        $this->assertTrue(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_alle_rollen_und_primar_verwaltung_haben_die_zusatzrolle_nie(): void
    {
        // auch wenn subject_access_at (z. B. aus Altbestand) gesetzt ist
        foreach ([User::factory()->role('primary_office')->subjectAccess()->make(), User::factory()->role(User::TEST_ALL)->subjectAccess()->make()] as $user) {
            $this->assertNotNull($user->subject_access_at);
            $this->assertFalse($user->hasSubjectAccess());
            $this->assertNotContains(User::SUBJECT_ACCESS, $user->roleNames());
        }
    }

    public function test_rollenwechsel_entzieht_die_zusatzrolle_und_testpersonen_erhalten_sie_nie(): void
    {
        $user = User::factory()->role('school_head')->subjectAccess()->create();
        $this->assertTrue($user->hasSubjectAccess());
        $user->forceFill(['role' => 'editor'])->save();
        $this->assertNull($user->fresh()?->subject_access_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'subject_access.role_revoked')->exists());

        // Deaktivieren entzieht die Zusatzrolle ebenfalls, Protokoll nach dem Speichern
        $other = User::factory()->role('secretariat')->subjectAccess()->create();
        $other->forceFill(['disabled_at' => now()])->save();
        $this->assertNull($other->fresh()?->subject_access_at);
        $this->assertSame(2, DB::table('security_events')->where('action', 'subject_access.role_revoked')->count());
        // ohne Zusatzrolle kein weiterer Eintrag
        $other->forceFill(['disabled_at' => null])->save();
        $other->forceFill(['role' => 'admin'])->save();
        $this->assertSame(2, DB::table('security_events')->where('action', 'subject_access.role_revoked')->count());

        $persona = User::factory()->role('school_head')->subjectAccess()->create(['is_test_persona' => true, 'email' => 'auskunft@testpersonen.registry.example']);
        $this->assertSame(['school_head'], $persona->roleNames());
    }

    public function test_befehl_weist_nur_mit_auftrag_zu_und_entzieht(): void
    {
        $user = User::factory()->role('secretariat')->create(['email' => 'sekretariat@schule.example']);
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example'])->assertFailed();
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--auftrag' => 'Erika Müller'])->assertFailed();
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--auftrag' => 'DS-2027/4'])->assertSuccessful();
        $this->assertNotNull($user->fresh()?->subject_access_at);
        $event = DB::table('security_events')->where('action', 'subject_access.role_granted')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('DS-2027/4', (string) $event->reason);

        $this->assertStringContainsString('"via":"command"', (string) $event->details);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'granted' && $mail->hasTo('sekretariat@schule.example'));

        // Entziehen ebenfalls nur mit Auftragsreferenz (gleiche Prüfung)
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--entziehen' => true])->assertFailed();
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--entziehen' => true, '--auftrag' => 'Erika Müller'])->assertFailed();
        $this->assertNotNull($user->fresh()?->subject_access_at);
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--entziehen' => true, '--auftrag' => 'DS-2027/4b'])->assertSuccessful();
        $this->assertNull($user->fresh()?->subject_access_at);
        $revoked = DB::table('security_events')->where('action', 'subject_access.role_revoked')->first();
        $this->assertNotNull($revoked);
        $this->assertSame('DS-2027/4b', $revoked->reason);
        $this->assertStringContainsString('"via":"command"', (string) $revoked->details);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'withdrawn' && $mail->hasTo('sekretariat@schule.example'));

        // schon entzogen: kein weiterer Eintrag, keine weitere Mitteilung
        $this->artisan('registry:auskunft-rolle', ['email' => 'sekretariat@schule.example', '--entziehen' => true, '--auftrag' => 'DS-2027/4b'])->assertSuccessful();
        $this->assertSame(1, DB::table('security_events')->where('action', 'subject_access.role_revoked')->count());
        $this->assertCount(1, Mail::queued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'withdrawn' && $mail->hasTo('sekretariat@schule.example')));
    }

    public function test_befehl_weist_administration_zu_aber_keine_testperson(): void
    {
        // Entscheid 13.12.2026: auch auf dem Notweg ist die Hauptrolle Administration erlaubt
        $user = User::factory()->role('admin')->create(['email' => 'technik@schule.example']);
        $this->artisan('registry:auskunft-rolle', ['email' => 'technik@schule.example', '--auftrag' => 'DS-2027/5'])->assertSuccessful();
        $this->assertNotNull($user->fresh()?->subject_access_at);

        $persona = User::factory()->role('editor')->create(['is_test_persona' => true, 'email' => 'auskunft@testpersonen.registry.example']);
        $this->artisan('registry:auskunft-rolle', ['email' => 'auskunft@testpersonen.registry.example', '--auftrag' => 'DS-2027/5'])->assertFailed();
        $this->assertNull($persona->fresh()?->subject_access_at);
    }

    public function test_nach_bestaetigtem_antrag_auskunft_erlaubt_und_nach_entzug_verboten(): void
    {
        // #261: Antrag durch die Administration, Bestätigung durch eine zweite berechtigte Person (hier die Schulleitung
        // Sek), Entzug in der Benutzerverwaltung
        $admin = $this->signIn('admin');
        $target = User::factory()->role('secretariat')->withTwoFactor()->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'subject_access', 'mandate_reference' => 'DS-2027/6'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();

        $this->signIn('school_head');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();

        $this->actingAs($target->refresh())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($this->url())->assertOk();

        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/6'])->assertRedirect();

        $this->actingAs($target->refresh())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($this->url())->assertForbidden();
    }

    public function test_ohne_frischen_zweiten_faktor_zur_bestaetigung(): void
    {
        $user = User::factory()->role('school_head')->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user);
        $this->get($this->url())->assertRedirect();
        $response = $this->post($this->url(), $this->valid());
        $this->assertTrue($response->isRedirect());
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_pflichtangaben_und_geschaeftsnummer_werden_geprueft(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url(), ['subject' => 'student', 'format' => 'json'])
            ->assertSessionHasErrors(['requester', 'reference', 'confirmed', 'authority_confirmed']);
        $this->post($this->url(), $this->valid(['reference' => 'Müller; Anna']))->assertSessionHasErrors('reference');
        // mindestens eine Ziffer: ein Name ist keine Geschäftsnummer
        $this->post($this->url(), $this->valid(['reference' => 'Anna Muster']))->assertSessionHasErrors('reference');
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
        $this->post($this->url(), $this->valid(['subject' => 'guardian_3']))->assertSessionHasErrors('subject');
        $this->post($this->url(), $this->valid(['format' => 'xml']))->assertSessionHasErrors('format');
        // Auskunft über eine erziehungsberechtigte Person: ohne gesuchstellende Person und ohne Vertretungsbefugnis
        $this->post($this->url(), ['subject' => 'guardian_1', 'format' => 'json', 'reference' => 'DS-1', 'confirmed' => '1'])
            ->assertOk();
    }

    public function test_eingaben_bleiben_nach_einem_fehler_erhalten(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $this->from($this->url())->post($this->url(), [
            'subject' => 'student', 'requester' => 'guardian_1', 'format' => 'json', 'reference' => 'Anna Muster',
            'confirmed' => '1', 'free_text' => '1', 'unbekannt' => 'x',
        ])->assertRedirect($this->url())->assertSessionHasErrors(['reference', 'authority_confirmed']);
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('old', [
                'subject' => 'student', 'requester' => 'guardian_1', 'format' => 'json', 'reference' => 'Anna Muster',
                'confirmed' => '1', 'free_text' => '1',
            ]));
        // ohne vorherigen Fehler keine Eingaben
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('old', []));
    }

    public function test_auskunft_kind_als_json_fuer_schulleitung(): void
    {
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()
            ->forceFill(['reviewed_at' => null, 'reviewed_by_id' => null, 'review_cause' => 'change'])->save();
        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid());
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment; filename="auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json"', $disposition);
        $this->assertStringNotContainsString($this->student->id, $disposition);

        $json = $this->decode($response);
        $this->assertSame(SubjectAccessReport::SCHEMA, $json['schema']);
        $categories = collect($json['categories'])->keyBy('key');
        // Zweck, Rechtsgrundlage und Löschfrist je Kategorie
        foreach ($categories as $category) {
            $this->assertNotSame('', $category['purpose']);
            $this->assertNotSame('', $category['legal_basis']);
            $this->assertNotSame('', $category['retention']);
        }
        $this->assertPlainLanguage($json);
        // Schulleitung: ohne K3 und K5 (Auflage 931; Teilauskunft nach eigenen Rechten)
        foreach (['ahv', 'special_details'] as $key) {
            $this->assertSame('omitted', $categories[$key]['status'], $key);
        }
        foreach (['master', 'personal', 'guardians', 'form', 'placement', 'board', 'wishes'] as $key) {
            $this->assertSame('data', $categories[$key]['status'], $key);
        }
        $this->assertSame('empty', $categories['hearing']['status']);
        $this->assertSame('Keine Angaben.', $categories['hearing']['status_label']);

        $text = (string) $response->getContent();
        $this->assertStringContainsString('SP-2027-11', $text);
        $this->assertStringContainsString('Entscheid der Schulpflege bestätigt', $text);
        $this->assertStringContainsString('Anlass der erneuten Prüfung', $text);
        $this->assertStringContainsString('Nachträgliche Änderung', $text);
        $this->assertStringContainsString('Erfundenweg 7', $text);
        // Freitexte ohne Bestätigung nicht im Klartext (Auflage 951)
        $this->assertStringNotContainsString(self::REMARK, $text);
        $this->assertStringNotContainsString(self::WISH_TEXT, $text);
        $this->assertStringNotContainsString('ERFUNDENE-FORMULARBEMERKUNG', $text);
        $this->assertStringContainsString(SubjectAccessReport::FREE_TEXT_HIDDEN, $text);
        // andere Kinder geschwärzt, Nennungen nur als Anzahl (Auflage 938)
        $this->assertStringContainsString('ein anderes Kind', $text);
        $this->assertStringContainsString('In Wünschen anderer Eltern genannt', $text);
        $this->assertStringNotContainsString('Testerin', $text);
        $this->assertStringNotContainsString('FREMDER-WUNSCH', $text);
        // verbotene Werte (Auflage 932)
        $this->assertStringNotContainsString('987654', $text);
        $this->assertStringNotContainsString($this->other->id, $text);
        $this->assertStringNotContainsString('_reads', $text);
        // Kind als gesuchstellende Person: Kontaktangaben der Eltern nur «erfasst»
        $this->assertStringNotContainsString('erika@schule.example', $text);
        $this->assertNotEmpty($json['recipients']);
        $this->assertNotEmpty($json['not_included']);
    }

    public function test_varianten_der_klasseneinteilung_sind_als_entwurf_enthalten(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Probe']);
        $variant = new ClassAssignmentVariant;
        $variant->forceFill(['transition_round_id' => $this->round->id, 'label' => 'A', 'origin' => ClassAssignmentVariant::FROM_EMPTY])->save();
        (new ClassAssignmentVariantPlace)->forceFill(['transition_round_id' => $this->round->id, 'class_assignment_variant_id' => $variant->id,
            'transition_student_id' => $this->student->id, 'secondary_school_house_id' => $house->id])->save();

        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid())->assertOk();
        $this->assertSame('data', collect($this->decode($response)['categories'])->keyBy('key')['class_assignment']['status']);
        $this->assertStringContainsString('Entwurf, nicht gültig', (string) $response->getContent());
        $this->assertStringContainsString('Schulhaus Probe', (string) $response->getContent());
    }

    public function test_termin_nennt_dauer_und_wer_das_fenster_belegt_hat(): void
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays(9), 'duration_minutes' => 25])->save();
        app(ConversationAppointments::class)->planInSlot($this->student, $slot, null, 0);
        $this->signInWithSubjectAccess('school_head');
        $category = collect($this->decode($this->post($this->url(), $this->valid()))['categories'])->firstWhere('key', 'appointment');
        $text = json_encode($category, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('25 Minuten', $text);
        $this->assertStringContainsString('von der Klassenlehrperson belegt', $text);
    }

    /** Nachweis der Überweisung (#829, Auflage 2433); frühere Überweisungen haben ihn nicht */
    public function test_auskunft_nennt_wer_ueberwiesen_hat(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $board = fn (): string => json_encode(collect($this->decode($this->post($this->url(), $this->valid()))['categories'])->firstWhere('key', 'board'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Schulleitung der Primarschule', $board());
        PlacementDecision::query()->where('stage', 3)->firstOrFail()->forceFill(['referral_responsible' => 'primary_head', 'referral_recorded_at' => '2027-03-22 09:00:00'])->save();
        $this->assertStringContainsString('Schulleitung der Primarschule', $board());
        $this->assertStringContainsString('22.03.2027', $board());
    }

    public function test_freitexte_nur_mit_bestaetigung_im_klartext(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $text = (string) $this->post($this->url(), $this->valid(['free_text' => '1']))->assertOk()->getContent();
        $this->assertStringContainsString(self::REMARK, $text);
        $this->assertStringContainsString(self::WISH_TEXT, $text);
        $this->assertStringNotContainsString('FREMDER-WUNSCH', $text);
    }

    public function test_gesuch_einer_erziehungsberechtigten_person_zeigt_die_andere_nur_als_erfasst(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $text = (string) $this->post($this->url(), $this->valid(['requester' => 'guardian_1']))->assertOk()->getContent();
        $this->assertStringContainsString('erika@schule.example', $text);
        $this->assertStringNotContainsString('zeno@schule.example', $text);
        $this->assertStringNotContainsString('Zweitperson', $text);
        $this->assertStringContainsString(SubjectAccessReport::RECORDED, $text);
    }

    public function test_gesuch_des_kindes_ohne_werte_der_eltern(): void
    {
        [$mother, $father] = [$this->guardian(1), $this->guardian(2)];
        $motherAccess = $this->parentAccess($mother, ['no_access_at' => now()->subDays(3), 'locked_at' => now()->subDay()]);
        $fatherAccess = $this->parentAccess($father, ['revoked_at' => now()->subDays(2)]);
        $this->reportItem($mother, $motherAccess, 'guardian', 'email', 'merk-mutter@eltern.example');
        $this->reportItem($father, $fatherAccess, 'second_guardian', 'last_name', 'MERKZWEITNAME');
        $this->reportItem($mother, $motherAccess, 'student', 'given_name', 'MERKKINDNAME');
        $preliminary = new ParentPreliminaryResponse;
        $preliminary->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $motherAccess->id, 'response' => 'discuss'])->save();

        $this->signInWithSubjectAccess('school_head');
        $text = (string) $this->post($this->url(), $this->valid())->assertOk()->getContent();
        // keine E-Mail, kein gemeldeter Wert eines Elternteils, kein Vermerk und kein Stand des Elternzugangs (Auflage 956)
        $this->assertStringNotContainsString('@', $text);
        $this->assertStringNotContainsString('MERKZWEITNAME', $text);
        $this->assertStringNotContainsString('kein Elternzugang» seit', $text);
        $this->assertStringNotContainsString('Gesperrt am', $text);
        $this->assertStringNotContainsString('Widerrufen am', $text);
        // Meldung zum Kind mit Wert
        $this->assertStringContainsString('MERKKINDNAME', $text);
        $categories = collect($this->decode($this->post($this->url(), $this->valid())))->get('categories');
        $byKey = collect($categories)->keyBy('key');
        $this->assertSame('data', $byKey['parent_access']['status']);
        $this->assertSame('data', $byKey['parent_reports']['status']);
        $this->assertSame('data', $byKey['preliminary']['status']);
        $this->assertSame([[['label' => 'Person', 'value' => 'Erziehungsberechtigte Person 1'], ['label' => 'Vorinformation', 'value' => SubjectAccessReport::RECORDED]]], $byKey['preliminary']['entries']);
        $this->assertSame(SubjectAccessReport::RECORDED, collect($byKey['parent_access']['entries'][0])->firstWhere('label', 'Elternzugang')['value'] ?? null);

        // Gegenprobe: Gesuch der Mutter zeigt ihre eigenen Werte
        $own = (string) $this->post($this->url(), $this->valid(['requester' => 'guardian_1']))->assertOk()->getContent();
        $this->assertStringContainsString('merk-mutter@eltern.example', $own);
        $this->assertStringContainsString('kein Elternzugang» seit', $own);
        $this->assertStringNotContainsString('MERKZWEITNAME', $own);
    }

    public function test_throttle_nach_zehn_anfragen(): void
    {
        $this->signInWithSubjectAccess('school_head');
        for ($i = 0; $i < 10; $i++) {
            $this->post($this->url(), ['subject' => 'student'])->assertSessionHasErrors('reference');
        }
        $this->post($this->url(), $this->valid())->assertStatus(429);
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_auskunft_ueber_erziehungsberechtigte_ohne_kind_und_ohne_zweite_person(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), ['subject' => 'guardian_2', 'format' => 'json', 'reference' => 'DS 2027.5', 'confirmed' => '1'])->assertOk();
        $this->assertStringContainsString('auskunft-erziehungsberechtigte-2-DS-2027-5-', (string) $response->headers->get('Content-Disposition'));
        $text = (string) $response->getContent();
        $json = $this->decode($response);
        $this->assertSame(['type' => 'guardian', 'guardian_position' => 2], $json['subject']);
        $this->assertStringContainsString('zeno@schule.example', $text);
        $this->assertStringNotContainsString('erika@schule.example', $text);
        $this->assertStringNotContainsString('Zoë', $text);
        $this->assertStringNotContainsString('Bärtschi', $text);
        $this->assertStringNotContainsString('Abteilung', $text);
        $this->assertSame([], $json['recipients']);
    }

    public function test_anwesenheit_mit_wert_nur_fuer_die_gesuchstellende_person(): void
    {
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->sole()->forceFill(['guardians_present' => '1'])->save();
        foreach (['guardian_1', 'teacher'] as $role) {
            $row = new OnsiteSignature(['transition_student_id' => $this->student->id, 'document' => 'ze1', 'signer_role' => $role]);
            $row->setTypedName('Erfundener Name');
            $row->signed_at = now();
            $row->save();
        }
        $request = SignatureRequest::query()->create(['transition_student_id' => $this->student->id, 'document_kind' => 'form', 'includes_second_stage' => false, 'provider' => 'fake', 'initiated_by_type' => 'user', 'initiated_by_user_id' => User::factory()->create()->id]);
        SignatureSignee::query()->create(['signature_request_id' => $request->id, 'role' => 'guardian', 'transition_guardian_id' => $this->guardian(1)->id, 'signing_order' => 1, 'signature_field' => 'guardian']);
        $this->signInWithSubjectAccess('school_head');
        $expected = ['student' => ['erfasst', 'erfasst'], 'guardian_1' => ['anwesend', 'erfasst'], 'guardian_2' => ['erfasst', 'nicht anwesend']];
        foreach ($expected as $requester => $values) {
            $json = $this->decode($this->post($this->url(), $this->valid(['requester' => $requester]))->assertOk());
            $fields = collect(collect($json['categories'])->keyBy('key')['placement']['entries'][0])->filter(fn (array $f): bool => str_starts_with($f['label'], 'Anwesenheit am Gespräch: '));
            $this->assertSame($values, $fields->pluck('value')->all(), $requester);
            // auch die Unterschriften verraten nicht, wer da war
            foreach (['onsite_signatures', 'signatures'] as $key) {
                $text = (string) json_encode(collect($json['categories'])->keyBy('key')[$key]['entries'], JSON_UNESCAPED_UNICODE);
                $this->assertStringContainsString('Unterschriften der erziehungsberechtigten Personen', $text);
                $this->assertStringNotContainsString('Andere erziehungsberechtigte Person', $text);
                if ($requester !== 'guardian_1') {
                    $this->assertStringNotContainsString('Erziehungsberechtigte Person 1', $text, $requester.' '.$key);
                }
            }
        }
        // auch wenn die Anwesenheit inzwischen gelöscht ist
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->update(['guardians_present' => null]);
        $json = $this->decode($this->post($this->url(), $this->valid(['requester' => 'guardian_2']))->assertOk());
        foreach (['onsite_signatures', 'signatures'] as $key) {
            $text = (string) json_encode(collect($json['categories'])->keyBy('key')[$key]['entries'], JSON_UNESCAPED_UNICODE);
            $this->assertStringContainsString('Unterschriften der erziehungsberechtigten Personen', $text);
            $this->assertStringNotContainsString('Andere erziehungsberechtigte Person', $text);
        }
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->sole()->forceFill(['guardians_present' => '1'])->save();
        foreach ([1 => 'anwesend', 2 => 'nicht anwesend'] as $position => $value) {
            $json = $this->decode($this->post($this->url(), $this->valid(['subject' => 'guardian_'.$position]))->assertOk());
            $entries = collect($json['categories'])->keyBy('key')['attendance']['entries'];
            $this->assertSame([[['label' => 'Gespräch', 'value' => 'Zuteilungsentscheid 1'], ['label' => 'Anwesenheit', 'value' => $value]]], $entries);
        }
    }

    public function test_sekretariat_erhaelt_ahv_und_teilauskunft_nach_eigenen_rechten(): void
    {
        $this->signInWithSubjectAccess('secretariat');
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame('data', $categories['ahv']['status']);
        // Sekretariat ohne Zuteilung (read_sensitive) und ohne K4 (Auflage 952)
        $this->assertSame('omitted', $categories['placement']['status']);
        $this->assertSame('omitted', $categories['special_needs']['status']);
        $this->assertTrue(DB::table('security_events')->where('action', 'social_security_numbers.read')
            ->where('details', 'like', '%subject_access%')->exists());
    }

    public function test_schulleitung_erhaelt_rueckseite_mit_leseprotokoll(): void
    {
        $this->requireSpecialNeeds($this->student);
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()
            ->forceFill(['special_needs_completed_at' => now()->subDays(11), 'disadvantage_compensation' => true, 'disadvantage_compensation_note' => 'ERFUNDENE-K4-NOTIZ'])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $this->student->id]);
        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid())->assertOk();
        $categories = collect($this->decode($response)['categories'])->keyBy('key');
        $this->assertSame('data', $categories['special_needs']['status']);
        $text = (string) $response->getContent();
        $this->assertStringContainsString('Erfundene Fachperson', $text);
        $this->assertStringNotContainsString('ERFUNDENE-K4-NOTIZ', $text);
        // Schulleitung ohne AHV (K3) und ohne K5
        $this->assertSame('omitted', $categories['ahv']['status']);
        $this->assertTrue(DB::table('security_events')->where('action', 'special_needs.read')->where('details', 'like', '%subject_access%')->exists());
    }

    /**
     * Regression #267: Schullaufbahn und Massnahmen des verknüpften Learners in der Auskunft über das Kind – Ereignisse
     * nach Datum sortiert, Von/Bis der Massnahme als TT.MM.JJJJ (auch im JSON Schema v1), Leseprotokolle wie bisher.
     */
    public function test_auskunft_kind_mit_verknuepfter_schullaufbahn(): void
    {
        $later = CareerEvent::factory()->create(['event_type' => 'promotion', 'occurred_on' => '2028-08-14', 'school_year_start' => 2028, 'grade' => 2, 'division' => 'A']);
        $learner = $later->learner;
        CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'entry', 'occurred_on' => '2027-08-16', 'division' => 'B']);
        CareerMeasure::query()->forceCreate([
            'organization_id' => $learner->organization_id, 'learner_id' => $learner->id,
            'measure_type' => 'daz', 'detail' => 'ERFUNDENE-MASSNAHME', 'starts_on' => '2027-08-16', 'ends_on' => '2028-07-14',
        ]);
        $this->student->forceFill(['learner_id' => $learner->id])->save();

        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid())->assertOk();
        $json = $this->decode($response);
        $this->assertSame(SubjectAccessReport::SCHEMA, $json['schema']);
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame('data', $categories['career']['status']);
        $this->assertSame('data', $categories['career_measures']['status']);

        // Ereignisse chronologisch, Datum als TT.MM.JJJJ
        $events = collect($categories['career']['entries'])->map(fn (array $entry): array => collect($entry)->pluck('value', 'label')->all())
            ->filter(fn (array $e): bool => isset($e['Ereignis']))->values();
        $this->assertSame(['16.08.2027', '14.08.2028'], $events->pluck('Datum')->all());
        $this->assertSame('2027/2028', $events[0]['Schuljahr']);

        // Massnahme: Von/Bis als TT.MM.JJJJ statt ISO
        $measure = collect($categories['career_measures']['entries'][0])->pluck('value', 'label')->all();
        $this->assertSame('16.08.2027', $measure['Von']);
        $this->assertSame('14.07.2028', $measure['Bis']);
        $this->assertSame(SubjectAccessReport::FREE_TEXT_HIDDEN, $measure['Beschreibung']);
        $text = (string) $response->getContent();
        $this->assertStringNotContainsString('2027-08-16', $text);
        $this->assertStringNotContainsString('2028-07-14', $text);
        $this->assertStringNotContainsString($learner->id, $text);

        // Leseprotokolle der Schullaufbahn mit learner_id
        $career = DB::table('security_events')->where('action', 'career_events.read')->sole();
        $this->assertStringContainsString('subject_access', (string) $career->details);
        $this->assertStringContainsString($learner->id, (string) $career->details);
        $measures = DB::table('security_events')->where('action', 'career_measures.read')->sole();
        $this->assertStringContainsString('subject_access', (string) $measures->details);
        $this->assertStringContainsString('"count":1', str_replace(' ', '', (string) $measures->details));
    }

    public function test_protokoll_ohne_namen_mit_kategorien_und_geschaeftsnummer(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url(), $this->valid())->assertOk();
        $event = DB::table('security_events')->where('action', 'subject_access.exported')->first();
        $this->assertNotNull($event);
        $details = (string) $event->details;
        $this->assertStringContainsString($this->student->id, $details);
        $this->assertStringContainsString('DS-2027/17', str_replace('\/', '/', $details));
        $this->assertStringContainsString('"omitted"', $details);
        foreach (['Bärtschi', 'Zoë', 'Elternteil', 'erika@schule.example'] as $name) {
            $this->assertStringNotContainsString($name, $details);
        }
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_decisions.read')->where('details', 'like', '%subject_access%')->exists());
    }

    public function test_pdf_ohne_temporaere_datei(): void
    {
        $this->signInWithSubjectAccess('school_head');
        $before = $this->tempFiles();
        $response = $this->post($this->url(), $this->valid(['format' => 'pdf']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringEndsWith('.pdf"', (string) $response->headers->get('Content-Disposition'));
        // Geprüft wird «keine neuen Dateien aus dieser Anfrage» statt «Verzeichnis unverändert» (früher assertSame($before, …)):
        // andere Tests, z. B. DemoTour, legen parallel Dateien in /tmp an oder räumen sie weg (siehe tempFiles()).
        $this->assertSame([], array_values(array_diff($this->tempFiles(), $before)), 'PDF darf keine temporären Dateien anlegen (Auflage 953)');
    }

    public function test_pdf_baut_auch_eine_leere_struktur(): void
    {
        $bytes = (new SubjectAccessPdf)->bytes(['subject' => ['type' => 'student'], 'categories' => [], 'recipients' => [], 'not_included' => []]);
        $this->assertStringStartsWith('%PDF', $bytes);
    }

    public function test_nicht_eintretend_zeigt_geloescht_am(): void
    {
        $this->student->guardians()->delete();
        PlacementWish::query()->where('transition_student_id', $this->student->id)->delete();
        $this->student->forceFill(['not_entering_at' => now()->subDay(), 'street_address' => null, 'locality' => null, 'nationality_code' => null,
            'first_language_code' => null, 'postal_code' => null, 'phone' => null, 'social_security_number' => null])->save();
        $this->signInWithSubjectAccess('school_head');
        $json = $this->decode($this->post($this->url(), $this->valid(['requester' => 'student']))->assertOk());
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame('deleted', $categories['guardians']['status']);
        $this->assertStringContainsString('Gelöscht am '.now()->subDay()->format('d.m.Y'), $categories['guardians']['status_label']);
        $this->assertSame(now()->subDay()->setTimezone('Europe/Zurich')->toDateString(), $categories['guardians']['deleted_on']);
        $this->assertSame('not_entering', $categories['guardians']['deleted_reason']);
        $this->assertSame('data', $categories['master']['status']);
        $this->assertArrayNotHasKey('deleted_on', $categories['master']);
    }

    public function test_nach_fristablauf_zeigt_geloescht_am_aus_den_loeschfristen(): void
    {
        $year = $this->round->school_year_start;
        // Rekurs entschieden, Rekursfrist vorbei: keine Sperre mehr
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['appeal_decided_on' => $year.'-06-01']);
        // ein Dokument liegt noch beim Signaturdienst: Das Kind bleibt (Auflage 903), sonst wäre es mit allen Angaben gelöscht
        $request = new SignatureRequest;
        $request->forceFill(['transition_student_id' => $this->student->id, 'document_kind' => SignatureRequest::KIND_FORM, 'status' => 'stored', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'signed_sha256' => str_repeat('a', 64), 'provider_document_id' => 'erfunden-form', 'remote_deleted_at' => null])->save();
        $this->travelTo(CarbonImmutable::parse($year.'-11-01 04:00', 'Europe/Zurich'));
        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());

        $this->signInWithSubjectAccess('school_head');
        $response = $this->post($this->url(), $this->valid())->assertOk();
        $json = $this->decode($response);
        $categories = collect($json['categories'])->keyBy('key');
        // K2 und Erziehungsberechtigte: Stichtag (1. August) + 3 Monate
        foreach (['personal', 'guardians'] as $key) {
            $this->assertSame('deleted', $categories[$key]['status'], $key);
            $this->assertSame('Keine Angaben. Allfällige Angaben wurden am 01.11.'.$year.' nach Ablauf der Löschfrist gelöscht.', $categories[$key]['status_label']);
            $this->assertSame($year.'-11-01', $categories[$key]['deleted_on']);
            $this->assertSame('retention', $categories[$key]['deleted_reason']);
        }
        // Wünsche und Termine: Stichtag + 30 Tage; Rückseite: 31. Oktober
        $this->assertSame($year.'-08-31', $categories['wishes']['deleted_on']);
        $this->assertSame($year.'-08-31', $categories['appointment']['deleted_on']);
        $this->assertSame($year.'-10-31', $categories['special_needs']['deleted_on']);
        // nur der Anteil der Rückseite fällt weg (#272)
        foreach (['onsite_signatures', 'signed_documents', 'scans', 'signatures'] as $key) {
            $this->assertSame($year.'-10-31', $categories[$key]['partially_deleted_on'] ?? null, $key);
            $this->assertStringContainsString('Allfällige Angaben zur Beilage «Fördermassnahmen» wurden gelöscht (Löschfrist bis 31.10.'.$year, $categories[$key]['retention_note']);
        }
        $this->assertArrayNotHasKey('retention_note', $categories['form']);
        // vom Job nicht gelöscht: weiter mit Angaben bzw. «Keine Angaben», ohne deleted_on
        foreach (['master', 'placement', 'board', 'form'] as $key) {
            $this->assertSame('data', $categories[$key]['status'], $key);
        }
        $this->assertSame('empty', $categories['hearing']['status']);
        $this->assertArrayNotHasKey('deleted_on', $categories['hearing']);
        // Signaturnachweis: zurückgestellt, bis der Dienst das Dokument gelöscht hat
        $this->assertSame(['data', 'signature_service'], [$categories['signatures']['status'], $categories['signatures']['deferred_reason']]);
        $this->assertSame([$year.'-11-01', 'signature_service'], [$categories['master']['deferred_since'], $categories['master']['deferred_reason']]);
        $this->assertContains(SubjectAccessReport::RETENTION_NOTICE, $json['notices']);
        // Protokoll ohne neue Angaben (Auflage 934)
        $details = (string) DB::table('security_events')->where('action', 'subject_access.exported')->value('details');
        $this->assertStringNotContainsString('deleted_on', $details);
        $this->assertStringNotContainsString($year.'-11-01', $details);

        // PDF mit derselben Struktur
        $this->post($this->url(), $this->valid(['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_vor_ablauf_bei_sperre_oder_inaktiver_kategorie_nicht_geloescht(): void
    {
        $year = $this->round->school_year_start;
        // einen Tag vor Ablauf der Frist K2: noch nicht gelöscht, Wünsche (Stichtag + 30 Tage) mit Rekurs-Sperre
        $this->travelTo(CarbonImmutable::parse(($year + 1).'-01-31 23:00', 'Europe/Zurich'));
        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        $this->signInWithSubjectAccess('school_head');
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('data', $categories['guardians']['status']);
        $this->assertSame('empty', $categories['details']['status']);
        // Rekurs hängig: Wünsche bleiben (Angaben zeigen, nicht verschweigen), leere Termine nicht «gelöscht»
        $this->assertSame('data', $categories['wishes']['status']);
        $this->assertSame('empty', $categories['appointment']['status']);
        // Rückseite ohne Rekurs-Halt (U14): gelöscht
        $this->assertSame('deleted', $categories['special_needs']['status']);

        // nach Ablauf, Rekurs hängig: K2 zurückgestellt, Angaben stehen in der Auskunft
        $this->travelTo(CarbonImmutable::parse(($year + 1).'-02-02 04:00', 'Europe/Zurich'));
        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        // neue Sitzung nach dem Zeitsprung (sonst Abmeldung wegen Inaktivität)
        $this->flushSession();
        $this->signInWithSubjectAccess('school_head');
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame('data', $categories['guardians']['status']);
        $this->assertSame('data', $categories['personal']['status']);
        $this->assertSame('empty', $categories['details']['status']);
        // mit Hinweis (#272); ohne Angaben keiner
        $this->assertSame(['Löschfrist am 01.11.'.$year.' abgelaufen. Die Löschung ist zurückgestellt, solange ein Verfahren (Stufe 3 oder Rekurs) hängig ist oder die Rekursfrist läuft.', $year.'-11-01', 'appeal'],
            [$categories['guardians']['retention_note'], $categories['guardians']['deferred_since'], $categories['guardians']['deferred_reason']]);
        $this->assertSame($year.'-08-31', $categories['wishes']['deferred_since']);
        $this->assertArrayNotHasKey('retention_note', $categories['details']);
        $this->post($this->url(), $this->valid(['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Rekurs entschieden, aber Job noch nicht gelaufen: Angaben weiter sichtbar
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['appeal_decided_on' => $year.'-06-01']);
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('data', $categories['guardians']['status']);
        $this->assertSame('pending', $categories['guardians']['deferred_reason']);
        $this->assertSame('deleted', $categories['details']['status']);

        // Kategorie im Lösch-Job nicht aktiv: nie «gelöscht»
        config(['registry.retention.categories.personal.active' => false]);
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('empty', $categories['details']['status']);
    }

    public function test_auskunft_ueber_erziehungsberechtigte_nach_fristablauf_ohne_geloescht_fuer_k2(): void
    {
        $year = $this->round->school_year_start;
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['appeal_decided_on' => $year.'-06-01']);
        // Job noch nicht gelaufen: die Person ist gespeichert, also ist K2 nicht gelöscht
        $this->travelTo(CarbonImmutable::parse(($year + 2).'-02-02 10:00', 'Europe/Zurich'));
        $this->signInWithSubjectAccess('school_head');
        $guardian = ['subject' => 'guardian_1', 'format' => 'json', 'reference' => 'DS 2028.1', 'confirmed' => '1'];
        $json = $this->decode($this->post($this->url(), $guardian)->assertOk());
        $categories = collect($json['categories'])->keyBy('key');
        $this->assertSame('data', $categories['guardian']['status']);
        $this->assertSame('empty', $categories['parent_access']['status']);
        // Signaturnachweis (Stichtag + 3 Monate) abgelaufen, aber seither kein Lauf des Lösch-Jobs: nicht «gelöscht»
        $this->assertSame('empty', $categories['signatures']['status']);
        $this->assertArrayNotHasKey('deleted_on', $categories['signatures']);

        // Lauf protokolliert (wie RetentionRunner, ohne Änderungen), keine Aufträge mehr: gelöscht
        SecurityLog::record('retention.run', Organization::id(), ['rounds' => 0]);
        $categories = collect($this->decode($this->post($this->url(), $guardian)->assertOk())['categories'])->keyBy('key');
        $this->assertSame('deleted', $categories['signatures']['status']);
        $this->assertSame($year.'-11-01', $categories['signatures']['deleted_on'] ?? null);
    }

    public function test_teilauskunft_ohne_k4_meldet_ausgeblendete_auftraege_nicht_als_geloescht(): void
    {
        // Auftrag Rückseite (K4), beim Signaturdienst noch nicht gelöscht: der Lösch-Job stellt ihn zurück (Auflage 903)
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => SignatureRequest::KIND_SPECIAL_NEEDS, 'status' => 'stored',
            'provider' => 'fake', 'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'signed_sha256' => str_repeat('a', 64), 'provider_document_id' => 'erfunden-k4', 'remote_deleted_at' => null,
        ])->save();
        $guardian = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', 1)->firstOrFail();
        $signee = new SignatureSignee;
        $signee->forceFill(['signature_request_id' => $request->id, 'role' => 'guardian', 'transition_guardian_id' => $guardian->id,
            'signing_order' => 2, 'signature_field' => 'parents_completeness', 'signed_at' => now()])->save();

        // Signaturnachweis (Stichtag + 3 Monate) abgelaufen, Job gelaufen; Rekurs hängig: Eltern bleiben gespeichert
        $year = $this->round->school_year_start;
        $this->travelTo(CarbonImmutable::parse(($year + 2).'-02-02 04:00', 'Europe/Zurich'));
        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        $this->assertTrue(SignatureRequest::query()->whereKey($request->id)->exists());

        // Administration ohne K4 (U15): Auftrag ausgeblendet, aber gespeichert – nicht «gelöscht»
        $this->signInWithSubjectAccess('admin');
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('empty', $categories['signatures']['status']);
        $this->assertArrayNotHasKey('deleted_on', $categories['signatures']);
        // kein Wort zur Rückseite, auch nicht dort, wo ihr Anteil gelöscht ist (#272)
        $this->assertStringNotContainsString('Beilage «Fördermassnahmen»', $categories->pluck('retention_note')->implode(' '));
        $this->assertSame([], $categories->pluck('partially_deleted_on')->filter()->all());
        $this->assertSame([], $categories->pluck('deferred_reason')->filter(fn (?string $r): bool => $r === 'signature_service')->all());
        $categories = collect($this->decode($this->post($this->url(), ['subject' => 'guardian_1', 'format' => 'json', 'reference' => 'DS 2028.2', 'confirmed' => '1'])->assertOk())['categories'])->keyBy('key');
        $this->assertSame('empty', $categories['signatures']['status']);
        $this->assertArrayNotHasKey('deleted_on', $categories['signatures']);

        // Schulleitung mit K4: Auftrag mit Angaben
        $this->flushSession();
        $this->signInWithSubjectAccess('school_head');
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('data', $categories['signatures']['status']);
        // Frist der Rückseite, nicht des Signaturnachweises (#272)
        $this->assertSame([$year.'-10-31', 'signature_service'], [$categories['signatures']['deferred_since'], $categories['signatures']['deferred_reason']]);
        $this->assertStringStartsWith('Beilage «Fördermassnahmen»: Löschfrist am 31.10.'.$year.' abgelaufen.', $categories['signatures']['retention_note']);
        $this->assertSame($year.'-10-31', $categories['scans']['partially_deleted_on']);

        // Auftrag entfernt und Rekurs entschieden: jetzt «gelöscht», auch in der Teilauskunft
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['appeal_decided_on' => $year.'-06-01']);
        $signee->delete();
        $request->delete();
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('deleted', $categories['signatures']['status']);
        $this->assertSame($year.'-11-01', $categories['signatures']['deleted_on']);
    }

    public function test_hinweis_zum_signaturdienst_zaehlt_bei_erziehungsberechtigten_nur_eigene_auftraege(): void
    {
        $guardians = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->orderBy('position')->get();
        foreach ([[SignatureRequest::KIND_FORM, now()], [SignatureRequest::KIND_SECOND_DECISION, null]] as $i => [$kind, $remoteDeleted]) {
            $request = new SignatureRequest;
            $request->forceFill([
                'transition_student_id' => $this->student->id, 'document_kind' => $kind, 'status' => 'stored', 'provider' => 'fake',
                'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
                'signed_sha256' => str_repeat('b', 64), 'provider_document_id' => 'erfunden-'.$i, 'remote_deleted_at' => $remoteDeleted, 'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION,
            ])->save();
            if ($i === 0) {
                $signee = new SignatureSignee;
                $signee->forceFill(['signature_request_id' => $request->id, 'role' => 'guardian', 'transition_guardian_id' => $guardians[0]->id,
                    'signing_order' => 2, 'signature_field' => 'parents_completeness', 'signed_at' => now()])->save();
            }
        }
        // Frist abgelaufen, Job noch nicht gelaufen, kein Rekurs mehr hängig
        $year = $this->round->school_year_start;
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update(['appeal_decided_on' => $year.'-06-01']);
        $this->travelTo(CarbonImmutable::parse(($year + 2).'-02-02 10:00', 'Europe/Zurich'));
        $this->signInWithSubjectAccess('school_head');
        $child = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame([$year.'-11-01', 'signature_service'], [$child['signatures']['deferred_since'], $child['signatures']['deferred_reason']]);
        $guardian = collect($this->decode($this->post($this->url(), ['subject' => 'guardian_1', 'format' => 'json', 'reference' => 'DS 2028.3', 'confirmed' => '1'])->assertOk())['categories'])->keyBy('key');
        $this->assertSame('pending', $guardian['signatures']['deferred_reason']);
        $this->assertSame([$year.'-11-01', 'pending'], [$guardian['guardian']['deferred_since'], $guardian['guardian']['deferred_reason']]);
    }

    public function test_ohne_recht_auf_die_zuteilung_verraet_der_hinweis_keine_sperre(): void
    {
        $this->travelTo(CarbonImmutable::parse(($this->round->school_year_start + 1).'-02-02 10:00', 'Europe/Zurich'));
        // Sekretariat: ohne Zuteilung und ohne Rückseite
        $this->signInWithSubjectAccess('secretariat');
        $categories = collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key');
        $this->assertSame('pending', $categories['guardians']['deferred_reason']);
        $this->assertSame(['pending'], $categories->pluck('deferred_reason')->filter()->unique()->values()->all());
        $this->assertStringNotContainsString('Rekurs', $categories->pluck('retention_note')->implode(' '));
        $this->assertArrayNotHasKey('retention_note', $categories['master']);
    }

    public function test_stammdaten_nennen_die_abgelaufene_frist_nur_mit_recht_auf_die_zuteilung(): void
    {
        $year = $this->round->school_year_start;
        $this->travelTo(CarbonImmutable::parse(($year + 1).'-02-02 10:00', 'Europe/Zurich'));
        $this->signInWithSubjectAccess('school_head');
        $master = fn (): array => collect($this->decode($this->post($this->url(), $this->valid())->assertOk())['categories'])->keyBy('key')['master'];
        // Rekurs hängig: zurückgestellt (Auflage 1628)
        $this->assertSame([$year.'-11-01', 'appeal'], [$master()['deferred_since'], $master()['deferred_reason']]);
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->delete();
        $this->assertSame([$year.'-11-01', 'pending'], [$master()['deferred_since'], $master()['deferred_reason']]);

        // ohne Recht auf die Zuteilung nie, sonst verriete der Hinweis eine Sperre
        $this->flushSession();
        $this->signInWithSubjectAccess('secretariat');
        $this->assertArrayNotHasKey('retention_note', $master());
    }

    public function test_dateiname_bereinigt_die_geschaeftsnummer(): void
    {
        $this->assertSame('auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json', SubjectAccessController::fileName(null, ' DS 2027/17 ', 'json'));
        $this->assertSame('auskunft-erziehungsberechtigte-1-A-B-'.now()->format('Y-m-d').'.pdf', SubjectAccessController::fileName(1, 'A..//B', 'pdf'));
    }

    public function test_vorschau_nennt_nur_bestehende_rechte(): void
    {
        $abilities = Abilities::all();
        $user = User::factory()->role('reader')->create();
        foreach (SubjectAccessReport::omittedFor($user, TransitionStudent::factory()->create()) as $title) {
            $this->assertNotSame('', $title);
        }
        $reflection = new \ReflectionClassConstant(SubjectAccessReport::class, 'RIGHTS');
        foreach ((array) $reflection->getValue() as $ability) {
            $this->assertArrayHasKey($ability, $abilities);
        }
    }

    public function test_kopien_als_zip_rueckseite_nur_mit_k4(): void
    {
        $this->storeCopies();
        $day = now()->setTimezone('Europe/Zurich')->format('Y-m-d');
        $this->signInWithSubjectAccess('school_head');
        $before = $this->tempFiles();
        $response = $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))->assertOk()
            ->assertHeader('Content-Type', 'application/zip')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], array_values(array_diff($this->tempFiles(), $before)), 'ZIP darf keine temporären Dateien anlegen (Auflage 1008)');
        $this->assertSame('attachment; filename="auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.zip"', $response->headers->get('Content-Disposition'));
        $files = MemoryZipTest::unzip((string) $response->getContent());
        $this->assertSame([
            'Kopien/scan-formular-'.$day.'.pdf',
            'Kopien/scan-rueckseite-'.$day.'.pdf',
            'Kopien/signiert-formular-'.$day.'.pdf',
            'Kopien/signiert-rueckseite-'.$day.'.pdf',
            'auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json',
        ], collect(array_keys($files))->sort()->values()->all());
        $this->assertSame("%PDF-1.4\nERFUNDEN-SCAN-rueckseite\n", $files['Kopien/scan-rueckseite-'.$day.'.pdf']);
        $this->assertSame("%PDF-1.4\nERFUNDEN-SIGNIERT-".SignatureRequest::KIND_FORM."\n", $files['Kopien/signiert-formular-'.$day.'.pdf']);
        $json = json_decode($files['auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $this->assertArrayNotHasKey('_copies', $json);
        $scans = collect($json['categories'])->keyBy('key')['scans'];
        $this->assertContains(['label' => 'Kopie', 'value' => 'Kopien/scan-formular-'.$day.'.pdf'], $scans['entries'][0]);
        $this->assertNotContains(SubjectAccessReport::COPIES_NOT_INCLUDED, $json['not_included']);
        $this->assertContains(SubjectAccessReport::COPIES_NOTICE, $json['notices']);
        $this->assertNotContains(SubjectAccessReport::COPIES_SPECIAL_OMITTED, $json['notices']);
        $details = $this->exportEvent();
        $this->assertSame(4, $details['copies']);
        $this->assertTrue($details['copies_requested']);
        $raw = (string) json_encode($details);
        $this->assertStringNotContainsString('scan-', $raw);
        $this->assertStringNotContainsString('signiert-', $raw);
        $this->assertTrue(DB::table('security_events')->where('action', 'special_needs.read')->where('details', 'like', '%subject_access%')->exists());

        // Administration ohne K4 (U15): keine Rückseite, nur der Hinweis (ohne Angabe, ob es eine gibt)
        $this->flushSession();
        $this->signInWithSubjectAccess('admin');
        $response = $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1', 'format' => 'pdf']))->assertOk()
            ->assertHeader('Content-Type', 'application/zip');
        $files = MemoryZipTest::unzip((string) $response->getContent());
        $this->assertSame([
            'Kopien/scan-formular-'.$day.'.pdf',
            'Kopien/signiert-formular-'.$day.'.pdf',
            'auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.pdf',
        ], collect(array_keys($files))->sort()->values()->all());
        $this->assertStringStartsWith('%PDF', $files['auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.pdf']);
        $this->assertSame(2, $this->exportEvent()['copies']);
        $files = MemoryZipTest::unzip((string) $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))->assertOk()->getContent());
        $json = json_decode($files['auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $this->assertContains(SubjectAccessReport::COPIES_SPECIAL_OMITTED, $json['notices']);
    }

    /** Das Formular zeigt Nationalität und Erstsprache: ohne deren Recht keine Kopie, aber ein Hinweis (#322, Auflage 1357). */
    public function test_kopie_des_formulars_nur_mit_recht_auf_nationalitaet_und_erstsprache(): void
    {
        $this->storeCopies();
        /** @var array<string, list<string>> $roles */
        $roles = config('eduksx.access.roles');
        config(['eduksx.access.roles' => array_map(fn (array $rights): array => array_values(array_diff($rights, ['transition_students.read_protected'])), $roles)]);
        $this->signInWithSubjectAccess('school_head');
        $files = MemoryZipTest::unzip((string) $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))->assertOk()->getContent());
        $this->assertSame([], array_filter(array_keys($files), fn (string $name): bool => str_contains($name, 'formular')));
        $this->assertCount(3, $files);   // Auskunft und zwei Kopien der Rückseite
        $json = json_decode($files['auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $this->assertContains(SubjectAccessReport::COPIES_FORM_OMITTED, $json['notices']);
    }

    /** Altes Formular, auf dem die AHV-Nummer stehen kann: Kopie nur mit dem Recht auf sie, sonst ein Vermerk (#446, Auflage 1350). */
    public function test_kopie_eines_alten_formulars_nur_mit_recht_auf_die_ahv_nummer(): void
    {
        $this->storeCopies();
        PaperScan::query()->where('document', 'formular')->update(['may_show_social_security_number' => true]);
        $scan = 'Kopien/scan-formular-'.now()->setTimezone('Europe/Zurich')->format('Y-m-d').'.pdf';
        $export = fn (): array => MemoryZipTest::unzip((string) $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))->assertOk()->getContent());

        $this->signInWithSubjectAccess('school_head');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('copies.old_form_omitted', true));
        $files = $export();
        $this->assertArrayNotHasKey($scan, $files);
        $this->assertCount(4, $files);   // Auskunft, zweimal Rückseite, signiertes Formular (nie mit AHV-Nummer, Auflage 148)
        $json = (string) $files['auskunft-kind-DS-2027-17-'.now()->format('Y-m-d').'.json'];
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains(SubjectAccessReport::COPIES_OLD_FORM_OMITTED, $data['notices']);
        $this->assertDatabaseMissing('security_events', ['action' => 'social_security_numbers.read']);
        $entry = collect($data['categories'])->firstWhere('key', 'scans')['entries'][0];
        $this->assertContains(['label' => 'Kopie', 'value' => SubjectAccessReport::COPY_SOCIAL_SECURITY_NUMBER], $entry);

        config(['eduksx.access.roles.school_head' => [...(array) config('eduksx.access.roles.school_head'), 'transition_students.read_ahv_sensitive']]);
        $this->signInWithSubjectAccess('school_head');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('copies.old_form_omitted', false));
        $this->assertArrayHasKey($scan, $export());
        $this->assertDatabaseHas('security_events', ['action' => 'social_security_numbers.read']);
    }

    /** RS7 (1419, 1425): Sprache und Herkunft stehen je in ihrer Gruppe; ohne Recht fehlen sie, und die Auskunft nennt das. */
    public function test_sprache_und_herkunft_je_gruppe_nur_mit_recht(): void
    {
        $this->student->forceFill(['nationality_code' => 'PT', 'first_language_code' => 'pt'])->save();
        $detail = TransitionStudentDetail::query()->firstOrNew(['transition_student_id' => $this->student->id]);
        $detail->forceFill(['personal' => ['colloquial_language' => 'MERK-UMGANG', 'first_language_text' => 'MERK-ERST', 'nationality_text' => 'MERK-NATION',
            'place_of_origin' => 'MERK-HEIMAT', 'origin_country' => 'MERK-LAND', 'residence_permit' => 'MERK-AUFENTHALT', 'image_use' => 'MERK-BILD']])->save();
        $groups = ['languages' => ['MERK-UMGANG', 'MERK-ERST'], 'origins' => ['MERK-NATION', 'MERK-HEIMAT', 'MERK-LAND']];

        $this->signInWithSubjectAccess('secretariat');
        $full = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        foreach ($groups as $group => $marks) {
            foreach ($marks as $mark) {
                $holders = array_column(array_filter($full['categories'], fn (array $category): bool => str_contains((string) json_encode($category), $mark)), 'key');
                $this->assertSame([$group], $holders, $mark);
            }
        }

        $this->assertStringNotContainsString('MERK-AUFENTHALT', (string) json_encode($full));   // nicht mehr erfasst (1431)

        $this->signInWithSubjectAccess('school_head');
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk());
        $text = (string) json_encode($json);
        $this->assertStringContainsString('MERK-BILD', $text);
        foreach (array_merge(...array_values($groups)) as $mark) {
            $this->assertStringNotContainsString($mark, $text);
        }
        $status = array_column($json['categories'], 'status', 'key');
        $this->assertSame(['omitted', 'omitted'], [$status['languages'], $status['origins']]);
    }

    /** Neues Rollenmodell (Auflage 1359): Ohne Angaben kein Eintrag; ohne Protokoll keine Auskunft statt einer unvollständigen. */
    public function test_neues_rollenmodell_auskunft_vollstaendig_oder_gar_nicht(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.pupils', 'governance.subject_access'));
        $rights = fn (): array => array_column($this->entries(), 'ability');
        $this->student->forceFill(['nationality_code' => null, 'first_language_code' => null])->save();
        $this->post($this->url(), $this->valid())->assertOk();
        $this->assertContains('subject_access.export', $rights());
        $this->assertNotContains('student_origins.read_protected', $rights());
        $this->student->forceFill(['nationality_code' => 'CH'])->save();
        $this->post($this->url(), $this->valid())->assertOk();
        $this->assertContains('student_origins.read_protected', $rights());

        AccessAudit::using(function (mixed ...$arguments): void {
            // nur dieser Eintrag scheitert: die Auskunft bricht ab, statt die Angaben wegzulassen
            if (str_contains((string) json_encode($arguments), 'read_protected')) {
                throw new \RuntimeException('nicht schreibbar');
            }
        });
        try {
            $this->post($this->url(), $this->valid())->assertStatus(503);
        } finally {
            AccessAudit::using(null);
        }
    }

    public function test_kopien_nur_mit_option_und_bestaetigung(): void
    {
        $this->storeCopies();
        $this->signInWithSubjectAccess('school_head');
        // Vorgabe aus: Auskunft wie bisher, nur Liste
        $json = $this->decode($this->post($this->url(), $this->valid())->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8'));
        $this->assertArrayNotHasKey('_copies', $json);
        $this->assertContains(SubjectAccessReport::COPIES_NOT_INCLUDED, $json['not_included']);
        $this->assertStringNotContainsString('Kopien/', (string) json_encode($json));
        $details = $this->exportEvent();
        $this->assertSame(0, $details['copies']);
        $this->assertFalse($details['copies_requested']);

        // Kopien ohne eigene Bestätigung: keine Datei, kein Protokoll
        $count = DB::table('security_events')->where('action', 'subject_access.exported')->count();
        $this->post($this->url(), $this->valid(['copies' => '1']))->assertSessionHasErrors('copies_confirmed');
        $this->assertSame($count, DB::table('security_events')->where('action', 'subject_access.exported')->count());

        // Auskunft über eine erziehungsberechtigte Person: nie Kopien (U63)
        $this->post($this->url(), ['subject' => 'guardian_1', 'format' => 'json', 'reference' => 'DS 2028.2', 'confirmed' => '1', 'copies' => '1'])
            ->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertSame(0, $this->exportEvent()['copies']);
    }

    public function test_kopien_ueber_der_grenze_ohne_datei_und_protokoll(): void
    {
        config(['registry.subject_access.copies_max_mb' => 1]);
        $request = $this->storedRequest(SignatureRequest::KIND_FORM);
        $signed = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addYear()]);
        $signed->setPdf("%PDF-1.4\n".str_repeat('E', 1024 * 1024 + 1), 'app');
        $signed->save();
        $this->signInWithSubjectAccess('school_head');
        $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))->assertSessionHasErrors('copies');
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.exported')->exists());
    }

    public function test_geloeschte_oder_beschaedigte_kopie_ohne_datei_und_protokoll(): void
    {
        $this->storeCopies();
        $this->signInWithSubjectAccess('school_head');
        $events = DB::table('security_events')->count();

        // Prüfsumme stimmt nicht: Meldung statt Fehler 500, keine Datei, kein Protokoll
        DB::table('paper_scans')->where('document', 'formular')->update(['sha256' => str_repeat('f', 64)]);
        $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))
            ->assertRedirect()->assertSessionHasErrors(['copies' => 'Eine Kopie lässt sich nicht lesen (Prüfsumme oder Verschlüsselung stimmt nicht). Bitte die Auskunft ohne Kopien erstellen und die beschädigte Datei melden.']);
        $this->assertSame($events, DB::table('security_events')->count());

        // Kopie zwischen Bericht und ZIP gelöscht: Meldung statt Fehler 404 (gelöscht, sobald der Bericht sie gelesen hat)
        DB::table('paper_scans')->where('document', 'formular')->delete();
        $deleted = false;
        PaperScan::retrieved(function (PaperScan $scan) use (&$deleted): void {
            if (! $deleted) {
                $deleted = true;
                DB::table('paper_scans')->where('id', $scan->id)->delete();
            }
        });
        $this->post($this->url(), $this->valid(['copies' => '1', 'copies_confirmed' => '1']))
            ->assertRedirect()->assertSessionHasErrors(['copies' => 'Eine Kopie wurde während der Erstellung gelöscht. Bitte die Auskunft neu erstellen.']);
        $this->assertTrue($deleted);
        $this->assertSame($events, DB::table('security_events')->count());
    }

    public function test_seite_zeigt_die_option_kopien(): void
    {
        $this->signInWithSubjectAccess('admin');
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/kinder/auskunft')
            ->where('copies.special_omitted', true)
            ->where('copies.max_mb', 50)
            ->where('copies.notice', SubjectAccessReport::COPIES_NOTICE));
    }

    /** Erfundene Scans (Formular, Rückseite) und signierte PDF (Formular, Rückseite) des Kindes. */
    private function storeCopies(): void
    {
        foreach (['formular', 'rueckseite'] as $document) {
            $scan = new PaperScan(['transition_student_id' => $this->student->id, 'document' => $document, 'pages' => 1, 'delete_after' => now()->addYear()]);
            $scan->setPdf("%PDF-1.4\nERFUNDEN-SCAN-".$document."\n");
            $scan->save();
        }
        foreach ([SignatureRequest::KIND_FORM, SignatureRequest::KIND_SPECIAL_NEEDS] as $kind) {
            $request = $this->storedRequest($kind);
            $signed = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addYear()]);
            $signed->setPdf("%PDF-1.4\nERFUNDEN-SIGNIERT-".$kind."\n", SignedDocument::keyRefFor($kind));
            $signed->save();
        }
    }

    private function storedRequest(string $kind): SignatureRequest
    {
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => $kind, 'status' => 'stored', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'signed_sha256' => str_repeat('a', 64), 'provider_document_id' => 'erfunden-'.$kind, 'remote_deleted_at' => now(),
        ])->save();

        return $request;
    }

    /** @return array<string, mixed> */
    private function exportEvent(): array
    {
        $event = DB::table('security_events')->where('action', 'subject_access.exported')->orderByDesc('id')->first();
        $this->assertNotNull($event);
        $details = json_decode((string) $event->details, true);
        $this->assertIsArray($details);

        return $details;
    }

    private function guardian(int $position): TransitionGuardian
    {
        return TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', $position)->firstOrFail();
    }

    /** @param  array<string, mixed>  $values */
    private function parentAccess(TransitionGuardian $guardian, array $values): ParentAccess
    {
        $access = new ParentAccess;
        $access->forceFill(['transition_student_id' => $this->student->id, 'transition_guardian_id' => $guardian->id, ...$values])->save();

        return $access;
    }

    private function reportItem(TransitionGuardian $guardian, ParentAccess $access, string $target, string $field, string $value): void
    {
        $item = new ParentReportItem;
        $item->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'transition_guardian_id' => $target === 'guardian' ? $guardian->id : null,
            'parent_access_id' => $access->id, 'target' => $target, 'field' => $field, 'new_value' => $value, 'status' => 'open'])->save();
    }

    /**
     * Texte für die gesuchstellende Person ohne interne Nummern, Kürzel, Befehle und Vermerke (#497).
     *
     * @param  array<array-key, mixed>  $json
     */
    private function assertPlainLanguage(array $json): void
    {
        $texts = [...$json['notices'], ...$json['not_included']];
        foreach ($json['categories'] as $category) {
            array_push($texts, ...array_column(array_merge(...array_values($category['entries'] ?? [])), 'label'));
            array_push($texts, ...array_values(array_filter(array_diff_key($category, ['key' => 1, 'entries' => 1, 'deferred_reason' => 1, 'deleted_reason' => 1]), is_string(...))));
        }
        $this->assertGreaterThan(50, count($texts));
        foreach ($texts as $text) {
            $this->assertDoesNotMatchRegularExpression('/#\d|Auflage|\b[AUR]\d{1,2}\b|\bK[1-5]\b|\bZE[12]\b|BISTA|ZU PRÜFEN|OFFEN|Vorschlag\b.*Markus|registry:|Löschjob|Stichtag|Markus|[a-z]_[a-z]/u', $text);
        }
    }

    public function test_uebersicht_zaehlt_ohne_werte_und_ohne_protokoll(): void
    {
        $this->signInWithSubjectAccess('admin');
        DB::table('security_events')->delete();
        $page = $this->get($this->url())->assertOk();
        $overview = collect($page->inertiaProps('overview.student'))->keyBy('key');
        $this->assertSame(2, $overview['guardians']['count']);
        $this->assertSame('data', $overview['wishes']['status']);
        // geschützte Kategorien ohne Anzahl und ohne Hinweis, ob es Angaben gibt (Auflage 2590)
        foreach (['languages', 'origins', 'special_needs', 'ahv', 'special_details', 'career_measures', 'board', 'hearing', 'restriction'] as $key) {
            $this->assertContains($overview[$key]['status'], ['protected', 'omitted'], $key);
            $this->assertNull($overview[$key]['count'], $key);
        }
        $text = (string) json_encode($page->inertiaProps('overview'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach ([self::REMARK, self::WISH_TEXT, 'Zweitperson', 'erika@schule.example', 'Erfundenweg', 'SP-2027-11'] as $value) {
            $this->assertStringNotContainsString($value, $text);
        }
        $this->assertFalse(DB::table('security_events')->where('action', 'like', '%.read')->exists());

        // Die Anzahl stimmt mit der Datei überein, für das Kind und für die Eltern
        foreach (['student', 'guardian_1', 'guardian_2'] as $subject) {
            $file = collect($this->decode($this->post($this->url(), $this->valid(['subject' => $subject]))->assertOk())['categories'])->keyBy('key');
            $counts = collect($page->inertiaProps('overview.'.$subject));
            $this->assertSame($file->keys()->all(), $counts->pluck('key')->all());
            foreach ($counts->whereNotNull('count') as $category) {
                $this->assertCount($category['count'], $file[$category['key']]['entries'], $subject.' '.$category['key']);
            }
        }
    }

    public function test_vorschau_zeigt_den_inhalt_der_datei_und_steht_im_protokoll(): void
    {
        $this->signInWithSubjectAccess('admin');
        // ohne vollständige Prüfung keine Vorschau und kein Protokoll (Auflage 2591)
        $this->postJson($this->url().'/vorschau', $this->valid(['confirmed' => '0']))->assertUnprocessable();
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.previewed')->exists());

        foreach ([['requester' => 'guardian_1'], ['requester' => 'student', 'free_text' => '1'], ['subject' => 'guardian_2']] as $input) {
            $preview = $this->postJson($this->url().'/vorschau', $this->valid($input))->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
            $file = $this->decode($this->post($this->url(), $this->valid($input))->assertOk());
            foreach (['notices', 'categories', 'recipients', 'not_included'] as $key) {
                $this->assertSame($file[$key], $preview->json($key), $key);
            }
            $this->assertSame(['notices', 'categories', 'recipients', 'not_included'], array_keys((array) $preview->json()));
        }
        $event = DB::table('security_events')->where('action', 'subject_access.previewed')->orderBy('id')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString($this->student->id, (string) $event->details);
        $this->assertStringContainsString('DS-2027/17', (string) $event->details);
        $this->assertStringNotContainsString('Zweitperson', (string) $event->details);
        $this->assertStringNotContainsString(self::REMARK, (string) $event->details);
        $this->assertSame(4, DB::table('security_events')->where('action', 'placement_decisions.read')->where('details', 'like', '%subject_access%')->count());
    }

    public function test_uebergabe_wird_einmal_im_protokoll_bestaetigt(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Europe/Zurich'));
        $this->signInWithSubjectAccess('admin');
        $this->post($this->url(), $this->valid())->assertOk();
        $entry = $this->get($this->url())->assertOk()->inertiaProps('handovers.0');
        $this->assertSame('DS-2027/17', $entry['reference']);
        $this->assertSame('Kind', $entry['subject']);
        $this->assertSame('10.03.2027 09:00', $entry['created_at']);
        $this->assertNull($entry['handed_over_on']);
        $input = ['export' => $entry['id'], 'handed_over_on' => '2027-03-10', 'method' => 'in_person'];
        $url = $this->url().'/uebergabe';

        $this->post($url, ['handed_over_on' => '2027-03-09'] + $input)->assertSessionHasErrors('handed_over_on');
        $this->post($url, ['handed_over_on' => '2027-03-11'] + $input)->assertSessionHasErrors('handed_over_on');
        $this->post($url, ['method' => 'mail'] + $input)->assertSessionHasErrors('method');
        // Auskunft eines anderen Kindes
        $this->post('/verwaltung/kinder/'.$this->other->id.'/auskunft/uebergabe', $input)->assertSessionHasErrors('export');
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.handed_over')->exists());

        $this->post($url, $input)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($url, $input)->assertSessionHasErrors('export');
        $event = DB::table('security_events')->where('action', 'subject_access.handed_over')->sole();
        $details = (array) json_decode((string) $event->details, true);
        ksort($details);
        $this->assertSame(['export' => $entry['id'], 'handed_over_on' => '2027-03-10', 'method' => 'in_person', 'reference' => 'DS-2027/17', 'student_id' => $this->student->id], $details);
        $entry = $this->get($this->url())->inertiaProps('handovers.0');
        $this->assertSame('10.03.2027', $entry['handed_over_on']);
        $this->assertSame('persönlich übergeben', $entry['method']);
        $this->assertArrayNotHasKey('requester', $entry);
    }

    public function test_vorschau_und_uebergabe_nur_mit_zusatzrolle_und_zweitem_faktor(): void
    {
        $this->signIn('admin');
        $this->postJson($this->url().'/vorschau', $this->valid())->assertForbidden();
        $this->post($this->url().'/uebergabe', [])->assertForbidden();
        $this->signInWithSubjectAccess('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subDay()->getTimestamp()]);
        $this->postJson($this->url().'/vorschau', $this->valid())->assertStatus(423);
        $this->postJson($this->url().'/uebergabe', [])->assertStatus(423);
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.previewed')->exists());
    }

    private function signInWithSubjectAccess(string $role): User
    {
        $user = User::factory()->role($role)->subjectAccess()->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    private function url(): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/auskunft';
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function valid(array $overrides = []): array
    {
        return $overrides + [
            'subject' => 'student',
            'requester' => 'student',
            'format' => 'json',
            'reference' => 'DS-2027/17',
            'confirmed' => '1',
            'authority_confirmed' => '1',
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function decode(TestResponse $response): array
    {
        $json = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);

        return $json;
    }

    /**
     * Dateien im Temp-Verzeichnis (und im Cache von TCPDF) als Menge. Die Tests vergleichen nur «keine neuen Dateien aus
     * dieser Anfrage» (vorher/nachher), nicht ein leeres Verzeichnis: andere Tests legen dort parallel Dateien an (z. B.
     * DemoTour über DemoFixtures die Vorlage `registry-demo-vorlage-*.sqlite` und `registry-demo-test-*`). Diese Dateien
     * sind ausgenommen; Verzeichnisse werden ohne Schrägstrich am Ende verglichen und jede Datei zählt einmal, auch wenn
     * `K_PATH_CACHE` und `sys_get_temp_dir()` dasselbe Verzeichnis sind (sonst erschien die Vorlage doppelt).
     *
     * @return list<string>
     */
    private function tempFiles(): array
    {
        $files = [];
        $dirs = array_unique(array_map(fn (string $dir): string => rtrim($dir, '/'), [sys_get_temp_dir(), defined('K_PATH_CACHE') ? (string) constant('K_PATH_CACHE') : sys_get_temp_dir()]));
        foreach ($dirs as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                // runc-process…: Prüfung des Datenbank-Containers auf dem CI-Runner, nicht aus der Anwendung
                if (! str_starts_with(basename($file), 'registry-demo-') && ! str_starts_with(basename($file), 'runc-process')) {
                    $files[$file] = true;
                }
            }
        }
        ksort($files);

        return array_keys($files);
    }
}
