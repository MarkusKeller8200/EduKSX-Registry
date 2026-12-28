<?php

namespace Tests\Feature;

use App\Jobs\SendParentMail;
use App\Jobs\SendTalkDateNotice;
use App\Mail\ParentTalkDateMail;
use App\Mail\TalkDateNoticeMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Form\ProcessFields;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Process\TalkDateMails;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Datum des Standortgesprächs per E-Mail mitteilen (#744, U103, Auflagen 2070–2077): nur auf Knopfdruck, nur an bestätigte Adressen der
 * Eltern und an eine freigegebene Lehrperson der Sek. Nur erfundene Daten.
 */
final class TalkDateMailTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => 'true', RegistrySettings::SECONDARY_TEACHER_DOMAINS => 'sek.example'], null);
        $this->date = now()->addDays(10)->toDateString();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['preliminary_talk_planned_on' => $this->date])->save();
    }

    private function teacher(string $name = 'Sina Beispielsek', bool $joins = true, ?TransitionRound $round = null, string $email = 'sina@sek.example'): SecondTalkTeacher
    {
        $teacher = new SecondTalkTeacher;
        $teacher->forceFill(['transition_round_id' => ($round ?? $this->round)->id, 'name' => $name, 'email' => $email,
            'email_hash' => SecondTalkTeacher::emailHash($email), 'joins_location_talks' => $joins])->save();

        return $teacher;
    }

    private function confirmedAccess(TransitionGuardian $guardian): ParentAccess
    {
        $this->confirmAddress($guardian);
        $this->travel(2)->minutes();

        return ParentAccess::query()->where('transition_guardian_id', $guardian->id)->sole();
    }

    /** @param array<string, mixed> $data */
    private function send(array $data = [], ?TransitionStudent $student = null): TestResponse
    {
        return $this->post('/uebertritt/kinder/'.($student ?? $this->student)->id.'/standortgespraech/mail', $data + ['date' => $this->date, 'parents' => true, 'teacher' => null]);
    }

    private function form(): TransitionForm
    {
        return TransitionForm::query()->where('transition_student_id', $this->student->id)->sole();
    }

    public function test_ohne_schalter_keine_mail_und_keine_angaben(): void
    {
        app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => 'false'], null);
        $this->confirmedAccess($this->mother);
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('talk_mail', null));
        $this->send()->assertNotFound();
        Mail::assertNotSent(ParentTalkDateMail::class);
    }

    public function test_eltern_nur_mit_bestaetigter_adresse_und_ohne_angaben_zum_kind(): void
    {
        $access = $this->confirmedAccess($this->mother);
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('talk_mail.date', $this->date)->where('talk_mail.parents.0.reason', null)->where('talk_mail.parents.0.sent_on', null)
            ->whereNot('talk_mail.parents.1.reason', null)->where('talk_mail.teachers', []));

        $this->send()->assertSessionHasNoErrors()->assertSessionHas('status', 'Datum mitgeteilt. Eine Person der Eltern erhält eine E-Mail.');
        Mail::assertSent(ParentTalkDateMail::class, 1);
        /** @var ParentTalkDateMail $mail */
        $mail = Mail::sent(ParentTalkDateMail::class)->sole();
        $this->assertTrue($mail->hasTo((string) $this->mother->email));
        $body = $mail->render();
        $this->assertStringContainsString(TalkDateMails::label($this->date), $body);
        foreach ([$this->student->family_name, $this->student->given_name, $this->class->name, 'Zuteilung', 'http'] as $secret) {
            $this->assertStringNotContainsString($secret, strip_tags($body), $secret);
        }
        $this->assertSame([$this->date, null], [$access->fresh()?->talk_mail_for?->toDateString(), $this->form()->preliminary_talk_shared_at]);
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'parent_talk_date')->where('status', 'sent')->count());
        // gleich nochmals: Drossel je Person
        $this->send()->assertSessionHasErrors('talk_mail');
        Mail::assertSent(ParentTalkDateMail::class, 1);
    }

    public function test_lehrperson_der_sek_nur_wenn_freigegeben_und_wahl_wird_nicht_gespeichert(): void
    {
        $teacher = $this->teacher();
        $hidden = $this->teacher('Nora Nichtfrei', false, email: 'nora@sek.example');
        $outside = $this->teacher('Otto Fremd', email: 'otto@anderswo.example');
        $other = $this->teacher('Ria Andere', round: TransitionRound::factory()->create(['school_year_start' => 2030]), email: 'ria@sek.example');
        $this->signInTeacher();
        $page = $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('talk_mail.teachers', [['id' => $teacher->id, 'name' => 'Sina Beispielsek', 'house' => null]]));
        $this->assertStringNotContainsString('sina@sek.example', (string) $page->getContent());
        foreach ([$hidden, $outside, $other] as $refused) {
            $this->send(['parents' => false, 'teacher' => $refused->id])->assertSessionHasErrors('teacher');
        }
        $this->send(['parents' => false])->assertSessionHasErrors('talk_mail');

        $version = $this->form()->lock_version;
        $this->send(['parents' => false, 'teacher' => $teacher->id])->assertSessionHasNoErrors();
        /** @var TalkDateNoticeMail $mail */
        $mail = Mail::sent(TalkDateNoticeMail::class)->sole();
        $this->assertTrue($mail->hasTo('sina@sek.example'));
        $body = strip_tags($mail->render());
        $this->assertStringContainsString($this->student->schoolName(), $body);
        foreach ([$this->student->family_name, $this->student->given_name, 'Klasse '.$this->class->name, 'Zuteilung', 'http'] as $secret) {
            $this->assertStringNotContainsString($secret, $body, $secret);
        }
        $this->assertSame([$this->date, $version], [$this->form()->talk_notice_for?->toDateString(), $this->form()->lock_version]);
        // nirgends steht, wer gewählt wurde
        $stored = json_encode([DB::table('security_events')->where('action', 'talk_dates.mailed')->get(), DB::table('transition_forms')->get(), DB::table('data_changes')->where('subject_type', 'transition_forms')->get()]);
        $this->assertStringNotContainsString($teacher->id, (string) $stored);
        $this->assertStringNotContainsString('sina@', (string) $stored);
        $this->assertSame('…@sek.example', EmailDispatch::query()->where('message_type', SendTalkDateNotice::TYPE)->value('recipient_email'));
        $this->send(['parents' => false, 'teacher' => $teacher->id])->assertSessionHasErrors('teacher');
    }

    public function test_nur_eigene_klasse_und_nur_das_gespeicherte_datum(): void
    {
        $this->confirmedAccess($this->mother);
        $this->signInTeacher();
        $this->send(student: $this->foreignStudent)->assertNotFound();
        $this->send(['date' => now()->addDays(11)->toDateString()])->assertSessionHasErrors('talk_mail');
        $this->form()->forceFill(['preliminary_talk_planned_on' => now()->subDay()->toDateString()])->save();
        $this->send(['date' => now()->subDay()->toDateString()])->assertSessionHasErrors('talk_mail');
        $this->form()->forceFill(['submitted_at' => now()])->save();
        $this->send()->assertSessionHasErrors('form');
        Mail::assertNotSent(ParentTalkDateMail::class);
    }

    /** Zwischen Auslösen und Versand geändert: nichts geht hinaus, und der Stand behauptet es nicht. */
    public function test_beim_senden_wird_alles_erneut_geprueft(): void
    {
        $access = $this->confirmedAccess($this->mother);
        $teacher = $this->teacher();
        $this->signInTeacher();
        $changes = [
            fn () => $this->form()->forceFill(['preliminary_talk_planned_on' => now()->addDays(20)->toDateString()])->save(),
            fn () => app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => 'false'], null),
            function () use ($access, $teacher): void {
                $access->refresh()->forceFill(['locked_at' => now()])->save();
                $teacher->refresh()->forceFill(['joins_location_talks' => false])->save();
            },
        ];
        foreach ($changes as $change) {
            Cache::flush(); // Drosseln
            Queue::fake();
            $this->send(['teacher' => $teacher->id])->assertSessionHasNoErrors()->assertSessionHas('status');
            $this->assertNull($this->form()->talk_notice_at);
            $jobs = [...Queue::pushed(SendParentMail::class), ...Queue::pushed(SendTalkDateNotice::class)];
            $this->assertCount(2, $jobs);
            $change();
            foreach ($jobs as $job) {
                $job->handle();
            }
            $this->assertNull($this->form()->talk_notice_at);
            $this->assertNull($access->fresh()?->talk_mail_at);
            app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => 'true'], null);
            $this->form()->forceFill(['preliminary_talk_planned_on' => $this->date])->save();
        }
        Mail::assertNotSent(ParentTalkDateMail::class);
        Mail::assertNotSent(TalkDateNoticeMail::class);
    }

    public function test_geaendertes_datum_bleibt_als_hinweis_und_nach_dem_gespraech_ist_alles_leer(): void
    {
        $access = $this->confirmedAccess($this->mother);
        $this->signInTeacher();
        $this->send(['teacher' => $this->teacher()->id])->assertSessionHasNoErrors();
        $form = $this->form();
        ProcessFields::applyForm($form, ['preliminary_talk_planned_on' => null]);
        $form->save();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('talk_mail.date', null)->where('talk_mail.parents.0.sent_for', $this->date)->where('talk_mail.teacher_sent_for', $this->date));

        ProcessFields::applyForm($form, ['preliminary_talk_on' => now()->toDateString()]);
        $form->save();
        $this->assertSame([null, null], [$this->form()->talk_notice_at, $this->form()->talk_notice_for]);
        $this->assertSame([null, null], [$access->fresh()?->talk_mail_at, $access->fresh()?->talk_mail_for]);
    }

    /** Greift die Drossel der Lehrperson, geht auch an die Eltern nichts; je Kind höchstens fünf Mails am Tag an die Sek. */
    public function test_drosseln_vor_dem_ersten_versand_und_grenze_je_tag(): void
    {
        $this->confirmedAccess($this->mother);
        $teachers = array_map(fn (int $i): SecondTalkTeacher => $this->teacher('Lehrperson '.$i, email: "lp{$i}@sek.example"), range(1, 6));
        $this->signInTeacher();
        foreach (array_slice($teachers, 0, 5) as $teacher) {
            $this->send(['parents' => false, 'teacher' => $teacher->id])->assertSessionHasNoErrors();
        }
        foreach ([$teachers[0], $teachers[5]] as $teacher) {
            $this->send(['teacher' => $teacher->id])->assertSessionHasErrors('teacher');
        }
        Mail::assertNotSent(ParentTalkDateMail::class);
        Mail::assertSent(TalkDateNoticeMail::class, 5);
    }

    public function test_meldung_nennt_wer_keine_mail_erhaelt(): void
    {
        $this->confirmedAccess($this->mother);
        $this->confirmedAccess($this->father);
        $this->signInTeacher();
        ParentAccessService::throttleMail(ParentAccess::query()->where('transition_guardian_id', $this->father->id)->sole());
        $status = (string) $this->send()->assertSessionHasNoErrors()->getSession()?->get('status');
        $this->assertStringContainsString('Eine Person der Eltern erhält eine E-Mail. Keine E-Mail an Emil Vaterteil', $status);
    }

    public function test_auskunft_nennt_den_stand_und_loesch_job_raeumt_auf(): void
    {
        $access = $this->confirmedAccess($this->mother);
        $this->signInTeacher();
        $this->send(['teacher' => $this->teacher()->id])->assertSessionHasNoErrors();
        $report = json_encode(SubjectAccessReport::forStudent(User::factory()->create(), $this->student->fresh() ?? $this->student, 'guardian_1', 'AK-2027-9', false), JSON_UNESCAPED_UNICODE);
        $this->assertTrue(str_contains((string) $report, 'Mitgeteiltes Datum an die Sekundarschule'));
        $this->assertTrue(str_contains((string) $report, 'Mitgeteiltes Datum des Standortgesprächs'));
        // nur noch der Stand am Zugang: Auch dann räumt der Lösch-Job auf
        $this->form()->forceFill(['preliminary_talk_planned_on' => null, 'talk_notice_at' => null, 'talk_notice_for' => null])->save();
        $this->assertNotNull($access->fresh()?->talk_mail_at);
        $this->travelTo($this->round->fresh()?->school_year_start.'-12-31');
        $this->artisan('registry:loeschfristen');
        $this->assertNull($access->fresh()?->talk_mail_at);
    }

    public function test_freigabe_durch_die_schulleitung(): void
    {
        $this->signIn('school_head');
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen';
        $this->post($url, ['name' => 'Ohne Freigabe', 'email' => 'ohne@sek.example'])->assertSessionHasNoErrors();
        $this->post($url, ['name' => 'Mit Freigabe', 'email' => 'mit@sek.example', 'joins_location_talks' => true])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [
            SecondTalkTeacher::query()->where('name', 'Ohne Freigabe')->sole()->joins_location_talks,
            SecondTalkTeacher::query()->where('name', 'Mit Freigabe')->sole()->joins_location_talks,
        ]);
    }

    public function test_migration_hin_und_zurueck(): void
    {
        // Hinweis auf neue Elternadressen (#723) baut darauf auf: zuerst zurück
        $notice = require base_path('database/migrations/2026_12_28_100500_add_parent_new_address_to_email_dispatches.php');
        $invite = require base_path('database/migrations/2026_12_28_101200_add_person_invitations_to_email_dispatches.php');
        $invite->down();
        $notice->down();
        $migration = require base_path('database/migrations/2026_12_28_100100_add_talk_date_mails.php');
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('parent_accesses', 'talk_mail_at'));
        $migration->up();
        $notice->up();
        $invite->up();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('second_talk_teachers', 'joins_location_talks'));
        $this->assertSame(0, ParentAccess::query()->count());
    }
}
