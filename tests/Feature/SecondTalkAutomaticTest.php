<?php

namespace Tests\Feature;

use App\Http\Controllers\Uebertritt\SecondTalkRequestController;
use App\Jobs\SendSecondTalkNotice;
use App\Jobs\SendSecondTalkRequestNotice;
use App\Mail\SecondTalkNoticeMail;
use App\Mail\SecondTalkRequestMail;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SendingMunicipality;
use App\Models\SendingSchoolHead;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Automatische Anfrage bei Uneinigkeit im ZE1 und Mitteilung an die Schulleitung Primar (#703, Auflagen 1915–1918).
 * Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkAutomaticTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const HEAD_EMAIL = 'nora.muster@primar.example';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
    }

    private function saveConsent(string $consent): string
    {
        $this->put('/uebertritt/kinder/'.$this->student->id, [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'nationality_code' => 'CH', 'first_language_code' => 'de',
                'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen', 'phone' => '', 'reviewed' => true,
            ],
            'ze1' => ['division' => 'B', 'parent_consent' => $consent],
        ])->assertSessionHasNoErrors();

        return (string) session('status');
    }

    private function disagreed(): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => 'disagreed',
        ]);
    }

    private function municipality(): SendingMunicipality
    {
        return SendingMunicipality::query()->findOrFail($this->student->sending_municipality_id);
    }

    private function primaryHead(string $email = self::HEAD_EMAIL): SendingSchoolHead
    {
        $this->municipality()->forceFill(['domain' => 'primar.example', 'teacher_email_domains' => 'example.org'])->save();

        return SendingSchoolHead::query()->create([
            'transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id,
            'given_name' => 'Nora', 'family_name' => 'Muster', 'email' => $email,
        ]);
    }

    private function plan(): SecondTalkPlan
    {
        app(SecondTalkPlanning::class)->save($this->student->fresh() ?? $this->student, [
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'secondary_teacher_email' => 'sek.beispiel@example.org',
            'scheduled_at' => now()->addDays(10)->setTime(14, 30), 'place' => 'Schulhaus Beispiel, Zimmer 12',
        ], 0);

        return SecondTalkPlan::query()->sole();
    }

    public function test_uneinigkeit_im_ze1_ergibt_eine_anfrage(): void
    {
        User::factory()->role('admin')->create();
        $this->signInTeacher();
        Queue::fake();
        $this->assertStringContainsString('Die Sekundarschule erhält eine Anfrage', $this->saveConsent('disagreed'));
        $request = SecondTalkRequest::query()->sole();
        $this->assertNull($request->message);
        // verzögert, damit eine Korrektur keine Mail auslöst
        Queue::assertPushed(SendSecondTalkRequestNotice::class, fn (SendSecondTalkRequestNotice $job): bool => $job->delay !== null);
        $pushed = Queue::pushed(SendSecondTalkRequestNotice::class)->count();

        // erneut speichern: höchstens eine Anfrage und keine weitere Mitteilung (Auflage 1915)
        $this->assertStringNotContainsString('Anfrage', $this->saveConsent('disagreed'));
        $this->assertSame($request->id, SecondTalkRequest::query()->sole()->id);
        Queue::assertPushed(SendSecondTalkRequestNotice::class, $pushed);

        // Nachricht freiwillig ergänzen und wieder leeren
        $url = '/uebertritt/kinder/'.$this->student->id.'/gespraech/anfrage';
        $this->post($url, ['lock_version' => 1, 'message' => 'Am besten am Mittwoch.'])->assertSessionHasNoErrors();
        $this->assertSame('Am besten am Mittwoch.', $request->fresh()?->message);
        $this->post($url, ['lock_version' => 2, 'message' => ' '])->assertSessionHasNoErrors();
        $this->assertNull($request->fresh()?->message);
        Queue::assertPushed(SendSecondTalkRequestNotice::class, $pushed);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk_request.status', 'open')->where('second_talk_request.message', ''));
    }

    public function test_zustimmung_danach_laesst_die_anfrage_entfallen(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->saveConsent('disagreed');
        $this->assertStringContainsString('entfällt', $this->saveConsent('agreed'));
        $this->assertSame(0, SecondTalkRequest::query()->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'second_talk_request.withdrawn')->count());

        // mit Nachricht bleibt sie als «entfällt» sichtbar
        $this->saveConsent('disagreed');
        SecondTalkRequest::query()->sole()->forceFill(['message' => 'Erfunden'])->save();
        $this->saveConsent('agreed');
        $request = SecondTalkRequest::query()->with('student.placementDecisions')->sole();
        $this->assertSame('cancelled', SecondTalkRequests::status($request));
    }

    public function test_mit_planung_bleibt_die_anfrage_bestehen(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->saveConsent('disagreed');
        $this->plan();
        $this->saveConsent('agreed');
        $this->assertSame(1, SecondTalkRequest::query()->count());
    }

    public function test_zustimmung_nach_der_frist_ze1_laesst_die_anfrage_entfallen(): void
    {
        $this->signInTeacher();
        Queue::fake();
        $this->saveConsent('disagreed');
        // Für uneinige Eltern gilt die Frist ZE2; mit der Zustimmung wäre die Frist ZE1 schon vorbei
        $this->round->forceFill(['submission_due_on' => now()->subDays(3)->toDateString(), 'second_submission_due_on' => now()->addMonth()->toDateString()])->save();
        $this->saveConsent('agreed');
        $this->assertSame(0, SecondTalkRequest::query()->count());
    }

    public function test_ohne_zustaendige_wird_die_klassenlehrperson_gewarnt(): void
    {
        $this->signInTeacher();
        $this->assertStringContainsString(SecondTalkRequestController::NO_RECIPIENTS, $this->saveConsent('disagreed'));
        $this->assertNull(SecondTalkRequest::query()->sole()->notified_at);
    }

    public function test_bestehende_planung_braucht_keine_anfrage(): void
    {
        $this->disagreed();
        $this->plan();
        $this->signInTeacher();
        $this->saveConsent('disagreed');
        $this->assertSame(0, SecondTalkRequest::query()->count());
    }

    public function test_mitteilung_nur_solange_die_uneinigkeit_gilt(): void
    {
        $admin = User::factory()->role('admin')->create();
        $this->signInTeacher();
        Queue::fake();
        $this->saveConsent('disagreed');
        $request = SecondTalkRequest::query()->sole();
        $request->forceFill(['message' => 'Erfunden'])->save();
        $job = new SendSecondTalkRequestNotice($request->id, $request->organization_id, $admin->id);

        $this->saveConsent('agreed');
        $job->handle();
        Mail::assertNotSent(SecondTalkRequestMail::class);
        $this->assertNull($request->fresh()?->notified_at);

        // gilt sie später wieder, wird die ausgebliebene Mitteilung nachgeholt
        $pushed = Queue::pushed(SendSecondTalkRequestNotice::class)->count();
        $this->saveConsent('disagreed');
        $this->assertGreaterThan($pushed, Queue::pushed(SendSecondTalkRequestNotice::class)->count());

        // zurückgespielte Sicherung: nichts senden (Auflage 1916)
        $this->round->forceFill(['restored_at' => now()])->save();
        $job->handle();
        Mail::assertNotSent(SecondTalkRequestMail::class);
        $this->round->forceFill(['restored_at' => null])->save();
        $job->handle();
        Mail::assertSent(SecondTalkRequestMail::class, 1);
    }

    public function test_schulleitung_primar_erhaelt_nur_die_knappe_mitteilung(): void
    {
        $this->disagreed();
        $this->primaryHead();
        $this->plan();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertDontSee(self::HEAD_EMAIL)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.primary_heads', [['name' => 'Nora Muster', 'reachable' => true]]));
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/planung/mitteilung')->assertSessionHasNoErrors();
        $this->assertSame('Mitteilung an 2 Lehrperson(en) und 1 Schulleitung(en) Primar versendet.', session('status'));

        Mail::assertSent(SecondTalkNoticeMail::class, 3);
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            if (! $mail->hasTo(self::HEAD_EMAIL)) {
                return false;
            }
            $text = $mail->render();
            foreach (['Zoë B.', '6a', '14:30', 'Zimmer 12', 'Erfundene Sek-Lehrperson'] as $expected) {
                $this->assertStringContainsString($expected, $text);
            }
            // Auflage 1917: kein Nachname, keine Kontaktadressen, kein Hinweis auf Abteilung oder Uneinigkeit
            foreach (['Bärtschi', 'ZE2', 'Abteilung', 'einverstanden', 'Vorgespräch', 'sek.beispiel@', 'klp.6a@', '/verwaltung', '/uebertritt'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $text);
            }
            $this->assertStringNotContainsString('Zoë', (string) $mail->subject);

            return true;
        });
        $dispatch = EmailDispatch::query()->where('recipient_email', self::HEAD_EMAIL)->sole();
        $this->assertSame('second_talk_notice', $dispatch->message_type);
    }

    public function test_termin_der_klassenlehrperson_geht_auch_an_die_schulleitung_primar(): void
    {
        $this->disagreed();
        $head = $this->primaryHead();
        $plan = $this->plan();
        Queue::fake();
        app(SecondTalkPlanning::class)->scheduleByTeacher($this->student->fresh() ?? $this->student, now()->addDays(12)->setTime(16, 0), null, $plan->lock_version);
        $this->assertEqualsCanonicalizing([SendSecondTalkNotice::SECONDARY, SendSecondTalkNotice::PRIMARY_HEAD.$head->id],
            Queue::pushed(SendSecondTalkNotice::class)->map(fn (SendSecondTalkNotice $job): string => $job->recipient)->all());
    }

    public function test_ohne_zulaessige_adresse_geht_nichts_an_die_schulleitung_primar(): void
    {
        $this->disagreed();
        $head = $this->primaryHead();
        $plan = $this->plan();
        $job = new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::PRIMARY_HEAD.$head->id);
        $assertBlocked = function () use ($job): void {
            $job->handle();
            Mail::assertNotSent(SecondTalkNoticeMail::class);
        };

        // fremde Domain und Freemail, auch wenn die Gemeinde sie eingetragen hat
        $head->forceFill(['email' => 'nora.muster@anderswo.example'])->save();
        $assertBlocked();
        $this->municipality()->forceFill(['teacher_email_domains' => 'example.org,gmail.com'])->save();
        $head->forceFill(['email' => 'erfunden@gmail.com'])->save();
        $assertBlocked();
        // archivierte Schulgemeinde
        $head->forceFill(['email' => self::HEAD_EMAIL])->save();
        $this->municipality()->forceFill(['archived_at' => now()])->save();
        $assertBlocked();
        $this->municipality()->forceFill(['archived_at' => null])->save();
        // Schulleitung eines anderen Schulhauses oder einer anderen Einschulung
        $school = $head->sending_school_id;
        $head->forceFill(['sending_school_id' => $this->foreignStudent->transitionClass->sending_school_id])->save();
        $this->assertNotSame($school, $head->sending_school_id);
        $assertBlocked();
        $head->forceFill(['sending_school_id' => $school, 'transition_round_id' => TransitionRound::factory()->create()->id])->save();
        $assertBlocked();
        $head->forceFill(['transition_round_id' => $this->round->id])->save();
        // Einschulung angehalten, Planung seither geändert, Uneinigkeit gilt nicht mehr
        $this->round->forceFill(['restored_at' => now()])->save();
        $assertBlocked();
        $this->round->forceFill(['restored_at' => null])->save();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::PRIMARY_HEAD.$head->id, false, $plan->lock_version + 1))->handle();
        Mail::assertNotSent(SecondTalkNoticeMail::class);
        $decision = PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole();
        $decision->forceFill(['parent_consent' => 'agreed'])->save();
        $assertBlocked();
        $decision->forceFill(['parent_consent' => 'disagreed'])->save();
        $job->handle();
        Mail::assertSent(SecondTalkNoticeMail::class, 1);
    }

    public function test_planung_zeigt_fehlende_schulleitung_primar(): void
    {
        $this->disagreed();
        $this->plan();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.primary_heads', []));
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/planung/mitteilung')->assertSessionHasNoErrors();
        $this->assertSame('Mitteilung an 2 Lehrperson(en) versendet.', session('status'));
    }

    public function test_text_ohne_termin_und_ohne_kontakte(): void
    {
        $mail = new SecondTalkNoticeMail('Zoë B.', '6a', 'Schulhaus Beispiel', null, '', 'Erfundene Sek-Lehrperson', true, SecondTalkNoticeMail::FOR_PRIMARY_HEAD);
        $text = $mail->render();
        $this->assertStringContainsString('wird von der Klassenlehrperson festgelegt', $text);
        $this->assertStringNotContainsString('Vorgespräch', $text);
    }

    public function test_auskunft_nennt_anfrage_und_empfaengerin(): void
    {
        $this->signInTeacher();
        $this->saveConsent('disagreed');
        $this->plan()->forceFill(['notified_at' => now(), 'notified_version' => 2])->save();
        $report = json_encode(SubjectAccessReport::forStudent(User::factory()->role('admin')->create(), $this->student->fresh() ?? $this->student, 'guardian_1', 'Erfunden', true), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('Angefragt am', $report);
        $this->assertStringContainsString('sofern erfasst, Schulleitung der Primarschule', $report);
    }

    public function test_migration_zurueck_nur_ohne_anfragen_ohne_nachricht(): void
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_27_010100_allow_second_talk_requests_without_message.php');
        $this->signInTeacher();
        $this->saveConsent('disagreed');
        try {
            $migration->down();
            $this->fail('Anfrage ohne Nachricht übergangen');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ohne Nachricht', $e->getMessage());
        }
        SecondTalkRequest::query()->sole()->delete();
        $migration->down();
        $migration->up();
        $this->saveConsent('disagreed');
        $this->assertNull(SecondTalkRequest::query()->sole()->message);
    }
}
