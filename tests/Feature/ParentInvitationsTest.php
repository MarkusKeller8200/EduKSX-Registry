<?php

namespace Tests\Feature;

use App\Mail\ParentInvitationMail;
use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Support\RegistrySettings;
use App\Transition\Parents\Letter\ParentLetterPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Einladung der Eltern zum Gespräch ZE1 (#226, Paket E3, Auflagen 740, 747): je bestätigte Person eine eigene Mail
 * ohne Kind, Klasse, Code und Ort; Stand «eingeladen am» bzw. «Termin seither geändert»; Klasse mit Vorschau;
 * Sammelbrief eine Seite je Person, Nachdruck nur mit neuem Code. Nur erfundene Daten.
 */
final class ParentInvitationsTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
    }

    private function appointment(string $at): ConversationAppointment
    {
        return ConversationAppointment::factory()->create([
            'transition_student_id' => $this->student->id,
            'scheduled_at' => Carbon::parse($at, 'Europe/Zurich'),
            'place' => 'Schulzimmer Testhaus 12',
        ]);
    }

    private function lastInvitation(): ParentInvitationMail
    {
        $mail = Mail::sent(ParentInvitationMail::class)->last();
        $this->assertInstanceOf(ParentInvitationMail::class, $mail);

        return $mail;
    }

    public function test_einladung_je_bestaetigte_person_ohne_kind_code_und_ort(): void
    {
        ['code' => $code] = $this->prepareAccess();
        // Termin vor dem Zeitsprung festhalten (kurz vor Mitternacht wechselt sonst das Datum)
        $at = now()->addDays(10)->setTime(16, 30);
        $this->appointment($at->toDateTimeString());
        $this->signInTeacher();
        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();

        // nur die Mutter (Vater nicht bestätigt): eine Mail
        Mail::assertSent(ParentInvitationMail::class, 1);
        $mail = $this->lastInvitation();
        $this->assertTrue($mail->hasTo('erika.elternteil@eltern.example'));
        $this->assertSame(ParentInvitationMail::SUBJECT, $mail->envelope()->subject);
        $text = $mail->render();
        $this->assertStringContainsString('Guten Tag Erika', $text);
        $this->assertStringContainsString($at->format('d.m.Y').', 16:30 Uhr', $text);
        $this->assertStringContainsString('/eltern#t=registry_par_', $text);
        // zufälliges Token entfernen, sonst trifft «6a» bzw. der Code gelegentlich darin
        $plain = (string) preg_replace('/registry_par_[A-Za-z0-9_-]+/', 'registry_par_TOKEN', $text);
        // Kontakt und Anschrift der Schule auch einzeln nicht (Auflage 1161, #314)
        $school = RegistrySettings::school();
        foreach (['Zoë', 'Bärtschi', '6a', 'Schulzimmer', 'Testhaus', $code, 'Emil', 'Elternteil', $school['street'], $school['locality'], $school['phone'], $school['email']] as $value) {
            if ($value !== '') {
                $this->assertStringNotContainsString($value, $plain, $value);
            }
        }
        $this->assertFalse($mail->changed);
        $dispatch = EmailDispatch::query()->where('message_type', 'parent_invitation')->sole();
        $this->assertSame('e…@eltern.example', $dispatch->recipient_email);
        $this->assertSame('sent', $dispatch->status);

        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertNotNull($access->invited_at);
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.invitation.state', 'invited')
            ->where('students.0.invitation.mails', 1)
            ->where('students.0.invitation.letters', 1));

        // der neue Link öffnet den Zugang zusammen mit dem Code vom Brief
        $this->loginParent(self::fragmentToken($mail->link), $code);
    }

    public function test_termin_geaendert_stand_und_hinweis(): void
    {
        $this->prepareAccess();
        $appointment = $this->appointment(now()->addDays(10)->setTime(16, 30)->toDateTimeString());
        $this->signInTeacher();
        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();
        $appointment->forceFill(['scheduled_at' => now()->addDays(11)->setTime(8, 0)])->save();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.invitation.state', 'changed'));

        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();
        $mail = $this->lastInvitation();
        $this->assertTrue($mail->changed);
        $this->assertStringContainsString('Der Termin hat sich geändert.', $mail->render());
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.invitation.state', 'invited'));
    }

    public function test_ohne_termin_online_waehlen(): void
    {
        $this->prepareAccess();
        $this->signInTeacher();
        $this->travel(2)->minutes();
        // ohne freie Zeitfenster: neutral (U6/U7), auf der Seite keine «Wahl online»
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();
        $mail = $this->lastInvitation()->render();
        $this->assertStringContainsString('Die Klassenlehrperson teilt Ihnen den Termin mit.', $mail);
        $this->assertStringNotContainsString('online einen Termin', $mail);
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('free_slots', 0));

        // mit einem freigegebenen freien Fenster: online wählen
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays(10), 'duration_minutes' => 20, 'released_at' => now()])->save();
        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasNoErrors();
        $this->assertStringContainsString('Bitte wählen Sie online einen Termin.', $this->lastInvitation()->render());
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('free_slots', 1));
    }

    public function test_ohne_bestaetigte_adresse_nur_brief(): void
    {
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertSessionHasErrors('parent_access');
        Mail::assertNotSent(ParentInvitationMail::class);
        $this->post('/uebertritt/eltern/einladen')->assertSessionHasErrors('parent_access');
    }

    public function test_klasse_vorschau_und_alle_einladen(): void
    {
        $this->prepareAccess();
        $this->confirmAddress($this->father);
        $other = $this->class->students()->where('given_name', 'Léa')->sole();
        TransitionGuardian::factory()->create(['transition_student_id' => $other->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Testmutter', 'first_name' => 'Tina', 'email' => 'tina.test@eltern.example']);

        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.children', 1)
            ->where('preview.mails', 2)
            ->where('preview.letters', 1)
            ->where('preview.codes_printed', 1));
        $this->travel(2)->minutes();
        $this->post('/uebertritt/eltern/einladen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentInvitationMail::class, 2);
        Mail::assertSent(ParentInvitationMail::class, fn (ParentInvitationMail $m): bool => $m->hasTo('emil.vaterteil@eltern.example'));
        Mail::assertNotSent(ParentInvitationMail::class, fn (ParentInvitationMail $m): bool => $m->hasTo('tina.test@eltern.example'));
        // je Person eine eigene Mail, keine Kopie an die andere Person
        Mail::assertSent(ParentInvitationMail::class, fn (ParentInvitationMail $m): bool => count($m->to) === 1 && $m->cc === [] && $m->bcc === []);
    }

    public function test_sammelbrief_eine_seite_je_person_nachdruck_nur_mit_neuem_code(): void
    {
        ['token' => $token, 'code' => $oldCode] = $this->prepareAccess();
        $other = $this->class->students()->where('given_name', 'Léa')->sole();
        TransitionGuardian::factory()->create(['transition_student_id' => $other->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Testmutter', 'first_name' => 'Tina', 'email' => 'tina.test@eltern.example']);
        $spy = new class extends ParentLetterPdf
        {
            /** @var list<array{guardian: string, code: string|null}> */
            public array $letters = [];

            public function classBytes(#[\SensitiveParameter] array $letters): string
            {
                $this->letters = array_map(fn (array $l): array => ['guardian' => $l['guardian']->first_name, 'code' => $l['code']], $letters);

                return parent::classBytes($letters);
            }
        };
        $this->app->instance(ParentLetterPdf::class, $spy);
        $this->signInTeacher();

        // ohne neuen Code: Mutter hat schon einen Brief → nur Vater und Tina (ohne bestätigte Adresse, ohne Code)
        $response = $this->postJson('/uebertritt/eltern/briefe')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame([['guardian' => 'Emil', 'code' => null], ['guardian' => 'Tina', 'code' => null]], $spy->letters);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', (string) $response->getContent()));

        // mit neuem Code: auch die Mutter, alter Brief gilt nicht mehr
        $this->postJson('/uebertritt/eltern/briefe', ['new_code' => true])->assertOk();
        $this->assertCount(3, $spy->letters);
        $newCode = collect($spy->letters)->firstWhere('guardian', 'Erika')['code'] ?? null;
        $this->assertIsString($newCode);
        $this->assertNotSame($oldCode, $newCode);
        $this->flushSession();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $oldCode])->assertSessionHasErrors('code');
        $this->loginParent($token, $newCode);
    }

    public function test_bola_und_schalter_aus(): void
    {
        $this->prepareAccess($this->foreignGuardian);
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/kinder/'.$this->foreignStudent->id.'/einladen')->assertNotFound();
        Mail::assertNotSent(ParentInvitationMail::class);

        config(['registry.parents.enabled' => false]);
        $this->post('/uebertritt/eltern/kinder/'.$this->student->id.'/einladen')->assertNotFound();
        $this->post('/uebertritt/eltern/einladen')->assertNotFound();
        $this->post('/uebertritt/eltern/briefe')->assertNotFound();
    }
}
