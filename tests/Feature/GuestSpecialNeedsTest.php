<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionSpecialNeeds;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use App\Transition\ClassStatus;
use App\Transition\Form\FormPdf;
use App\Transition\Handover\HandoverConsent;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Access\GuestEntries;
use EduKSX\Core\Data\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\GuestSessions;
use Tests\Concerns\RestrictsStudents;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Beilage «Fördermassnahmen» ohne Konto (#1044, KONZEPT-IDENT UT9, Auflagen 2708–2720): zu zweit eingeschaltet, Code der Schulverwaltung,
 * 15 Minuten, je Kind geprüft, je Lehrperson eine Fassung. Alle Angaben sind erfunden.
 */
final class GuestSpecialNeedsTest extends TestCase
{
    use GuestSessions, RefreshDatabase, RestrictsStudents, RoleModelFixtures, TransitionFixtures;

    private User $head;

    private User $principal;

    private User $office;

    private TransitionTeacher $second;

    /** @var array<string, string> Lehrperson → Sitzung */
    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['eduksx.guest_access.sensitive_entry' => true]);
        $this->createClassWithStudents();
        $this->second = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'hp.6a@example.org', 'family_name' => 'Zweite', 'given_name' => 'Zita']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $this->second->id]);
        $this->round->refresh();
        foreach ([$this->teacher, $this->second] as $teacher) {
            app(InvitationService::class)->issue($this->class, $teacher);
        }
        $this->switchOn();
        $this->head = $this->account('administration.pupils_head');
        $this->principal = $this->account('pedagogy.principal');
        $this->office = $this->account('administration.pupils');
    }

    private function link(TransitionTeacher $teacher): AccessLink
    {
        return AccessLink::query()->where('transition_teacher_id', $teacher->id)->whereNull('revoked_at')->sole();
    }

    private function page(string $path = ''): string
    {
        return '/verwaltung/klassen/'.$this->class->id.'/beilage'.$path;
    }

    private function release(TransitionTeacher ...$teachers): void
    {
        $links = array_map(fn (TransitionTeacher $t): string => $this->link($t)->id, $teachers);
        $this->login($this->head);
        GuestSpecialNeeds::request($this->class, $links, $this->head);
        $this->login($this->principal);
        $this->assertSame(count($teachers), GuestSpecialNeeds::confirm($this->class, $this->batch(), $links, $this->principal));
    }

    private function batch(): string
    {
        return (string) collect(GuestSpecialNeeds::rows($this->class, $this->head))->firstWhere('state', 'requested')['batch'];
    }

    private function enter(TransitionTeacher $teacher): void
    {
        $this->app['auth']->guard()->logout();
        $link = $this->link($teacher);
        $now = now()->getTimestamp();
        $this->sessions[$teacher->id] ??= $this->guestSession($link);
        $this->flushSession()->withSession([TransitionSession::KEY => ['link_id' => $link->id, 'guest' => $this->sessions[$teacher->id], 'started_at' => $now, 'seen_at' => $now, 'code_at' => $now]]);
    }

    private function open(TransitionTeacher $teacher, ?TransitionStudent $student = null): void
    {
        $code = GuestSpecialNeeds::issueCode($this->link($teacher), 'phone', $this->office);
        $this->enter($teacher);
        $this->post($this->child($student).'/code', ['code' => $code])->assertRedirect($this->child($student))->assertSessionHasNoErrors();
    }

    private function child(?TransitionStudent $student = null): string
    {
        return '/uebertritt/kinder/'.($student ?? $this->student)->id.'/rueckseite';
    }

    /**
     * @param  array<string, mixed>  $more
     * @return TestResponse<Response>
     */
    private function save(int $version, string $detail, array $more = []): TestResponse
    {
        return $this->put($this->child(), $more + ['lock_version' => $version, 'complete' => true, 'special_attention' => false, 'disadvantage_compensation' => false,
            'measures' => [['measure_type' => 'if_german', 'detail' => $detail]]]);
    }

    public function test_einschalten_braucht_zwei_personen(): void
    {
        $link = $this->link($this->teacher);
        $this->login($this->head);
        $this->post($this->page(), ['links' => [$link->id]])->assertSessionHasErrors('checked');
        $this->post($this->page(), ['links' => [$link->id], 'checked' => true])->assertRedirect()->assertSessionHasNoErrors();
        $batch = $this->batch();

        // dieselbe Person bestätigt nicht, das Sekretariat auch nicht
        $this->post($this->page('/bestaetigen'), ['batch' => $batch, 'links' => [$link->id], 'checked' => true])->assertSessionHasErrors('batch');
        $this->login($this->office);
        $this->post($this->page('/bestaetigen'), ['batch' => $batch, 'links' => [$link->id]])->assertForbidden();

        $this->login($this->principal);
        $this->get($this->page())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/klassen/beilage')->where('may_release', true)->where('may_issue', false)
            ->where('rows', fn ($rows): bool => collect($rows)->firstWhere('link_id', $link->id)['email'] === $this->teacher->email));
        $this->post($this->page('/bestaetigen'), ['batch' => $batch, 'links' => [$link->id]])->assertSessionHasErrors('checked');
        $this->post($this->page('/bestaetigen'), ['batch' => $batch, 'links' => [$link->id], 'checked' => true])->assertSessionHasNoErrors();
        $row = collect(GuestSpecialNeeds::rows($this->class, $this->principal))->firstWhere('link_id', $link->id);
        $this->assertSame(['active', $this->head->name, $this->principal->name], [$row['state'], $row['requested_by'], $row['decided_by']]);

        $this->delete($this->page('/'.$link->id))->assertSessionHasNoErrors();
        $this->assertSame('off', collect(GuestSpecialNeeds::rows($this->class, $this->principal))->firstWhere('link_id', $link->id)['state']);
    }

    public function test_nicht_gewaehlte_sind_abgelehnt(): void
    {
        $links = [$this->link($this->teacher)->id, $this->link($this->second)->id];
        $this->login($this->head);
        $this->post($this->page(), ['links' => $links, 'checked' => true])->assertRedirect()->assertSessionHasNoErrors();
        $batch = $this->batch();
        $this->login($this->principal);
        $this->post($this->page('/bestaetigen'), ['batch' => $batch, 'links' => [$links[0]], 'checked' => true])->assertSessionHasNoErrors();
        $states = collect(GuestSpecialNeeds::rows($this->class, $this->head))->pluck('state', 'link_id');
        $this->assertSame(['active', 'off'], [$states[$links[0]], $states[$links[1]]]);
    }

    public function test_code_nennt_nur_das_sekretariat_und_nur_mit_bestaetigung(): void
    {
        $this->release($this->teacher);
        $url = $this->page('/'.$this->link($this->teacher)->id.'/code');
        $this->login($this->head);
        $this->postJson($url, ['channel' => 'phone', 'identified' => true])->assertForbidden();
        $this->login($this->office);
        $this->postJson($url, ['channel' => 'phone', 'identified' => false])->assertJsonValidationErrors('identified');
        $this->postJson($url, ['channel' => 'email', 'identified' => true])->assertJsonValidationErrors('channel');
        $response = $this->postJson($url, ['channel' => 'phone', 'identified' => true])->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $code = (string) $response->json('code');
        // der Code steht nirgends sonst
        $this->assertStringNotContainsString($code, (string) json_encode([DB::table('security_events')->get(), session()->all()]));
        $this->postJson($this->page('/'.$this->link($this->second)->id.'/code'), ['channel' => 'phone', 'identified' => true])->assertJsonValidationErrors('channel');
    }

    public function test_ohne_freigabe_bei_jedem_kind_derselbe_satz(): void
    {
        $other = TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->sole();
        $this->enter($this->teacher);
        foreach ([$this->student, $other] as $student) {
            $this->get($this->child($student))->assertRedirect('/uebertritt/kinder/'.$student->id)->assertSessionHas('status', GuestSpecialNeeds::ELSEWHERE);
            $this->get('/uebertritt/kinder/'.$student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('special_needs_link', true)->where('special_needs_page', false)->where('special_needs_required', false));
        }
        $this->get($this->child($this->foreignStudent))->assertNotFound();
    }

    public function test_code_oeffnet_15_minuten_und_nur_die_eigene_klasse(): void
    {
        $this->release($this->teacher);
        $this->enter($this->teacher);
        $this->get($this->child())->assertRedirect($this->child().'/code');
        $this->post($this->child().'/code', ['code' => 'AAAA2222'])->assertSessionHasErrors('code');
        $this->open($this->teacher);
        $this->get($this->child())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('uebertritt/rueckseite')
            ->where('guest.exists', false)->where('guest.others', [])->where('guest.seconds', fn (int $s): bool => $s > 800 && $s <= 900));
        $this->get($this->child().'.pdf')->assertNotFound();
        foreach (['', '/code'] as $path) {
            $this->get($this->child($this->foreignStudent).$path)->assertNotFound();
        }

        $this->travel(16)->minutes();
        $this->get($this->child())->assertRedirect($this->child().'/code');
        $this->save(0, 'Erfunden')->assertRedirect($this->child().'/code');
        $this->put($this->child(), ['lock_version' => 0], ['X-Inertia' => 'true', 'X-Step-Up' => '1', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(0, TransitionSpecialNeeds::query()->count());
    }

    public function test_jede_lehrperson_hat_ihre_fassung(): void
    {
        $this->release($this->teacher, $this->second);
        $this->open($this->teacher);
        $this->save(0, 'Leseförderung', ['records_access_status' => 'signed'])->assertSessionHasNoErrors();
        $version = (int) TransitionForm::query()->where('transition_student_id', $this->student->id)->value('lock_version');

        $this->open($this->second);
        $this->get($this->child())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('guest.exists', false)->where('measures', [])
            ->where('guest.others.0.author', 'Klara Lehrperson')->where('guest.others.0.lines.0.text', 'Leseförderung'));
        $this->save(0, 'Rechenförderung')->assertSessionHasNoErrors();
        // ein fremder Stand ändert nichts, und der Stand des Formulars verrät nichts
        $this->save(0, 'Veraltet')->assertSessionHasErrors('lock_version');
        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->sole();
        $this->assertSame($version, (int) $form->lock_version);
        $this->assertTrue($form->special_needs_required);
        $this->assertEqualsCanonicalizing(['Leseförderung', 'Rechenförderung'], TransitionMeasure::query()->where('transition_student_id', $this->student->id)->get()->pluck('detail')->all());

        // löschen trifft nur die eigene
        $this->delete($this->child(), ['lock_version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Leseförderung'], TransitionMeasure::query()->where('transition_student_id', $this->student->id)->get()->pluck('detail')->all());
        $this->assertSame([$this->teacher->id], TransitionSpecialNeeds::query()->pluck('transition_teacher_id')->all());
    }

    public function test_altbestand_bleibt_mit_unbekannter_herkunft(): void
    {
        $form = TransitionForm::query()->firstOrCreate(['transition_student_id' => $this->student->id]);
        $form->forceFill(['special_needs_required' => true, 'special_needs_teacher_signed_on' => '2026-12-01'])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $this->student->id, 'measure_type' => 'if_german', 'detail' => 'Alt']);
        $this->release($this->teacher);
        $this->open($this->teacher);
        $this->get($this->child())->assertInertia(fn (AssertableInertia $page) => $page->where('guest.others', [])->where('guest.exists', false)->where('measures', []));
        $this->save(0, 'Neu', ['special_needs_teacher_signed_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->save(1, 'Neu 2', ['special_needs_teacher_signed_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->delete($this->child(), ['lock_version' => 2])->assertSessionHasNoErrors();
        $this->assertSame([TransitionSpecialNeeds::UNKNOWN], TransitionSpecialNeeds::query()->pluck('origin')->all());
        $this->assertSame('Alt', TransitionMeasure::query()->where('transition_student_id', $this->student->id)->sole()->detail);
        $this->assertSame('2026-12-01', $form->refresh()->special_needs_teacher_signed_on?->toDateString());
    }

    public function test_widerspruch_zeigt_beide_werte_mit_herkunft(): void
    {
        $this->release($this->teacher, $this->second);
        $this->open($this->teacher);
        $this->save(0, 'A', ['special_needs_teacher_signed_on' => '2027-01-01']);
        $this->open($this->second);
        $this->save(0, 'B', ['special_needs_teacher_signed_on' => '2027-01-02']);
        $this->assertSame(['Unterschrift der Lehrperson am: 01.01.2027 (Klara Lehrperson) / 02.01.2027 (Zita Zweite)'], SpecialNeedsVersions::conflicts($this->student));
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->sole()->special_needs_teacher_signed_on);
    }

    public function test_nach_dem_klassenwechsel_sieht_die_lehrperson_nichts_mehr(): void
    {
        $this->release($this->teacher, $this->second);
        $this->open($this->teacher);
        $this->save(0, 'A')->assertSessionHasNoErrors();
        $this->student->forceFill(['transition_class_id' => $this->foreignStudent->transition_class_id])->save();
        $this->get($this->child())->assertNotFound();
        $this->assertCount(0, SpecialNeedsVersions::forClass($this->student, $this->class->id));
        $this->assertCount(0, SpecialNeedsVersions::forClass($this->student, (string) $this->foreignStudent->transition_class_id));
    }

    public function test_ende_sperrt_sofort(): void
    {
        $this->release($this->teacher);
        $this->open($this->teacher);
        $this->get($this->child())->assertOk();
        GuestSpecialNeeds::end($this->link($this->teacher), $this->head);
        $this->get($this->child())->assertRedirect('/uebertritt/kinder/'.$this->student->id);
        $this->release($this->teacher);
        GuestSpecialNeeds::endClass($this->class->id, new Actor('access_link', $this->link($this->teacher)->id));
        $this->assertSame(['off', 'off'], array_column(GuestSpecialNeeds::rows($this->class, $this->head), 'state'));
    }

    public function test_ausgeschaltet_gibt_es_nichts(): void
    {
        config(['eduksx.guest_access.sensitive_entry' => false]);
        $this->login($this->head);
        $this->get($this->page())->assertNotFound();
        $this->post($this->page(), ['links' => [$this->link($this->teacher)->id]])->assertNotFound();
        $this->enter($this->teacher);
        $this->get($this->child().'/code')->assertNotFound();
        $this->delete($this->child(), ['lock_version' => 0])->assertNotFound();
    }

    public function test_code_im_fenster_und_auf_der_seite(): void
    {
        $this->release($this->teacher);
        $code = GuestSpecialNeeds::issueCode($this->link($this->teacher), 'phone', $this->office);
        $this->enter($this->teacher);
        $this->postJson($this->child().'/code', ['code' => $code])->assertNoContent();

        $this->travel(2)->minutes();
        $code = GuestSpecialNeeds::issueCode($this->link($this->teacher), 'phone', $this->office);
        $this->post($this->child().'/code', ['code' => $code], ['X-Inertia' => 'true', 'Accept' => 'application/json'])->assertRedirect($this->child());
    }

    public function test_falsche_codes_sperren_den_zugang(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        foreach ([[$this->teacher, false], [$this->second, true]] as [$teacher, $inertia]) {
            $this->release($teacher);
            $this->enter($teacher);
            $response = null;
            for ($i = 0; $i < (int) config('eduksx.guest_access.lock_after'); $i++) {
                // gezählt wird nur, solange ein Code offen ist (höchstens 5 Versuche je Code)
                if ($i % 5 === 0) {
                    $this->travel(2)->minutes();
                    GuestSpecialNeeds::issueCode($this->link($teacher), 'phone', $this->office);
                }
                $response = $inertia ? $this->post($this->child().'/code', ['code' => 'AAAA2222'], ['X-Inertia' => 'true', 'Accept' => 'application/json'])
                    : $this->postJson($this->child().'/code', ['code' => 'AAAA2222']);
            }
            $inertia ? $response->assertRedirect('/uebertritt') : $response->assertStatus(410);
            $this->assertFalse(InvitationService::open($this->link($teacher)));
        }
    }

    public function test_abgelaufener_code_beim_speichern_oeffnet_das_fenster(): void
    {
        $this->release($this->teacher);
        $this->open($this->teacher);
        $this->travel(16)->minutes();
        $this->putJson($this->child(), ['lock_version' => 0])->assertStatus(423)->assertJson(['step_up' => 'office', 'url' => $this->child().'/code']);
        $this->assertSame(0, TransitionSpecialNeeds::query()->count());
    }

    public function test_lesen_schreiben_und_fremdes_lesen_sind_getrennte_rechte(): void
    {
        $this->release($this->teacher, $this->second);
        $this->open($this->second);
        $this->save(0, 'Fremd')->assertSessionHasNoErrors();
        $this->open($this->teacher);
        $this->withoutAbility(GuestSpecialNeeds::READ_CLASS);
        $this->get($this->child())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('guest.others', []));
        $this->save(0, 'Eigen')->assertSessionHasNoErrors();
        $this->withoutAbility(GuestSpecialNeeds::READ_OWN);
        $this->get($this->child())->assertRedirect('/uebertritt/kinder/'.$this->student->id);
    }

    private function withoutAbility(string $ability): void
    {
        foreach (DB::table(GuestEntries::TABLE)->where('state', 'active')->get() as $row) {
            DB::table(GuestEntries::TABLE)->where('id', $row->id)->update(['abilities' => json_encode(array_diff_key(json_decode($row->abilities, true), [$ability => true]))]);
        }
    }

    public function test_gesperrt_abgeschlossen_und_nach_der_frist(): void
    {
        $this->release($this->teacher);
        $this->open($this->teacher);
        $page = '/uebertritt/kinder/'.$this->student->id;
        $form = TransitionForm::query()->firstOrCreate(['transition_student_id' => $this->student->id]);
        $form->forceFill(['submitted_at' => now()])->save();
        $this->save(0, 'Zu spät')->assertRedirect($page);
        $form->forceFill(['submitted_at' => null])->save();

        $this->round->forceFill(['submission_due_on' => now()->subDays(2)->toDateString()])->save();
        $this->save(0, 'Zu spät')->assertRedirect($page);
        $this->round->forceFill(['submission_due_on' => now()->addMonth()->toDateString()])->save();

        $this->restrictStudent($this->student);
        $this->get($this->child())->assertRedirect($page)->assertSessionHas('status', GuestSpecialNeeds::ELSEWHERE);
        $this->save(0, 'Gesperrt')->assertRedirect($page);
        $this->assertSame(0, TransitionSpecialNeeds::query()->count());
    }

    public function test_speichern_prueft_klasse_und_eintritt_unter_der_sperre(): void
    {
        $other = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id]);
        foreach ([['not_entering_at' => now()], ['transition_class_id' => $other->id]] as $change) {
            $stale = TransitionStudent::query()->findOrFail($this->student->id);
            $before = $stale->only(array_keys($change));
            TransitionStudent::query()->whereKey($stale->id)->toBase()->update($change);
            try {
                SpecialNeedsVersions::save($stale, $this->class->id, $this->teacher->id, [], false, 0);
                $this->fail('gespeichert');
            } catch (NotFoundHttpException) {
                $this->assertSame(0, TransitionSpecialNeeds::query()->count());
            }
            TransitionStudent::query()->whereKey($stale->id)->toBase()->update($before);
        }
    }

    public function test_nein_der_eltern_loescht_die_fassungen(): void
    {
        $this->release($this->teacher);
        $this->open($this->teacher);
        $this->save(0, 'A')->assertSessionHasNoErrors();
        $guardian = $this->student->guardians()->firstOr(fn (): TransitionGuardian => TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother']));
        $this->assertTrue(HandoverConsent::answer($guardian, false));
        $this->assertSame(0, TransitionSpecialNeeds::query()->count());
        $this->assertSame(0, TransitionMeasure::query()->where('transition_student_id', $this->student->id)->count());
        $this->get($this->child())->assertRedirect('/uebertritt/kinder/'.$this->student->id);
    }

    public function test_ausgefuellt_zaehlt_nur_wer_noch_fertig_werden_kann(): void
    {
        // ein leerer Altbestand wird keine Fassung
        $form = TransitionForm::query()->firstOrCreate(['transition_student_id' => $this->student->id]);
        $form->forceFill(['special_needs_required' => true])->save();
        $this->release($this->teacher, $this->second);
        $this->open($this->teacher);
        $this->save(0, 'A')->assertSessionHasNoErrors();
        $this->assertSame([TransitionSpecialNeeds::TEACHER], TransitionSpecialNeeds::query()->pluck('origin')->all());
        $this->assertNotNull($form->refresh()->special_needs_completed_at);

        $this->open($this->second);
        $this->save(0, 'B', ['complete' => false])->assertSessionHasNoErrors();
        $this->assertNull($form->refresh()->special_needs_completed_at);
        $this->assertSame(['Zita Zweite'], SpecialNeedsVersions::unfinished($this->student->refresh()));

        // offener Altbestand hält nichts auf
        TransitionSpecialNeeds::query()->create(['transition_student_id' => $this->student->id, 'origin' => TransitionSpecialNeeds::UNKNOWN, 'content' => '{"measures":[]}']);
        $this->save(1, 'B')->assertSessionHasNoErrors();
        $this->assertNotNull($form->refresh()->special_needs_completed_at);
        $this->assertSame([], SpecialNeedsVersions::unfinished($this->student->refresh()));
    }

    public function test_gleiche_massnahme_von_zwei_lehrpersonen_steht_ganz_auf_dem_blatt(): void
    {
        $measure = fn (string $detail, string $advice): array => ['measures' => [['measure_type' => 'if_german', 'detail' => $detail, 'provider_name' => 'Fachperson '.$detail, 'recommendation' => $advice]]];
        $this->release($this->teacher, $this->second);
        $this->open($this->teacher);
        $this->save(0, '', $measure('Eins', 'continue'))->assertSessionHasNoErrors();
        $this->open($this->second);
        $this->save(0, '', $measure('Zwei', 'complete'))->assertSessionHasNoErrors();
        $values = app(FormPdf::class)->specialNeedsValues($this->student->refresh());
        foreach (['Eins', 'Fachperson Eins', 'Zwei', 'Fachperson Zwei', 'Empfehlung: '] as $text) {
            $this->assertStringContainsString($text, (string) $values['if_german_person']);
        }
    }

    public function test_eingaben_stehen_nach_einem_fehler_nicht_in_der_sitzung(): void
    {
        $this->release($this->teacher);
        $this->open($this->teacher);
        $this->save(7, 'GEHEIM-4711', ['special_attention_note' => 'GEHEIM-4712', 'records_access_status' => 'signed'])->assertSessionHasErrors('lock_version');
        $this->assertStringNotContainsString('GEHEIM', (string) json_encode(session()->all()));
        $this->assertArrayNotHasKey('records_access_status', (array) session('_old_input'));
    }

    public function test_antrag_zurueckziehen(): void
    {
        $link = $this->link($this->teacher);
        $this->login($this->head);
        $this->post($this->page(), ['links' => [$link->id], 'checked' => true])->assertSessionHasNoErrors();
        $batch = $this->batch();
        $this->delete($this->page('/'.$link->id))->assertSessionHasNoErrors();
        $this->assertSame(['off', 'off'], array_column(GuestSpecialNeeds::rows($this->class, $this->head), 'state'));
        $entry = DB::table('security_events')->where('action', 'guest_access.entry_withdrawn')->sole();
        $this->assertSame($this->head->id, $entry->actor_id);
        $this->assertStringContainsString($batch, (string) json_encode($entry));
        $this->assertStringContainsString((string) $link->guest_access_id, (string) json_encode($entry));
        $this->post($this->page(), ['links' => [$link->id], 'checked' => true])->assertSessionHasNoErrors();
    }

    public function test_abschluss_beendet_auch_bei_ausgeschaltetem_schalter(): void
    {
        $this->release($this->teacher);
        config(['eduksx.guest_access.sensitive_entry' => false]);
        $this->enter($this->teacher);
        $this->class->students()->update(['not_entering_at' => now()]);
        $this->post('/uebertritt/klasse/abschliessen', ['confirmed' => true])->assertRedirect('/uebertritt/uebersicht')->assertSessionHasNoErrors();
        $this->assertFalse(config('eduksx.guest_access.sensitive_entry'));
        $this->class->refresh()->forceFill(['status' => ClassStatus::InProgress])->save();
        config(['eduksx.guest_access.sensitive_entry' => true]);
        $this->assertSame(['off', 'off'], array_column(GuestSpecialNeeds::rows($this->class, $this->head), 'state'));
    }
}
