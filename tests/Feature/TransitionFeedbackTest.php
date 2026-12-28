<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Mail\SignatureReminderMail;
use App\Mail\TaskReminderMail;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Support\Organization;
use App\Support\SchoolHolidays;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Info\SignatureInfo;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\ParentAddressCheck;
use App\Transition\Process\RoundSchedule;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Reminders;
use Closure;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Rückmeldung Übertrittsunterlagen 2027/28: Erinnerung an fehlende Unterschriften (#326), beide Erziehungsberechtigten
 * und «keine Zustellung» (#327), Termine mit Ferienwarnung (#329), Elterninformation zur Unterschrift (#330), Begriffe
 * (#328). Nur erfundene Daten und .example-Adressen.
 */
final class TransitionFeedbackTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
    }

    private function signatureFakes(): void
    {
        $this->app->instance(SignatureService::class, new FakeSignatureService);
    }

    // ── #329 Termine und Ferien ─────────────────────────────────────────────────────────────────────────────────

    public function test_ferien_und_wochenende_als_warnung(): void
    {
        $periods = SchoolHolidays::parse("Sportferien 15.02.2027–26.02.2027\nunlesbar\nFrühlingsferien 24.04.2027 - 09.05.2027\nfalsch 31.02.2027–01.03.2027");
        $this->assertCount(2, $periods);
        $this->assertSame('Sportferien', $periods[0]['name']);

        $this->assertSame('liegt in den Sportferien (15.02.–26.02.2027)', SchoolHolidays::warning(Carbon::create(2027, 2, 23), $periods));
        $this->assertSame('liegt auf einem Wochenende (Samstag)', SchoolHolidays::warning(Carbon::create(2027, 3, 6), $periods));
        $this->assertNull(SchoolHolidays::warning(Carbon::create(2027, 3, 2), $periods));

        $this->assertSame(1, preg_match(SchoolHolidays::PATTERN, "Sportferien 15.02.2027–26.02.2027\nFrühlingsferien 24.04.2027 bis 09.05.2027"));
        $this->assertSame(0, preg_match(SchoolHolidays::PATTERN, 'Sportferien im Februar'));
    }

    public function test_terminplan_speichert_mit_warnung_und_zeigt_liste_chronologisch(): void
    {
        app(Settings::class)->set([SchoolHolidays::SETTING => 'Sportferien 15.02.2027–26.02.2027']);
        $this->signIn('editor');
        $this->put('/verwaltung/einschulungen/'.$this->round->id.'/terminplan', [
            'lock_version' => $this->round->lock_version,
            'assessment_due_on' => '2027-02-23',
            'signatures_due_on' => '2027-04-09',
            'data_delivery_due_on' => '2027-01-27',
            'decision_letters_on' => '2027-05-28',
        ])->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'liegt in den Sportferien'));

        $round = $this->round->refresh();
        $this->assertSame('2027-04-09', $round->signatures_due_on?->toDateString());
        // Termine und Fristen (Eingabe, Links) zusammen nach Datum
        $list = array_values(array_filter(RoundSchedule::chronological($round), fn (array $e): bool => array_key_exists($e['key'], RoundSchedule::FIELDS)));
        $this->assertSame(['data_delivery_due_on', 'assessment_due_on', 'signatures_due_on', 'decision_letters_on'], array_column($list, 'key'));
        $this->assertSame(['assessment_due_on'], array_column(array_filter(RoundSchedule::checks($round), fn (array $c): bool => array_key_exists($c['key'], RoundSchedule::FIELDS)), 'key'));
        $all = RoundSchedule::chronological($round);
        $dates = array_column($all, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);

        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('round.schedule_checks', count(RoundSchedule::checks($round))));
    }

    // ── #326 Frist und Erinnerung Unterschriften ────────────────────────────────────────────────────────────────

    public function test_erinnerung_unterschriften_nur_zahl_ohne_namen_einmal_am_tag(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['signatures_due_on' => now()->addDays(3)->toDateString(), 'reminder_days_before' => 5])->save();

        $reminders = app(Reminders::class);
        $counts = $reminders->missingSignatures($this->round->refresh(), HouseSight::everyone());
        $this->assertSame(['missing' => 2, 'total' => 2], $counts[$this->class->id]);

        $this->assertSame(1, $reminders->sendSignaturesDue($this->round));
        Mail::assertSent(SignatureReminderMail::class, function (SignatureReminderMail $mail): bool {
            $html = $mail->render();
            $this->assertSame(2, $mail->missing);
            $this->assertStringNotContainsString('Bärtschi', $html);
            $this->assertStringNotContainsString('Zoë', $html);
            $this->assertStringNotContainsString('Testerin', $html);

            return $mail->hasTo('klp.6a@example.org');
        });
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'signature_reminder')->count());
        // höchstens einmal je Fenster
        $this->assertSame(0, $reminders->sendSignaturesDue($this->round));
        $this->assertSame(0, $reminders->sendSignaturesNow($this->round));

        // «nicht einzuteilen» zählt nicht
        $this->student->forceFill(['exit_outcome' => 'sport_school', 'exit_outcome_at' => now()])->save();
        $this->assertSame(['missing' => 1, 'total' => 1], $reminders->missingSignatures($this->round, HouseSight::everyone())[$this->class->id]);
    }

    public function test_erinnerung_an_vorgespraech_und_empfehlung_nur_zahlen(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['preliminary_talk_due_on' => now()->addDays(3)->toDateString(), 'assessment_due_on' => now()->addDays(20)->toDateString(), 'reminder_days_before' => 5])->save();
        $reminders = app(Reminders::class);

        $this->assertSame(1, $reminders->sendTasksDue($this->round->refresh()));
        Mail::assertSent(TaskReminderMail::class, function (TaskReminderMail $mail): bool {
            $this->assertSame('- '.now()->addDays(3)->format('d.m.Y').': Gespräch voraussichtliche Zuteilung (offen: 2 Kinder)', $mail->deadlines);
            $this->assertStringNotContainsString('Bärtschi', $mail->render());
            $this->assertStringNotContainsString('Zoë', $mail->render());

            return $mail->hasTo('klp.6a@example.org');
        });
        $this->assertSame(0, $reminders->sendTasksDue($this->round));

        // Abteilung im Zuteilungsentscheid 1 eingetragen: das Kind ist nicht mehr offen
        $this->travel(16)->days();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id]);
        $this->assertSame(1, $reminders->sendTasksDue($this->round));
        Mail::assertSent(TaskReminderMail::class, fn (TaskReminderMail $mail): bool => str_contains($mail->deadlines, '(offen: 1 Kind)'));
    }

    public function test_erinnerung_unterschriften_nicht_vor_dem_fenster_und_nicht_nach_der_frist(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['signatures_due_on' => now()->addDays(20)->toDateString(), 'reminder_days_before' => 5])->save();
        $this->assertSame(0, app(Reminders::class)->sendSignaturesDue($this->round->refresh()));

        $this->round->forceFill(['signatures_due_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame(0, app(Reminders::class)->sendSignaturesDue($this->round->refresh()));
        $this->assertSame(0, app(Reminders::class)->sendSignaturesNow($this->round));
        Mail::assertNotSent(SignatureReminderMail::class);
    }

    public function test_verwaltung_erinnert_sofort(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['signatures_due_on' => now()->addDays(20)->toDateString()])->save();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/erinnerungen-unterschriften';
        $this->signIn('reader');
        $this->getJson($url)->assertForbidden();
        $this->post($url, ['expected' => str_repeat('a', 64)])->assertForbidden();

        $this->signIn('editor');
        $this->post($url)->assertSessionHasErrors('expected');
        // Vorschau (#758): Empfängerin, Anzahl und Text, ohne Namen von Kindern (Auflage 2000)
        $response = $this->getJson($url)->assertOk()
            ->assertJsonPath('recipients.0.email', 'klp.6a@example.org')->assertJsonPath('recipients.0.missing', 2)->assertJsonCount(1, 'recipients')
            // die andere Klasse hat keinen Zugang
            ->assertJsonCount(1, 'excluded')->assertJsonPath('excluded.0.reason', 'no_link');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('(Anzahl Kinder: 2)', $response->json('mail.body'));
        foreach (['Bärtschi', 'Zoë', 'Testerin'] as $name) {
            $this->assertStringNotContainsString($name, (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE));
        }
        $key = $response->json('key');

        // seit der Vorschau geändert: nichts geht hinaus (Auflage 2001)
        $this->student->forceFill(['exit_outcome' => 'sport_school', 'exit_outcome_at' => now()])->save();
        $this->post($url, ['expected' => $key])->assertSessionHasErrors('reminder');
        Mail::assertNotSent(SignatureReminderMail::class);

        $this->post($url, ['expected' => $this->getJson($url)->json('key')])->assertSessionHasNoErrors();
        Mail::assertSent(SignatureReminderMail::class, 1);
        // Doppelklick mit derselben Vorschau und Vorschau danach
        $this->post($url, ['expected' => $key])->assertSessionHasErrors('reminder');
        Mail::assertSent(SignatureReminderMail::class, 1);
        $this->getJson($url)->assertJsonCount(0, 'recipients')->assertJsonPath('mail', null)
            ->assertJsonFragment(['reason' => 'reminded']);
    }

    public function test_vorschau_nennt_klasse_ohne_zugang_und_gesperrten_versand(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/erinnerungen-unterschriften';
        $this->round->forceFill(['signatures_due_on' => now()->addDays(20)->toDateString()])->save();
        $this->signIn('editor');
        $this->getJson($url)->assertJsonCount(0, 'recipients')->assertJsonPath('excluded.0.reason', 'no_link')->assertJsonPath('excluded.0.name', null);

        $this->round->forceFill(['signatures_due_on' => now()->subDay()->toDateString()])->save();
        $this->getJson($url)->assertJsonCount(0, 'recipients')->assertJsonCount(0, 'excluded');
        $this->post($url, ['expected' => $this->getJson($url)->json('key')])->assertSessionHasErrors('reminder');
        $this->get('/verwaltung/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('signatures.blocked', fn (string $text): bool => str_contains($text, 'vorbei'))
            ->has('signatures.classes', 2)->where('signatures.missing', 3)
            ->where('signatures.classes', fn (Collection $classes): bool => $classes->every(fn (array $c): bool => $c['signed'] === 0 && $c['missing'] === $c['total'] && $c['status'] === 'overdue')));
    }

    public function test_frist_geaendert_nach_der_vorschau_sendet_nichts(): void
    {
        $this->inviteTeacher();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/erinnerungen-unterschriften';
        $this->round->forceFill(['signatures_due_on' => now()->addDays(20)->toDateString()])->save();
        $this->signIn('editor');
        $key = $this->getJson($url)->json('key');
        $this->round->forceFill(['signatures_due_on' => now()->addDays(30)->toDateString()])->save();
        $this->post($url, ['expected' => $key])->assertSessionHasErrors('reminder');
        Mail::assertNotSent(SignatureReminderMail::class);
    }

    public function test_unterschriften_je_klasse_nach_stand(): void
    {
        // 6a: eines von zwei Kindern unterschrieben, 6b: alle
        foreach ([$this->student, $this->foreignStudent] as $student) {
            (new SignatureRequest)->forceFill(['transition_student_id' => $student->id, 'document_kind' => SignatureRequest::KIND_FORM, 'status' => 'completed',
                'provider' => 'fake', 'initiated_by_type' => 'user', 'completed_at' => now()])->save();
        }
        $this->signIn('reader');
        $status = fn (array $expected): Closure => fn (AssertableInertia $page) => $page->where('signatures.missing', 1)
            ->where('signatures.classes', fn (Collection $rows): bool => $rows->keyBy('id')->map(fn (array $r): array => [$r['signed'], $r['missing'], $r['status']])->all() == $expected);
        $other = $this->foreignStudent->transition_class_id;
        foreach ([40 => 'running', 5 => 'attention', -1 => 'overdue'] as $days => $expected) {
            $this->round->forceFill(['signatures_due_on' => now()->addDays($days)->toDateString()])->save();
            $this->get('/verwaltung/zuteilung')->assertInertia($status([$this->class->id => [1, 1, $expected], $other => [1, 0, 'done']]));
        }
    }

    public function test_vorschau_und_versand_nicht_fuer_andere_organisation(): void
    {
        $foreign = Organization::run('01937a00-0000-7000-8000-0000000000c3', fn (): TransitionRound => TransitionRound::factory()->open()->create(['signatures_due_on' => now()->addDays(20)->toDateString()]));
        $url = '/verwaltung/einschulungen/'.$foreign->id.'/erinnerungen-unterschriften';
        $this->signIn('editor');
        $this->getJson($url)->assertNotFound();
        $this->post($url, ['expected' => str_repeat('a', 64)])->assertNotFound();
        Mail::assertNotSent(SignatureReminderMail::class);
    }

    // ── #327 beide Erziehungsberechtigten, «keine Zustellung» ──────────────────────────────────────────────────

    public function test_pruefliste_der_elternadressen(): void
    {
        $this->assertSame([ParentAddressCheck::NO_GUARDIAN], ParentAddressCheck::issues($this->student->load('guardians')));

        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'email' => 'eltern.eins@eltern.example']);
        $this->assertSame([ParentAddressCheck::ONLY_ONE], ParentAddressCheck::issues($this->student->load('guardians')));

        $second = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'email' => 'Eltern.Eins@eltern.example']);
        $this->assertSame([ParentAddressCheck::SAME], ParentAddressCheck::issues($this->student->load('guardians')));

        $second->forceFill(['email' => 'keine-adresse'])->save();
        $this->assertSame([ParentAddressCheck::INVALID.' (Person 2)'], ParentAddressCheck::issues($this->student->load('guardians')));

        // «keine Zustellung» ist kein Problem
        $second->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame([], ParentAddressCheck::issues($this->student->load('guardians')));
        // niemand erhält Mitteilungen
        TransitionGuardian::query()->where('transition_student_id', $this->student->id)->update(['no_delivery_at' => now()]);
        $this->assertSame([ParentAddressCheck::NOBODY], ParentAddressCheck::issues($this->student->load('guardians')));
    }

    public function test_keine_zustellung_vermerken_ohne_grund(): void
    {
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'email' => 'eltern.zwei@eltern.example']);
        $url = '/verwaltung/kinder/'.$this->student->id.'/eltern/2/zustellung';

        $this->signIn('reader');
        $this->put($url, ['no_delivery' => true])->assertForbidden();

        $this->signIn('editor');
        $this->put($url, ['no_delivery' => true])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'keine Mitteilungen'));
        $guardian->refresh();
        $this->assertNotNull($guardian->no_delivery_at);
        $this->assertFalse($guardian->receivesMail());

        $event = DB::table('security_events')->where('action', 'guardian.no_delivery')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('eltern.zwei', (string) $event->details);

        $this->put($url, ['no_delivery' => false])->assertSessionHasNoErrors();
        $this->assertTrue($guardian->refresh()->receivesMail());
        $this->put('/verwaltung/kinder/'.$this->student->id.'/eltern/1/zustellung', ['no_delivery' => true])->assertNotFound();
    }

    public function test_keine_zustellung_in_allen_versandwegen(): void
    {
        $this->signatureFakes();
        $one = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'email' => 'eltern.eins@eltern.example']);
        $two = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'email' => 'eltern.zwei@eltern.example']);
        $two->forceFill(['no_delivery_at' => now()])->save();
        $student = $this->student->fresh(['guardians']);
        $this->assertNotNull($student);

        // Deepsign: nur Person 1 erhält die Einladung
        foreach (app(SignatureWorkflow::class)->plan($student, $this->teacher) as $entry) {
            $emails = array_column($entry['recipients'], 'email');
            $this->assertContains('eltern.eins@eltern.example', $emails);
            $this->assertNotContains('eltern.zwei@eltern.example', $emails);
        }
        // Zweitgespräch
        $this->assertSame([$one->id], SecondTalkInvitation::recipients($student)->pluck('id')->all());
        // Elternzugang: keine Einladung, kein Brief, kein Link, kein Code, keine Bestätigung
        $two->refresh();
        $this->assertFalse(ParentInvitations::mailable(null, $two));
        $this->assertFalse(ParentInvitations::needsLetter(null, $two));
        config(['registry.parents.enabled' => true]);
        $service = app(ParentAccessService::class);
        foreach ([
            fn () => $service->mailLink($two, 'parent_access_link', [], '', 'parent_access.link_sent'),
            fn () => $service->issueCode($two, true),
        ] as $call) {
            try {
                $call();
                $this->fail('Versand trotz «keine Zustellung»');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('keine Zustellung', (string) collect($e->errors())->flatten()->first());
            }
        }
        $this->assertSame(0, EmailDispatch::query()->count());
    }

    // ── #330 Elterninformation zur Unterschrift, #328 Begriffe ─────────────────────────────────────────────────

    public function test_elterninfo_unterschrift_und_pdf_ohne_personendaten(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Testschule', 'school.phone' => '044 000 00 00']);
        $this->withoutVite()->get('/info/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('info/eltern')
            ->where('signature.title', SignatureInfo::TITLE)
            ->has('signature.sections', count(SignatureInfo::sections()))
            ->where('signaturePdf', route('info.eltern.signature-pdf')));

        $response = $this->get('/info/eltern/unterschrift.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $bytes = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertStringContainsString(SignatureInfo::FILENAME, (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('Bärtschi', $bytes);
    }
}
