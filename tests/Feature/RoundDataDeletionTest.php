<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Übertrittsdaten ohne Schullaufbahn von Hand löschen (#363, Auflage 1251): nur bei ruhender Schullaufbahn, erst nach
 * der Frist, nur mit Recht und Bestätigung; Rekurs und Dokument beim Signaturdienst stellen zurück. Nur erfundene Daten.
 */
final class RoundDataDeletionTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private TransitionClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.features.career' => false]);
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'closed', 'closed_at' => '2027-06-30 12:00:00']);
        $school = SendingSchool::factory()->create(['name' => 'Primarschule Erfunden']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
    }

    private function child(string $given): TransitionStudent
    {
        $student = TransitionStudent::factory()->create([
            'transition_class_id' => $this->class->id, 'family_name' => 'Erfundenkind', 'given_name' => $given, 'born_on' => '2015-02-03',
        ]);
        TransitionForm::factory()->create(['transition_student_id' => $student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'division' => 'A']);

        return $student;
    }

    private function url(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id;
    }

    public function test_loeschvorschlag_erst_nach_der_frist_und_nur_mit_bestaetigung(): void
    {
        $student = $this->child('Anna');
        // Hinweise je Termin (Auflage 1570) gehen sofort mit
        $this->round->forceFill(['schedule_notes' => ['info_event_on' => 'Raum reservieren.']])->save();

        $this->travelTo('2027-08-30 12:00:00');
        $this->signIn('admin');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data_deletion', ['proposed_on' => '2027-08-31', 'due' => false, 'count' => 1]));
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])->assertSessionHasErrors('round');
        $this->assertTrue(TransitionStudent::query()->whereKey($student->id)->exists());

        $this->travelTo('2027-08-31 12:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('data_deletion.due', true));
        $this->delete($this->url().'/uebertrittsdaten')->assertSessionHasErrors('confirm');
        // ohne Archiv-Vermerk (Auflage 1253) wird nichts gelöscht
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true])->assertSessionHasErrors('archived');
        $this->assertTrue(TransitionStudent::query()->whereKey($student->id)->exists());

        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])
            ->assertRedirect($this->url())
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'gelöscht: 1'));
        $this->assertFalse(TransitionStudent::query()->whereKey($student->id)->exists());
        $this->assertSame(0, TransitionForm::query()->where('transition_student_id', $student->id)->count());
        $this->assertSame(0, PlacementDecision::query()->where('transition_student_id', $student->id)->count());
        $event = DB::table('security_events')->where('action', 'transition_students.round_data_deleted')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Erfundenkind', (string) json_encode($event));
        $this->assertNull($this->round->refresh()->schedule_notes);
    }

    public function test_rekurs_und_dokument_beim_signaturdienst_stellen_zurueck(): void
    {
        $free = $this->child('Anna');
        $appeal = $this->child('Ben');
        PlacementDecision::factory()->create(['transition_student_id' => $appeal->id, 'stage' => 3, 'status' => 'submitted'])
            ->forceFill(['referred_on' => '2027-06-01'])->save();
        $remote = $this->child('Cleo');
        DB::table('signature_requests')->insert([
            'id' => '01937a00-0000-7000-8000-00000000e001', 'organization_id' => $remote->organization_id,
            'transition_student_id' => $remote->id, 'document_kind' => 'form', 'status' => 'declined', 'provider' => 'fake',
            'provider_document_id' => 'doc-erfunden-1', 'initiated_by_type' => 'user', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->travelTo('2027-09-15 12:00:00');
        $this->signIn('admin');
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'gelöscht: 1')
                && str_contains($s, 'Zurückgestellt 1: Rekurs') && str_contains($s, 'Zurückgestellt 1: Dokument'));
        $this->assertFalse(TransitionStudent::query()->whereKey($free->id)->exists());
        $this->assertTrue(TransitionStudent::query()->whereKey($appeal->id)->exists());
        $this->assertTrue(TransitionStudent::query()->whereKey($remote->id)->exists());
    }

    public function test_nur_mit_recht_und_nur_bei_ruhender_schullaufbahn(): void
    {
        $student = $this->child('Anna');
        $this->travelTo('2027-09-15 12:00:00');

        $this->signIn('reader');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('data_deletion', null));
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])->assertForbidden();

        config(['registry.features.career' => true]);
        $this->flushSession();
        $this->signIn('admin');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('data_deletion', null));
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])->assertNotFound();
        $this->assertTrue(TransitionStudent::query()->whereKey($student->id)->exists());
    }

    public function test_nicht_abgeschlossene_einschulung_wird_nicht_geloescht(): void
    {
        $student = $this->child('Anna');
        $this->round->forceFill(['status' => 'open', 'closed_at' => null])->save();
        $this->travelTo('2027-09-15 12:00:00');
        $this->signIn('admin');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('data_deletion.due', false));
        $this->delete($this->url().'/uebertrittsdaten', ['confirm' => true, 'archived' => true])->assertSessionHasErrors('round');
        $this->assertTrue(TransitionStudent::query()->whereKey($student->id)->exists());
    }
}
