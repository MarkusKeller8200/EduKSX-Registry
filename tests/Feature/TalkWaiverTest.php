<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\PlacementDecision;
use App\Models\PrimaryOfficeProfile;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\Attendance;
use App\Signature\DigitalSignature;
use App\Signature\FakeSignatureService;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\TalkWaiver;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Verzicht auf das Übertrittsgespräch (#879, U135, Auflage 2259): Schalter je Schulgemeinde, dann nur mit Deepsign. Nur erfundene Daten. */
final class TalkWaiverTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->app->instance(SignatureService::class, new FakeSignatureService);
        $this->sufficient(DigitalSignature::DEEPSIGN);
        foreach ([1 => ['mother', 'Erika'], 2 => ['father', 'Emil']] as $position => [$type, $first]) {
            TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => $position, 'relationship_type' => $type,
                'last_name' => 'Muster', 'first_name' => $first, 'email' => strtolower($first).'@eltern.example']);
        }
    }

    private function sufficient(string $choice): void
    {
        app(Settings::class)->set([RegistrySettings::DIGITAL_SIGNATURE => $choice], null);
    }

    private function allow(bool $allowed = true): void
    {
        $this->student->municipality()->sole()->forceFill(['talk_waiver_allowed' => $allowed])->save();
    }

    private function fresh(): TransitionStudent
    {
        return TransitionStudent::query()->with(['form', 'guardians', 'placementDecisions', 'round', 'municipality'])->findOrFail($this->student->id);
    }

    /** @return array<string, string> */
    private function missing(): array
    {
        return app(TransitionFormService::class)->missing($this->fresh());
    }

    private function url(string $suffix = ''): string
    {
        return '/uebertritt/kinder/'.$this->student->id.$suffix;
    }

    /** @return array<string, mixed> */
    private function payload(string $mode): array
    {
        $person = fn (string $type, string $first): array => ['relationship_type' => $type, 'last_name' => 'Muster', 'first_name' => $first, 'email' => strtolower($first).'@eltern.example', 'mobile_phone' => ''];

        return [
            'lock_version' => TransitionFormService::version($this->fresh()),
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'guardians' => ['1' => $person('mother', 'Erika'), '2' => $person('father', 'Emil')],
            'ze1' => ['division' => 'B', 'conversation_mode' => $mode, 'conversation_held_on' => now()->toDateString(), 'guardians_present' => [1], 'parent_consent' => 'agreed'],
        ];
    }

    /** Abgeschlossenes Formular ohne Gespräch */
    private function submitted(string $mode = 'waived'): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'submitted_at' => now(),
            'parent_consent' => 'agreed', 'conversation_mode' => $mode, 'conversation_held_on' => null]);
    }

    public function test_ab_werk_aus_und_nur_mit_erlaubnis_der_schulgemeinde(): void
    {
        $this->signInTeacher();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('talk_waiver_allowed', false));
        $this->put($this->url(), $this->payload('waived'))->assertSessionHasErrors(['ze1.conversation_mode' => TalkWaiver::NOT_ALLOWED]);
        $this->put($this->url(), $this->payload('correspondence'))->assertSessionHasErrors(['ze1.conversation_mode' => TalkWaiver::CORRESPONDENCE_ENDED]);

        $this->allow();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('talk_waiver_allowed', true));
        $this->put($this->url(), $this->payload('waived'))->assertSessionHasNoErrors();
        $first = PlacementDecision::query()->where('stage', 1)->sole();
        $this->assertSame(['waived', null, null], [$first->conversation_mode, $first->conversation_held_on, $first->guardians_present]);
        $this->assertSame([], array_filter(array_keys($this->missing()), fn (string $key): bool => str_contains($key, 'conversation') || str_contains($key, 'present')));

        // wieder ausgeschaltet: Entwurf bleibt, lässt sich aber ohne Gespräch nicht abschliessen
        $this->allow(false);
        $this->put($this->url(), $this->payload('waived'))->assertSessionHasNoErrors();
        $this->assertSame(TalkWaiver::NOT_ALLOWED, $this->missing()['ze1.conversation_mode']);
    }

    public function test_nur_wenn_deepsign_ohne_papier_gilt_und_alle_erreichbar_sind(): void
    {
        $this->allow();
        $this->submitted();
        $this->assertNull(TalkWaiver::problem($this->fresh()));
        $this->sufficient(DigitalSignature::NONE);
        $this->assertSame(TalkWaiver::NOT_ALLOWED, TalkWaiver::problem($this->fresh()));
        $this->sufficient(DigitalSignature::DEEPSIGN);
        $father = TransitionGuardian::query()->where('position', 2)->sole();
        $father->forceFill(['no_delivery_at' => now()])->save();
        $this->assertSame(TalkWaiver::UNREACHABLE, $this->missing()['ze1.conversation_mode']);
        $father->forceFill(['no_delivery_at' => null, 'email' => null])->save();
        $this->assertSame(TalkWaiver::UNREACHABLE, $this->missing()['ze1.conversation_mode']);
        // Deepsign braucht je Person eine eigene Adresse
        $father->forceFill(['email' => 'ERIKA@eltern.example'])->save();
        $this->assertSame(TalkWaiver::SAME_ADDRESS, $this->missing()['ze1.conversation_mode']);
        // nur informationsberechtigt: unterschreibt nicht, hindert also nicht
        $father->forceFill(['authority' => 'information'])->save();
        $this->assertNull(TalkWaiver::problem($this->fresh()));
    }

    public function test_verzicht_gilt_nur_mit_deepsign_nie_vor_ort_oder_auf_papier(): void
    {
        $this->allow();
        $this->submitted();
        $student = $this->fresh();
        $this->assertSame(FormPdf::WAIVED, FormPdf::conversationOn($student->placementDecisions->first()));
        $this->signInTeacher();
        $this->post($this->url('/unterschrift-vor-ort'), ['document' => 'ze1', 'role' => 'teacher', 'method' => 'typed', 'typed_name' => trim($this->teacher->given_name.' '.$this->teacher->family_name)])
            ->assertSessionHasErrors(['onsite' => TalkWaiver::DIGITAL_ONLY]);
        $this->assertSame(Attendance::NOTE_WAIVED, Attendance::note($student, 'ze1'));
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('onsite.documents.0.digital_only', TalkWaiver::DIGITAL_ONLY));
        try {
            app(PaperConfirmation::class)->confirmDocument($student, User::factory()->create(), DocumentCodes::FIRST_DECISION);
            $this->fail('Papier angenommen');
        } catch (ValidationException $e) {
            $this->assertSame(TalkWaiver::DIGITAL_ONLY, $e->validator->errors()->first());
        }
        $plan = app(SignatureWorkflow::class)->plan($this->fresh(), $this->teacher)[SignatureRequest::KIND_FORM];
        $this->assertSame([], $plan['problems']);
        $this->assertSame(['teacher', 'guardian', 'guardian'], array_column($plan['recipients'], 'role'));

        // nach dem Abschluss nicht mehr erreichbar: Der Hinweis nennt nicht Papier oder vor Ort
        $father = TransitionGuardian::query()->where('position', 2)->sole();
        $father->forceFill(['no_delivery_at' => now()])->save();
        $this->assertContains(TalkWaiver::REOPEN, app(SignatureWorkflow::class)->plan($this->fresh(), $this->teacher)[SignatureRequest::KIND_FORM]['problems']);
        $father->forceFill(['no_delivery_at' => null])->save();

        // die Schulgemeinde schaltet aus: Abgeschlossenes bleibt, wie es ist
        $this->allow(false);
        $this->assertTrue(TalkWaiver::digitalOnly($this->fresh(), DocumentCodes::FIRST_DECISION));
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions.0.talk_waived', true)->where('decisions.0.by_correspondence', false));
    }

    public function test_frueherer_korrespondenzweg_bleibt_gueltig(): void
    {
        $this->submitted('correspondence');
        $this->assertFalse(TalkWaiver::digitalOnly($this->fresh(), DocumentCodes::FIRST_DECISION));
        app(PaperConfirmation::class)->confirmDocument($this->fresh(), User::factory()->create(), DocumentCodes::FIRST_DECISION);
        $this->assertNotNull(PlacementDecision::query()->sole()->signed_form_received_on);
        // wieder geöffnet: neu wählen
        $this->assertSame(TalkWaiver::CORRESPONDENCE_ENDED, $this->missing()['ze1.conversation_mode']);
    }

    public function test_schalter_nur_primar_admin_der_eigenen_gemeinde(): void
    {
        $municipality = $this->student->municipality()->sole();
        $person = function (string $email, string $role) use ($municipality): User {
            $user = User::factory()->withTwoFactor()->make(['email' => $email, 'name' => 'Erika Beispiel', 'role' => $role]);
            $user->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();
            (new PrimaryOfficeProfile(['given_name' => 'Erika', 'family_name' => 'Beispiel']))->forceFill(['user_id' => $user->id, 'confirmed_at' => now()])->save();

            return $user;
        };
        $confirmed = fn (int $minutes): array => [TwoFactor::SESSION_CONFIRMED => now()->subMinutes($minutes)->getTimestamp()];
        $url = '/primar/gemeinde/gespraech';
        $this->actingAs($person('staff@beispiel.example', 'primary_office'))->withSession($confirmed(0));
        $this->put($url, ['allowed' => true])->assertForbidden();
        $admin = $person('admin@beispiel.example', 'primary_office_admin');
        $this->actingAs($admin)->withSession($confirmed(61));
        $this->put($url, ['allowed' => true])->assertRedirect();
        $this->assertFalse($municipality->refresh()->talk_waiver_allowed);
        $this->actingAs($admin)->withSession($confirmed(0));
        $this->put($url, ['allowed' => 'vielleicht'])->assertSessionHasErrors('allowed');
        $this->put($url, ['allowed' => true])->assertSessionHasNoErrors();
        $this->put($url, ['allowed' => true])->assertSessionHasNoErrors();
        $this->assertTrue($municipality->refresh()->talk_waiver_allowed);
        $this->get('/primar/gemeinde')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipality.talk_waiver_allowed', true)->where('municipality.talk_waiver_ready', true));
        $this->assertSame(1, DB::table('security_events')->where('action', 'municipality.talk_waiver_changed')->count());
        $this->signIn('admin');
        $this->put($url, ['allowed' => false])->assertForbidden();
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $this->submitted();
        $migration = require base_path('database/migrations/2026_12_29_020300_add_talk_waiver.php');
        $migration->down();
        $this->assertSame('correspondence', DB::table('placement_decisions')->value('conversation_mode'));
        $migration->up();
        $this->assertSame(0, (int) DB::table('sending_municipalities')->where('talk_waiver_allowed', true)->count());
        // mehrfach hin und zurück, auch mit der Anwesenheit (#831): keine alte Regel bleibt stehen
        $attendance = require base_path('database/migrations/2026_12_29_020100_add_guardians_present_to_placement_decisions.php');
        for ($i = 0; $i < 2; $i++) {
            $migration->down();
            $attendance->down();
            $attendance->up();
            $migration->up();
            DB::table('placement_decisions')->update(['conversation_mode' => 'waived']);
        }
        $this->assertSame('waived', DB::table('placement_decisions')->value('conversation_mode'));
    }
}
