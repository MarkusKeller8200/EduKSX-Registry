<?php

namespace Tests\Feature;

use App\Jobs\SendScheduleReminder;
use App\Mail\ScheduleReminderMail;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Erinnerung der verantwortlichen Person vor Fristablauf (#668, Auflagen 1809, 1810). Nur erfundene Daten. */
class ScheduleReminderTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private User $contact;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-20 07:10', 'Europe/Zurich'));
        $this->contact = User::factory()->role('admin')->create(['name' => 'Beliebig Muster', 'email' => 'verwaltung@schule.example']);
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'reminder_days_before' => 7, 'data_delivery_due_on' => '2027-01-27', 'preliminary_talk_due_on' => '2027-01-28',
            'submission_due_on' => '2027-03-01', 'second_submission_due_on' => '2027-01-25', 'placement_requests_due_on' => '2027-01-25', 'links_valid_until_on' => '2027-06-30',
        ]);
        $this->round->forceFill(['administration_contact_id' => $this->contact->id])->save();
    }

    private function run_(): int
    {
        $before = Mail::sent(ScheduleReminderMail::class)->count();
        $this->assertSame(0, Artisan::call('registry:erinnerungen'));

        return Mail::sent(ScheduleReminderMail::class)->count() - $before;
    }

    public function test_eine_mail_je_frist_nur_mit_bezeichnung_und_datum(): void
    {
        $version = $this->round->refresh()->lock_version;
        $events = DB::table('security_events')->count();
        $this->assertSame(1, $this->run_());
        Mail::assertSent(ScheduleReminderMail::class, function (ScheduleReminderMail $mail): bool {
            $text = $mail->render();
            // die Vorgespräche sind erst morgen nah; ZE2 und Gesuche nie
            $this->assertSame('- 27.01.2027: Datenlieferung der Primarschulen', $mail->deadlines);
            $this->assertStringContainsString('/verwaltung/terminplan?einschulung='.$this->round->id, $text);

            return $mail->hasTo('verwaltung@schule.example');
        });
        $this->assertSame(['data_delivery_due_on' => '2027-01-27'], $this->round->refresh()->schedule_reminders);
        $this->assertSame($version, $this->round->lock_version);
        $this->assertSame($events, DB::table('security_events')->count());

        $this->assertSame(0, $this->run_());
        $this->travelTo(now()->addDay());
        $this->assertSame(1, $this->run_());
        $this->assertSame('- 28.01.2027: Gespräch voraussichtliche Zuteilung', Mail::sent(ScheduleReminderMail::class)->last()->deadlines);

        // verschoben: neue Erinnerung
        $this->round->refresh()->forceFill(['data_delivery_due_on' => '2027-01-26'])->save();
        $this->assertSame(1, $this->run_());
        // vorbei: keine
        $this->travelTo(Carbon::parse('2027-02-01 07:10', 'Europe/Zurich'));
        $this->assertSame(0, $this->run_());
    }

    public function test_ohne_empfaenger_vorlauf_oder_offene_einschulung_keine_mail(): void
    {
        $set = function (array $round, array $user = []): int {
            DB::table('transition_rounds')->update($round + ['administration_contact_id' => $this->contact->id, 'reminder_days_before' => 7, 'status' => 'open', 'closed_at' => null]);
            DB::table('users')->update($user + ['disabled_at' => null, 'role' => 'admin', 'sending_municipality_id' => null]);

            return $this->run_();
        };
        $this->assertSame(0, $set(['administration_contact_id' => null]));
        $this->assertSame(0, $set(['reminder_days_before' => null]));
        $this->assertSame(0, $set(['status' => 'draft']));
        $this->assertSame(0, $set(['status' => 'closed', 'closed_at' => now()]));
        // nach dem Zurückspielen gesperrt (Auflage 1534)
        $this->assertSame(0, $set(['restored_at' => now()]));
        DB::table('transition_rounds')->update(['restored_at' => null]);
        $this->assertSame(0, $set([], ['disabled_at' => now()]));
        // ohne Leserecht und Testperson (Auflage 1809)
        $this->assertSame(0, $set([], ['role' => 'primary_office', 'sending_municipality_id' => SendingMunicipality::factory()->create()->id]));
        $this->assertSame(0, $set([], ['is_test_persona' => true, 'email' => 'verwaltung@testpersonen.registry.example']));
        DB::table('users')->update(['is_test_persona' => false, 'email' => 'verwaltung@schule.example']);
        $this->assertNull($this->round->refresh()->schedule_reminders);
        $this->assertSame(1, $set([]));
    }

    public function test_erledigter_schritt_loest_keine_erinnerung_aus(): void
    {
        $this->round->forceFill(['data_delivery_due_on' => null, 'preliminary_talk_due_on' => null, 'submission_due_on' => '2027-01-25'])->save();
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'status' => 'submitted']);
        $this->assertSame(0, $this->run_());
        $class->forceFill(['status' => 'in_progress'])->save();
        $this->assertSame(1, $this->run_());
    }

    public function test_begonnene_vorgespraeche_loesen_keine_erinnerung_aus(): void
    {
        $this->round->forceFill(['data_delivery_due_on' => null, 'preliminary_talk_due_on' => '2027-01-25'])->save();
        $class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id]);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'transition_round_id' => $this->round->id]);
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        $this->assertSame(0, $this->run_());
        $form->delete();
        $this->assertSame(1, $this->run_());
    }

    public function test_auftrag_prueft_beim_senden_nochmals(): void
    {
        $job = new SendScheduleReminder($this->round->id, $this->round->organization_id, $this->contact->id, ['data_delivery_due_on' => '2027-01-27']);
        // Auftrag aus einer zurückgespielten Sicherung (Auflage 1534)
        $this->round->forceFill(['restored_at' => now()])->save();
        $job->handle();
        // Frist inzwischen verschoben
        $this->round->forceFill(['restored_at' => null, 'data_delivery_due_on' => '2027-01-29'])->save();
        $job->handle();
        // andere verantwortliche Person
        $this->round->forceFill(['data_delivery_due_on' => '2027-01-27', 'administration_contact_id' => User::factory()->role('admin')->create()->id])->save();
        $job->handle();
        Mail::assertNothingSent();
        $this->round->forceFill(['administration_contact_id' => $this->contact->id])->save();
        $job->handle();
        Mail::assertSent(ScheduleReminderMail::class, 1);
        // Frist vorbei (Rückstau)
        $this->travelTo(Carbon::parse('2027-01-28 00:01', 'Europe/Zurich'));
        $job->handle();
        Mail::assertSent(ScheduleReminderMail::class, 1);
    }

    public function test_nicht_zugestellte_erinnerung_wird_nachgeholt(): void
    {
        $this->assertSame(1, $this->run_());
        (new SendScheduleReminder($this->round->id, $this->round->organization_id, $this->contact->id, ['data_delivery_due_on' => '2027-01-27']))->failed(null);
        $this->assertNull($this->round->refresh()->schedule_reminders);
        $this->assertSame(1, $this->run_());
    }

    public function test_link_zeigt_auf_die_domain_der_schule(): void
    {
        $b = '01937a00-0000-7000-8000-0000000000bb';
        config(['registry.tenants' => ['schule-a.example' => $this->round->organization_id, 'schule-b.example' => $b]]);
        Organization::run($b, function (): void {
            $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027, 'reminder_days_before' => 7, 'data_delivery_due_on' => '2027-01-27']);
            $round->forceFill(['administration_contact_id' => User::factory()->role('admin')->create()->id])->save();
            Artisan::call('registry:erinnerungen');
        });
        $this->assertStringStartsWith('http', Mail::sent(ScheduleReminderMail::class)->sole()->link);
        $this->assertStringContainsString('://schule-b.example/verwaltung/terminplan', Mail::sent(ScheduleReminderMail::class)->sole()->link);
    }

    public function test_ein_fehler_haelt_die_uebrigen_einschulungen_nicht_auf(): void
    {
        Exceptions::fake();
        $second = TransitionRound::factory()->open()->create(['school_year_start' => 2028, 'reminder_days_before' => 7, 'data_delivery_due_on' => '2027-01-27']);
        $second->forceFill(['administration_contact_id' => $this->contact->id])->save();
        $first = true;
        TransitionRound::retrieved(function (TransitionRound $round) use (&$first): void {
            if ($first && DB::transactionLevel() > 1) {
                $first = false;
                throw new \RuntimeException('Beispiel');
            }
        });
        $this->assertSame(1, Artisan::call('registry:erinnerungen'));
        Exceptions::assertReported(\RuntimeException::class);
        $this->assertCount(1, Mail::sent(ScheduleReminderMail::class));
    }
}
