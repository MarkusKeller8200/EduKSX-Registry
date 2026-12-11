<?php

namespace Tests\Feature;

use App\Mail\SecondTalkInvitationMail;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Transition\Process\SecondTalkInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Einladung der Eltern zum Zweitgespräch (#230, Kontrollpunkt 25, Auflagen 723–727): Brief als PDF, E-Mail nur mit
 * eingeschalteter Elternmail. Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkInvitationTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => 'disagreed',
        ]);
        TransitionGuardian::factory()->create([
            'transition_student_id' => $this->student->id, 'position' => 1, 'first_name' => 'Erfunden', 'last_name' => 'Elternteil',
            'email' => 'eltern.beispiel@example.org',
        ]);
    }

    private function plan(bool $withDate = true): SecondTalkPlan
    {
        $plan = new SecondTalkPlan;
        $plan->forceFill([
            'transition_student_id' => $this->student->id,
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => 'sek.beispiel@example.org',
            'scheduled_at' => $withDate ? now('Europe/Zurich')->addDays(10)->setTime(16, 15) : null,
            'place' => $withDate ? 'Schulhaus Erle, Zimmer 3' : null,
            'lock_version' => 1,
        ])->save();

        return $plan;
    }

    private function pdfUrl(): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/ze2-einladung.pdf';
    }

    public function test_pdf(): void
    {
        $this->signIn('admin');
        // ohne Planung bzw. ohne Termin: Meldung
        $this->get($this->pdfUrl())->assertSessionHasErrors(['invitation' => SecondTalkInvitation::NO_DATE]);
        $plan = $this->plan(false);
        $this->get($this->pdfUrl())->assertSessionHasErrors(['invitation' => SecondTalkInvitation::NO_DATE]);
        $plan->forceFill(['scheduled_at' => now('Europe/Zurich')->addDays(10)->setTime(16, 15), 'place' => 'Schulhaus Erle'])->save();

        $response = $this->get($this->pdfUrl())->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $event = DB::table('security_events')->where('action', 'second_talk_invitation.pdf')->sole();
        $this->assertStringNotContainsString('Erle', (string) $event->details);

        // ohne Recht
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->pdfUrl())->assertForbidden();
        }
        // ZE1 inzwischen «einverstanden»: entfällt
        $this->signIn('admin');
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->forceFill(['parent_consent' => 'agreed'])->save();
        $this->get($this->pdfUrl())->assertSessionHasErrors(['invitation' => SecondTalkInvitation::NOT_ELIGIBLE]);
    }

    public function test_mail_gesperrt(): void
    {
        config(['registry.parent_mail.enabled' => false]);
        $this->plan();
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/ze2-einladung/mail')->assertNotFound();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page->where('parent_mail', false));
        Mail::assertNotSent(SecondTalkInvitationMail::class);
    }

    public function test_mail_eingeschaltet(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->plan();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page->where('parent_mail', true));
        $this->post('/verwaltung/kinder/'.$this->student->id.'/ze2-einladung/mail')->assertSessionHasNoErrors();

        Mail::assertSent(SecondTalkInvitationMail::class, function (SecondTalkInvitationMail $mail): bool {
            $text = $mail->render();

            return $mail->hasTo('eltern.beispiel@example.org')
                && str_contains($text, 'Schulhaus Erle, Zimmer 3')
                && str_contains($text, '16:15 Uhr')
                && ! str_contains($text, 'Zoë') && ! str_contains($text, 'Bärtschi') && ! str_contains($text, 'http');
        });
        $dispatch = EmailDispatch::query()->where('message_type', 'second_talk_invite')->sole();
        $this->assertSame('e…@example.org', $dispatch->recipient_email);
        $this->assertSame('sent', $dispatch->status);
    }
}
