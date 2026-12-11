<?php

namespace Tests\Feature;

use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\Form\TransitionFormService;
use App\Transition\ReopenReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Formular der Klassenlehrperson in Schritten (#193, Paket Z2 aus #189): Vermerk «Mit den Eltern geprüft» nur als
 * Zeitpunkt (Auflage 602), Stand der Schritte auf der Klassenseite nur für die eigene Klasse (Auflage 601). Erfundene
 * Daten.
 */
final class TransitionFormStepsTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return array_replace_recursive([
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true,
            ],
            'guardians' => [
                '1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => 'e.baertschi@example.org', 'mobile_phone' => ''],
            ],
            'ze1' => ['division' => 'B', 'conversation_held_on' => now()->toDateString(), 'parent_consent' => 'agreed'],
        ], $extra);
    }

    private function form(): TransitionForm
    {
        return TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
    }

    public function test_vermerk_mit_den_eltern_geprueft_setzen_behalten_und_loeschen(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data_checked', false)->where('data_checked_on', null));

        $this->put($url, $this->payload(['data_checked' => true]))->assertSessionHasNoErrors();
        $checkedAt = $this->form()->data_checked_at;
        $this->assertNotNull($checkedAt);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data_checked', true)->where('data_checked_on', $checkedAt->copy()->setTimezone('Europe/Zurich')->toDateString()));

        // erneutes Speichern behält den ersten Zeitpunkt; ohne Schlüssel bleibt der Vermerk
        $this->travel(5)->minutes();
        $this->put($url, $this->payload(['data_checked' => true]))->assertSessionHasNoErrors();
        $this->assertTrue($this->form()->data_checked_at?->equalTo($checkedAt));
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->assertNotNull($this->form()->data_checked_at);

        // nur ein Zeitpunkt, kein Text (Auflage 602)
        $this->put($url, $this->payload(['data_checked' => 'Kopie der Daten']))->assertSessionHasErrors('data_checked');

        $this->put($url, $this->payload(['data_checked' => false]))->assertSessionHasNoErrors();
        $this->assertNull($this->form()->data_checked_at);
    }

    public function test_wiederoeffnen_behaelt_den_vermerk(): void
    {
        $this->signInTeacher();
        $this->put('/uebertritt/kinder/'.$this->student->id, $this->payload(['data_checked' => true]))->assertSessionHasNoErrors();
        $this->form()->forceFill(['submitted_at' => now()])->save();

        app(TransitionFormService::class)->reopen(TransitionStudent::query()->with('form')->findOrFail($this->student->id), ReopenReason::Supplement);

        $form = $this->form();
        $this->assertNull($form->submitted_at);
        $this->assertNotNull($form->data_checked_at);
    }

    public function test_klassenseite_zeigt_stand_der_schritte(): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/klasse')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/klasse')
            ->where('step_items.data', 'Daten geprüft')
            ->where('students.0.family_name', 'Bärtschi')
            ->where('students.0.steps', ['data' => false, 'talk' => false, 'ze1' => false, 'ze2' => null, 'submitted' => false]));

        $this->put('/uebertritt/kinder/'.$this->student->id, $this->payload([
            'data_checked' => true,
            'preliminary_talk_on' => now()->toDateString(),
            'ze1' => ['parent_consent' => 'disagreed'],
        ]))->assertSessionHasNoErrors();

        $this->get('/uebertritt/klasse')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.steps', ['data' => true, 'talk' => true, 'ze1' => true, 'ze2' => false, 'submitted' => false])
            // nur die eigene Klasse (Auflage 601)
            ->has('students', 2)
            ->where('students', fn ($students): bool => collect($students)->every(fn (array $s): bool => $s['family_name'] !== 'Fremdklasse')));
    }

    public function test_vermerk_nur_fuer_kinder_der_eigenen_klasse(): void
    {
        $this->signInTeacher();
        $this->put('/uebertritt/kinder/'.$this->foreignStudent->id, ['lock_version' => 0, 'data_checked' => true])->assertNotFound();
        $this->assertFalse(TransitionForm::query()->where('transition_student_id', $this->foreignStudent->id)->exists());
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
    }
}
