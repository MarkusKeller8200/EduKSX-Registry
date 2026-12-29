<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Eltern\ClassController;
use App\Jobs\SendParentMail;
use App\Mail\ParentClassMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\Parents\Access\ParentAccessService;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\Concerns\ParentAccessFixtures;
use Tests\TestCase;

/**
 * Klassenzuteilung im Elternzugang (#739, U105, Auflagen 2044–2049): nur mit Schalter, Termin und abgeschlossener Einteilung, 14 Tage,
 * dann nur diese Seite. Nur erfundene Daten.
 */
final class ClassAnnouncementTest extends TestCase
{
    use ClassAssignmentFixtures, ParentAccessFixtures, RefreshDatabase;

    private TransitionStudent $student;

    private TransitionStudent $foreignStudent;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-06-01 09:00:00');
        $this->createClassAssignmentRound();
        $this->round->forceFill(array_fill_keys(['transfer_talks_to_on', 'placement_requests_due_on', 'signatures_due_on', 'second_submission_due_on'], '2027-04-30'))->save();
        TransitionGuardian::query()->delete();
        $this->student = $this->kids['Anna'];
        $this->foreignStudent = $this->kids['Ben'];
        $this->createGuardians();
        foreach ($this->kids as $kid) {
            $this->place($kid, $this->class1a);
        }
        $this->class1a->forceFill(['teacher_name' => 'Robin Beispiel'])->save();
        app(Settings::class)->set([RegistrySettings::PARENT_CLASS_ANNOUNCEMENT => 'true'], null);
    }

    private function place(TransitionStudent $kid, SecondaryClass $class): void
    {
        $assignment = new SecondaryClassAssignment;
        $assignment->forceFill([
            'organization_id' => $kid->organization_id, 'transition_round_id' => $this->round->id, 'transition_student_id' => $kid->id,
            'secondary_school_house_id' => $class->secondary_school_house_id, 'secondary_class_id' => $class->id,
            'division_at_assignment' => $kid->placementDecisions()->where('stage', 1)->firstOrFail()->division, 'assigned_at' => now(),
        ])->save();
    }

    private function announce(): void
    {
        $this->round->forceFill(['placement_completed_at' => now(), 'class_announcement_on' => now()->toDateString()])->save();
    }

    private function url(): string
    {
        return $this->assignmentUrl('/elternzugang');
    }

    /** @return array<string, mixed> */
    private function page(string $query = ''): array
    {
        $props = [];
        $this->get($this->url().$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->component('verwaltung/runden/klassenzuteilung-eltern')->toArray()['props'];
        });

        return $props;
    }

    private function send(string $class = 'alle'): TestResponse
    {
        return $this->from($this->url())->post($this->url(), ['klasse' => $class, 'stand' => $this->page('?klasse='.$class)['selected']['version']]);
    }

    /** @return array<string, string> Person => Stand */
    private function states(): array
    {
        $states = [];
        foreach ($this->page('?klasse=alle')['selected']['children'] as $child) {
            foreach ($child['persons'] as $person) {
                $states[$person['name']] = $person['state'];
            }
        }

        return $states;
    }

    public function test_im_fenster_nur_diese_seite_auch_in_laufender_sitzung(): void
    {
        $this->signInParent();
        $this->get('/eltern/klasse')->assertRedirect('/eltern/uebersicht');
        $this->get('/eltern/uebersicht')->assertOk();

        $this->announce();
        foreach (['uebersicht', 'angaben', 'termin', 'rueckmeldung', 'gesuch'] as $page) {
            $this->get('/eltern/'.$page)->assertRedirect('/eltern/klasse');
        }
        foreach ([['post', 'angaben/bestaetigen'], ['post', 'angaben/korrektur'], ['post', 'termin'], ['delete', 'termin'], ['put', 'rueckmeldung'], ['post', 'gesuch']] as [$method, $path]) {
            $this->call($method, '/eltern/'.$path)->assertRedirect('/eltern/klasse')->assertStatus(303)->assertSessionHas('status');
        }
        $this->assertNull(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole()->personal_data_confirmed_at);

        $response = $this->get('/eltern/klasse')->assertOk();
        $props = $this->assertParentProps($response, ClassController::PROPS);
        $this->assertSame(['class' => '1a', 'house' => 'Schulhaus Ahorn', 'teacher' => 'Robin Beispiel'], $props['assignment']);
        $this->assertSame(['given_name' => 'Anna'], $props['child']);
        $this->assertSame('2027-06-14', $props['until']);
        $this->post('/eltern/abmelden')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_fenster_dauert_14_tage_und_beginnt_nie_vor_den_terminen_der_eltern(): void
    {
        $this->assertNull(ClassAnnouncement::window($this->round));
        $this->round->forceFill(['class_announcement_on' => '2027-06-03'])->save();
        $this->assertNull(ClassAnnouncement::window($this->round), 'Einteilung noch offen');

        $window = function (array $values): array {
            $this->round->forceFill($values)->save();
            $window = ClassAnnouncement::window($this->round->refresh());

            return $window === null ? [] : [$window['from']->format('Y-m-d H:i'), $window['until']->format('Y-m-d H:i:s'), $window['delayed_by']];
        };
        $this->assertSame(['2027-06-03 00:00', '2027-06-16 23:59:59', null], $window(['placement_completed_at' => '2027-06-01 08:00:00']));
        // erst nach dem Termin abgeschlossen: ab dann
        $this->assertSame(['2027-06-09 22:30', '2027-06-22 23:59:59', null], $window(['placement_completed_at' => '2027-06-09 22:30:00']));
        $this->assertSame(['2027-06-21 00:00', '2027-07-04 23:59:59', 'Unterschriften der Eltern bis'], $window(['signatures_due_on' => '2027-06-20']));
        // nie länger als die Zugänge
        $this->assertSame('2027-07-31 23:59:59', $window(['class_announcement_on' => '2027-07-25'])[1]);
        $this->assertSame([], $window(['class_announcement_on' => '2027-08-05']));
        $this->assertSame([], $window(['class_announcement_on' => '2027-06-01', 'signatures_due_on' => '2027-07-31']));
        $this->assertSame('Unterschriften der Eltern bis', ClassAnnouncement::start($this->round)['delayed_by'] ?? null);

        $this->round->forceFill(['class_announcement_on' => '2027-06-25', 'signatures_due_on' => null])->save();
        foreach (['2027-06-24 23:59:00' => false, '2027-06-25 00:01:00' => true, '2027-07-08 23:59:00' => true, '2027-07-09 00:01:00' => false] as $at => $open) {
            $this->travelTo($at);
            $this->assertSame($open, ClassAnnouncement::open($this->round->refresh()), $at);
        }
    }

    public function test_ohne_schalter_wiedergeoeffnet_oder_gesperrt_gibt_es_nichts(): void
    {
        $this->announce();
        $this->assertTrue(ClassAnnouncement::open($this->round));
        foreach (['reopened_at', 'restored_at'] as $column) {
            $this->round->forceFill([$column => now()]);
            $this->assertFalse(ClassAnnouncement::open($this->round), $column);
            $this->round->forceFill([$column => null]);
        }
        config(['registry.parents.enabled' => false]);
        $this->assertFalse(ClassAnnouncement::open($this->round));
        config(['registry.parents.enabled' => true]);
        app(Settings::class)->set([RegistrySettings::PARENT_CLASS_ANNOUNCEMENT => 'false'], null);
        $this->assertFalse(ClassAnnouncement::open($this->round));
        $this->signIn('admin');
        $this->get($this->url())->assertNotFound();
        $this->put($this->url(), ['date' => null])->assertNotFound();
        $this->post($this->url(), ['klasse' => 'alle', 'stand' => str_repeat('a', 64)])->assertNotFound();
        $this->get($this->assignmentUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('can_announce', false));
    }

    public function test_jeder_grund_zeigt_denselben_satz(): void
    {
        $this->signInParent();
        $this->announce();
        $assignment = $this->student->classAssignment()->sole();
        $decision = $this->student->placementDecisions()->where('stage', 1)->sole();
        $seen = [];
        $read = function () use (&$seen): void {
            $props = $this->get('/eltern/klasse')->assertOk()->viewData('page')['props'];
            unset($props['session'], $props['errors']);
            $seen[] = $props;
        };
        $assignment->forceFill(['secondary_class_id' => null])->save();
        $read();
        $assignment->forceFill(['secondary_class_id' => $this->class1a->id, 'division_at_assignment' => 'B'])->save();
        $read();
        $assignment->forceFill(['division_at_assignment' => 'A'])->save();
        $decision->forceFill(['parent_consent' => 'disagreed'])->save();
        $read();
        $decision->forceFill(['parent_consent' => 'agreed'])->save();
        // geschützte Kontaktangaben (#884)
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $read();
        $decision->forceFill(['parent_consent' => 'disagreed'])->save();
        $this->assertNull($seen[0]['assignment']);
        $this->assertSame([$seen[0], $seen[0], $seen[0]], [$seen[1], $seen[2], $seen[3]]);
        $this->signIn('admin');
        $child = collect($this->page('?klasse='.$this->class1a->id)['selected']['children'])->firstWhere('id', $this->student->id);
        $this->assertSame([[], false], [$child['persons'], $child['letter']]);
    }

    public function test_benachrichtigen_mit_neuem_link_bis_zum_ende_des_fensters(): void
    {
        ['code' => $code] = $this->prepareAccess();
        $this->confirmAddress($this->father);
        $this->announce();
        $this->travel(2)->minutes();
        $this->signIn('admin');
        $this->assertSame(['Erika Elternteil' => 'open', 'Emil Vaterteil' => 'none', 'Frida Fremd' => 'none'], $this->states());

        $this->send()->assertRedirect($this->url())->assertSessionHas('status', '1 E-Mail ist unterwegs.');
        Mail::assertSent(ParentClassMail::class, 1);
        /** @var ParentClassMail $mail */
        $mail = Mail::sent(ParentClassMail::class)->sole();
        $this->assertTrue($mail->hasTo('erika.elternteil@eltern.example'));
        $this->assertSame('14.06.2027', $mail->validUntil);
        $text = $mail->envelope()->subject."\n".$mail->content()->with['body'];
        // das zufällige Link-Token kann «1a» enthalten: nur den übrigen Text prüfen
        $text = (string) preg_replace('/#t=\S+/', '#t=…', $text, -1, $links);
        $this->assertSame(1, $links);
        foreach (['Anna', 'Erfundenkind', '1a', 'Ahorn', 'Robin', 'Klassenzuteilung', $code] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertSame('2027-06-14 23:59:59', $access->link_expires_at?->toDateTimeString());
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'parent_class')->where('status', 'sent')->count());
        $event = DB::table('security_events')->where('action', 'class_announcement.sent')->sole();
        $this->assertStringNotContainsString('Anna', (string) $event->details);

        // schon benachrichtigt: keine zweite Mail; nach einer Umteilung wieder
        $this->assertSame('informed', $this->states()['Erika Elternteil']);
        $this->send()->assertSessionHas('status', '0 E-Mails sind unterwegs.');
        $this->travel(5)->minutes();
        $this->student->classAssignment()->sole()->forceFill(['secondary_class_id' => $this->class1b->id, 'changed_after_completion_at' => now()])->save();
        $this->assertSame('again', $this->states()['Erika Elternteil']);
        $this->send()->assertSessionHas('status', '1 E-Mail ist unterwegs.');
        $token = self::fragmentToken(Mail::sent(ParentClassMail::class)->last()->link);

        $this->post('/abmelden');
        $this->loginParent($token, $code);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/klasse');
        $this->get('/eltern/klasse')->assertInertia(fn (AssertableInertia $page) => $page->component('eltern/klasse')->where('assignment.class', '1b')->where('assignment.teacher', null));
    }

    public function test_senden_nur_im_fenster_mit_aktuellem_stand_und_zweitem_faktor(): void
    {
        $this->prepareAccess();
        $this->round->forceFill(['placement_completed_at' => now(), 'class_announcement_on' => now()->addDays(3)->toDateString()])->save();
        $this->travel(2)->minutes();
        $this->signIn('admin');
        $this->send()->assertSessionHasErrors('klasse');

        $this->announce();
        $version = $this->page('?klasse=alle')['selected']['version'];
        $this->student->classAssignment()->sole()->forceFill(['secondary_class_id' => $this->class1b->id])->save();
        $this->from($this->url())->post($this->url(), ['klasse' => 'alle', 'stand' => $version])->assertSessionHasErrors('klasse');
        $this->post($this->url(), ['klasse' => 'unbekannt', 'stand' => $version])->assertNotFound();
        Mail::assertNotSent(ParentClassMail::class);

        $version = $this->page('?klasse=alle')['selected']['version'];
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(3)->getTimestamp()]);
        $this->postJson($this->url(), ['klasse' => 'alle', 'stand' => $version])->assertStatus(423);
        $this->putJson($this->url(), ['date' => null])->assertStatus(423);
        Mail::assertNotSent(ParentClassMail::class);
        $this->assertNotNull($this->round->refresh()->class_announcement_on);
    }

    public function test_versand_prueft_kurz_vorher_nochmals(): void
    {
        $this->prepareAccess();
        $this->announce();
        $this->travel(2)->minutes();
        config(['queue.default' => 'database']);
        $this->signIn('admin');
        $this->send();
        $this->student->classAssignment()->sole()->forceFill(['division_at_assignment' => 'B'])->save();
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);
        Mail::assertNotSent(ParentClassMail::class);
        $this->assertSame(['skipped_stale'], EmailDispatch::query()->where('message_type', 'parent_class')->pluck('error_code')->all());

        // nicht gesendet heisst nicht benachrichtigt: nach dem Klären geht die Mail nochmals
        $this->student->classAssignment()->sole()->forceFill(['division_at_assignment' => 'A'])->save();
        $this->assertSame('open', $this->states()['Erika Elternteil']);
    }

    public function test_gescheiterte_mail_und_widerruf_gelten_nicht_als_benachrichtigt(): void
    {
        $this->prepareAccess();
        $this->announce();
        $this->travel(2)->minutes();
        $this->signIn('admin');
        $this->send();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $dispatch = EmailDispatch::query()->where('message_type', 'parent_class')->sole();
        $fail = fn (string $token) => (new SendParentMail($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::CLASS_ANNOUNCEMENT, $token))->failed(null);
        // ein überholter Auftrag ändert nichts an der neueren Mail
        $fail('veraltet');
        $this->assertSame('informed', $this->states()['Erika Elternteil']);
        $fail(self::fragmentToken(Mail::sent(ParentClassMail::class)->sole()->link));
        $this->assertSame('open', $this->states()['Erika Elternteil']);

        $this->travel(2)->minutes();
        $this->send()->assertSessionHas('status', '1 E-Mail ist unterwegs.');
        $accesses = app(ParentAccessService::class);
        $accesses->revoke($access->refresh());
        $accesses->restore($access->refresh());
        $this->assertSame('none', $this->states()['Erika Elternteil']);
        $accesses->issueCode($this->mother->refresh(), false);
        $this->assertSame('open', $this->states()['Erika Elternteil']);
    }

    public function test_termin_festlegen_und_abschluss_warnt(): void
    {
        $this->signIn('admin');
        $this->round->forceFill(['placement_completed_at' => now()])->save();
        $this->put($this->url(), ['date' => '2027-08-01'])->assertSessionHasErrors('date');
        $this->put($this->url(), ['date' => '2027-06-10'])->assertSessionHasNoErrors();
        $this->assertSame('2027-06-10', $this->round->refresh()->class_announcement_on?->toDateString());
        $props = $this->page();
        $this->assertSame(['from' => '2027-06-10', 'until' => '2027-06-23', 'delayed_by' => null, 'state' => 'planned'], $props['window']);
        $this->assertNull($props['selected']);
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('closing.class_announcement_until', '2027-06-23'));
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('round.class_announcement_until', '2027-06-23'));
        $this->put($this->url(), ['date' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->round->refresh()->class_announcement_on);
    }

    public function test_rechte_und_leseprotokoll(): void
    {
        $this->announce();
        foreach (['editor', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertForbidden();
            $this->post($this->url(), ['klasse' => 'alle', 'stand' => str_repeat('a', 64)])->assertForbidden();
        }
        $this->signIn('admin');
        DB::table('security_events')->delete();
        $this->assertStringNotContainsString('Erfundenkind', (string) json_encode($this->page()));
        $this->assertSame(0, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
        $this->page('?klasse='.$this->class1a->id);
        $this->assertGreaterThan(0, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
    }

    public function test_vermerke_schliessen_personen_aus(): void
    {
        $this->prepareAccess();
        $this->announce();
        $this->travel(2)->minutes();
        $this->signIn('admin');
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame('none', $this->states()['Erika Elternteil']);
        $this->mother->forceFill(['no_delivery_at' => null])->save();
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $this->assertSame('none', $this->states()['Erika Elternteil']);
        $this->student->refresh()->forceFill(['contact_protected_at' => null])->save();
        app(ParentAccessService::class)->revoke(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole());
        $this->assertSame('none', $this->states()['Erika Elternteil']);
        $this->send();
        Mail::assertNotSent(ParentClassMail::class);
    }
}
