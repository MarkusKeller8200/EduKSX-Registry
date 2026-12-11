<?php

namespace Tests\Feature;

use App\Models\TransitionStudent;
use App\Transition\Bista;
use App\Transition\Form\TransitionFormService;
use App\Transition\Import\ImportPreparer;
use Database\Factories\TransitionStudentFactory;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * AHV-Nummer mit der Prüfung aus eduksx/core (#161): Formular der Klassenlehrperson speichert eine Nummer mit falscher
 * Prüfziffer (Hinweis beim Feld), schliesst aber erst nach der Korrektur ab (Entscheid Markus 09.12.2026); falsches
 * Format wird abgelehnt. Import und BISTA-Pflichtfelder wie bisher. Nur erfundene Nummern (Auflagen 39, 466); keine
 * Meldung nennt die Nummer.
 */
final class SocialSecurityNumberTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    /** @return array<string, mixed> */
    private function payload(string $ssn): array
    {
        return [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'social_security_number' => $ssn, 'nationality_code' => 'CH', 'first_language_code' => 'de',
                'street_address' => 'Musterweg 1', 'postal_code' => '8000', 'locality' => 'Beispielstadt', 'phone' => '',
                'reviewed' => true,
            ],
            'guardians' => [
                '1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => 'e.baertschi@example.org', 'mobile_phone' => ''],
            ],
            'ze1' => [
                'division' => 'B', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
                'decided_place' => 'Beispielstadt', 'decided_on' => now()->toDateString(),
                'conversation_held_on' => now()->toDateString(), 'conversation_place' => 'Schulhaus',
                'conversation_remark' => '', 'parent_consent' => 'agreed',
                'parents_declared_place' => 'Beispielstadt', 'parents_declared_on' => now()->toDateString(),
            ],
            'ze2' => [],
        ];
    }

    /** @return array{lock_version: int} */
    private function current(): array
    {
        return ['lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id))];
    }

    public function test_formular_gueltige_nummer_wird_in_schreibweise_gespeichert(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();

        $this->put($url, $this->payload(str_replace('.', ' ', $valid)))->assertSessionHasNoErrors();

        $this->assertSame($valid, $this->student->refresh()->social_security_number);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('personal.social_security_number', $valid)
            ->missing('missing.personal.social_security_number'));
    }

    public function test_formular_falsche_pruefziffer_speichert_sperrt_aber_den_abschluss(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $invalid = TransitionStudentFactory::invalidSocialSecurityNumber();

        // speichern geht, die Nummer bleibt
        $this->put($url, $this->payload($invalid))->assertSessionHasNoErrors();
        $this->assertSame($invalid, $this->student->refresh()->social_security_number);

        // Hinweis bei den offenen Punkten (und beim Feld), ohne die Nummer
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('missing', [
                'personal.social_security_number' => TransitionFormService::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT,
            ]));
        $this->assertStringNotContainsString(substr($invalid, 4, 4), TransitionFormService::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT);

        // abschliessen nicht möglich
        $this->post($url.'/abschliessen', $this->current())->assertSessionHasErrors('personal.social_security_number');
        $this->assertNull($this->student->refresh()->form?->submitted_at);

        // nach der Korrektur abschliessbar
        $this->put($url, $this->payload(StudentsWithoutClassTest::validSocialSecurityNumber()))->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', $this->current())->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertNotNull($this->student->refresh()->form?->submitted_at);
    }

    public function test_formular_falsches_format_wird_abgelehnt(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $before = $this->student->refresh()->social_security_number;

        foreach (['755.1234.5678.90', '756.1234.5678', '756/1234/5678/90', 'keine Nummer'] as $value) {
            $this->put($url, $this->payload($value))->assertSessionHasErrors('personal.social_security_number');
        }
        $this->assertSame($before, $this->student->refresh()->social_security_number);
    }

    public function test_importierte_nummer_mit_falscher_pruefziffer_sperrt_den_abschluss(): void
    {
        // Fixture: Nummer mit falscher Prüfziffer, wie sie der Import übernimmt
        $student = $this->student->refresh();
        $this->assertSame(SocialSecurityNumber::CHECK_DIGIT, SocialSecurityNumber::problem((string) $student->social_security_number));
        $this->assertSame(TransitionFormService::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT, TransitionFormService::socialSecurityNumberProblem($student));

        $student->forceFill(['social_security_number' => null])->save();
        $this->assertNull(TransitionFormService::socialSecurityNumberProblem($student->refresh()), 'leer sperrt den Abschluss nicht');
    }

    /** Import (#159): falsches Format → nicht übernommen, falsche Prüfziffer → Hinweis (Tests in ImportTest); Vorschau. */
    public function test_import_vorschau_ahv_mit_falscher_pruefziffer_gilt_als_fehlend(): void
    {
        $base = ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'gender' => 'f', 'born_on' => '2015-03-12',
            'nationality_code' => 'CH', 'first_language_code' => 'de', 'isr' => 'no'];

        $this->assertContains('social_security_number', ImportPreparer::bistaMissing($base + ['social_security_number' => TransitionStudentFactory::invalidSocialSecurityNumber()]));
        $this->assertNotContains('social_security_number', ImportPreparer::bistaMissing($base + ['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()]));
    }

    public function test_bista_ahv_nur_mit_richtiger_pruefziffer_erfuellt(): void
    {
        $bit = Bista::BITS['social_security_number'];
        $this->assertSame($bit, Bista::mask(['social_security_number' => TransitionStudentFactory::invalidSocialSecurityNumber()]) & $bit);
        $this->assertSame($bit, Bista::mask(['social_security_number' => '756.1234']) & $bit);
        $this->assertSame(0, Bista::mask(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()]) & $bit);
    }
}
