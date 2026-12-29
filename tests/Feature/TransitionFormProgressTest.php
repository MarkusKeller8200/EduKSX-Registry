<?php

namespace Tests\Feature;

use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Transition\Form\TransitionFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Menü «Zuteilung» der Klassenlehrperson (#919): Fortschritt je Schritt nur für das geöffnete Kind (Auflage 2315), Auswahl der
 * Lernenden nur mit Namen der eigenen Klasse (Auflage 2316). Erfundene Daten.
 */
final class TransitionFormProgressTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    /** @param array<string, mixed> $extra */
    private function save(array $extra = []): void
    {
        $this->put('/uebertritt/kinder/'.$this->student->id, array_replace_recursive([
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'guardians' => [
                '1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => 'e.baertschi@example.org', 'mobile_phone' => ''],
            ],
            'ze1' => ['division' => 'B', 'conversation_held_on' => now()->toDateString(), 'parent_consent' => 'agreed'],
        ], $extra))->assertSessionHasNoErrors();
    }

    /** @param array<string, bool> $expected */
    private function assertProgress(array $expected, bool $signed = false): void
    {
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(function (AssertableInertia $page) use ($expected, $signed): void {
            foreach ($expected as $step => $done) {
                $page->where('progress.'.$step, $done);
            }
            $page->where('signed', $signed);
        });
    }

    public function test_fortschritt_folgt_den_gespeicherten_angaben(): void
    {
        $this->signInTeacher();
        $this->assertProgress(['daten' => false, 'gespraech' => false, 'ze1' => false, 'abschluss' => false]);

        // Personalien bestätigt genügt nicht: der Vermerk «Mit den Eltern geprüft» gehört zum Schritt
        $this->save();
        $this->assertProgress(['daten' => false, 'ze1' => true]);
        $this->save(['data_checked' => true, 'schooling' => ['reviewed' => true], 'preliminary_talk_on' => now()->toDateString()]);
        $this->assertProgress(['daten' => true, 'gespraech' => true, 'ze1' => true, 'zweitgespraech' => false, 'ze2' => false, 'abschluss' => false]);
    }

    public function test_uneinigkeit_trennt_zweitgespraech_und_entscheid(): void
    {
        $this->signInTeacher();
        $this->save(['ze1' => ['parent_consent' => 'disagreed'], 'ze2' => ['conversation_held_on' => now()->toDateString()]]);
        $this->assertProgress(['ze1' => true, 'zweitgespraech' => true, 'ze2' => false]);
    }

    public function test_abgeschlossen_ist_nicht_unterschrieben(): void
    {
        $this->signInTeacher();
        $this->save();
        TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->forceFill(['submitted_at' => now()])->save();

        // das Formular ist fertig, die Unterschriften und das nicht erfasste Standortgespräch bleiben offen
        $this->assertProgress(['daten' => true, 'gespraech' => false, 'ze1' => true, 'abschluss' => false]);
    }

    public function test_auswahl_nur_mit_namen_der_eigenen_klasse(): void
    {
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Zuzug', 'given_name' => 'Ana', 'not_entering_at' => now()]);
        $this->signInTeacher();

        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('classmates', 2)
            ->where('classmates.0', ['id' => $this->student->id, 'name' => 'Zoë Bärtschi'])
            ->where('classmates.1.name', 'Léa Testerin'));
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
    }

    public function test_beilage_zeigt_dasselbe_menue(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id.'/rueckseite')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/rueckseite')
            ->where('student.class', '6a')
            ->where('second_talk', false)
            ->where('progress.sonderpaedagogik', false)
            ->missing('classmates'));
        // der Stand der Entscheide im Menü ist ein Zugriff auf sie (Auflage 2315)
        $this->assertTrue(DB::table('security_events')->where('action', 'placement_decisions.read')->exists());
    }
}
