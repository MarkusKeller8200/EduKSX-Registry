<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Mail\SecondTalkInvitationMail;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\User;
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

    private TransitionGuardian $guardian;

    private TransitionGuardian $secondGuardian;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => 'disagreed',
        ]);
        $this->guardian = TransitionGuardian::factory()->create([
            'transition_student_id' => $this->student->id, 'position' => 1, 'first_name' => 'Erfunden', 'last_name' => 'Elternteil',
            'email' => 'eltern.beispiel@example.org',
        ]);
        $this->secondGuardian = TransitionGuardian::factory()->create([
            'transition_student_id' => $this->student->id, 'position' => 2, 'first_name' => 'Zweite', 'last_name' => 'Person',
            'email' => 'zweite.person@example.org',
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
        return '/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung.pdf';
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
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung/mail')->assertNotFound();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page->where('parent_mail', false));
        Mail::assertNotSent(SecondTalkInvitationMail::class);
    }

    public function test_mail_eingeschaltet(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->plan();
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page->where('parent_mail', true));
        $mailUrl = '/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung/mail';
        // Auswahl nötig, keine Vorauswahl (Auflage 729)
        $this->post($mailUrl, ['guardian_ids' => []])->assertSessionHasErrors('guardian_ids');
        $this->post($mailUrl, ['guardian_ids' => [$this->foreignStudent->id]])->assertSessionHasErrors('recipients');
        Mail::assertNothingSent();
        $this->post($mailUrl, ['guardian_ids' => [$this->guardian->id]])->assertSessionHasNoErrors();
        Mail::assertNotSent(SecondTalkInvitationMail::class, fn (SecondTalkInvitationMail $mail): bool => $mail->hasTo('zweite.person@example.org'));
        // Leseprotokoll
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_decisions.read')->exists());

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

    public function test_bei_geschuetzten_kontaktangaben_ohne_ort_und_gemeinde(): void
    {
        $this->plan();
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $this->student->municipality()->sole()->forceFill(['mail_signature' => 'Primarschule Musterhausen'])->save();
        config(['registry.parent_mail.enabled' => true]);
        app(SecondTalkInvitation::class)->mail($this->student->refresh(), [$this->guardian->id]);
        Mail::assertSent(SecondTalkInvitationMail::class, function (SecondTalkInvitationMail $mail): bool {
            $html = $mail->render();

            return ! str_contains($html, 'Schulhaus Erle') && str_contains($html, 'wird noch mitgeteilt') && ! str_contains($html, 'Primarschule Musterhausen');
        });
    }

    public function test_mail_nach_abschluss_gesperrt(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->plan();
        $this->round->forceFill(['status' => 'closed'])->save();
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung/mail', ['guardian_ids' => [$this->guardian->id]])
            ->assertSessionHasErrors('invitation');
        Mail::assertNothingSent();
        // PDF bleibt lesbar
        $this->get($this->pdfUrl())->assertOk();
    }

    public function test_schulleitung_nur_eigenes_schulhaus(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->plan();
        $ahorn = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn', 'sort_order' => 1]);
        $birke = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke', 'sort_order' => 2]);
        $this->student->loadMissing('transitionClass');
        (new SecondaryHouseRule)->forceFill([
            'transition_round_id' => $this->round->id,
            'sending_school_id' => $this->student->transitionClass->sending_school_id,
            'secondary_school_house_id' => $birke->id,
        ])->save();
        $headA = $this->signIn('school_head');
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $ahorn->id, 'user_id' => $headA->id])->save();
        $headB = User::factory()->role('school_head')->withTwoFactor()->create();
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $birke->id, 'user_id' => $headB->id])->save();

        $this->get($this->pdfUrl())->assertNotFound();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung/mail', ['guardian_ids' => [$this->guardian->id]])->assertNotFound();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students', [])->where('requests', []));
        Mail::assertNothingSent();

        $this->actingAs($headB)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get($this->pdfUrl())->assertOk();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.can_invite', true)->has('students.0.guardians', 2));
    }

    /** #1012, Auflage 2523: Brief mit Adresse und gekürzte E-Mail-Adresse bei Schutz nur für die Administration */
    public function test_geschuetzte_kontaktangaben_verborgen_fuer_die_schulleitung(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->plan();
        $page = '/verwaltung/einschulungen/'.$this->round->id.'/ze2';
        $this->signIn('school_head');
        $this->get($this->pdfUrl())->assertOk();
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $this->get($this->pdfUrl())->assertForbidden();
        $response = $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('students.0.contacts_hidden', true)->has('students.0.guardians', 2)->where('students.0.guardians.0.email', null));
        $this->assertStringNotContainsString('@example.org', json_encode($response->viewData('page')['props']['students'][0]['guardians'], JSON_THROW_ON_ERROR));
        $this->assertSame(1, DB::table('security_events')->where('action', 'protected_contacts.refused')->count());
        // die Einladung per E-Mail bleibt möglich: Sie zeigt der Schulleitung keine Adresse
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/einladung/mail', ['guardian_ids' => [$this->guardian->id]])->assertSessionHasNoErrors();

        $this->signIn('admin');
        $this->get($this->pdfUrl())->assertOk();
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('students.0.contacts_hidden', false)->where('students.0.guardians.0.email', fn (?string $mail): bool => str_ends_with((string) $mail, '@example.org')));
    }
}
