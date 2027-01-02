<?php

namespace Tests\Feature;

use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\ClassStatus;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RestrictsStudents;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Einwilligung der Eltern für weitere Angaben beim Übertritt (#1081, UT13). Nur erfundene Daten. */
final class HandoverConsentTest extends TestCase
{
    use RefreshDatabase, RestrictsStudents, TransitionFixtures;

    private TransitionGuardian $first;

    private TransitionGuardian $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassWithStudents();
        [$this->first, $this->second] = array_map(
            fn (int $position): TransitionGuardian => TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => $position]), [1, 2]);
    }

    private function fresh(): TransitionStudent
    {
        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    private function state(): string
    {
        return HandoverConsent::state($this->fresh());
    }

    private function complete(): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'submitted_at' => now()]);
        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
    }

    public function test_ohne_antwort_gesperrt_ein_nein_geht_vor(): void
    {
        $this->assertSame(HandoverConsent::OPEN, $this->state());
        HandoverConsent::answer($this->first, true);
        $this->assertSame(HandoverConsent::YES, $this->state());
        HandoverConsent::answer($this->second, false);
        $this->assertSame(HandoverConsent::NO, $this->state());
        $this->assertFalse(HandoverConsent::collects($this->fresh()));
        HandoverConsent::answer($this->second, true);
        $this->assertSame(HandoverConsent::YES, $this->state());
        $this->assertSame(['handover_consent.consented', 'handover_consent.refused', 'handover_consent.erased', 'handover_consent.consented'],
            DB::table('security_events')->where('action', 'like', 'handover_consent.%')->orderBy('created_at')->orderBy('id')->pluck('action')->all());
    }

    public function test_ja_zaehlt_nur_mit_sorgerecht_und_fuer_die_geltende_fassung(): void
    {
        HandoverConsent::answer($this->first, true);
        $this->first->forceFill(['details' => ['custody' => 'no']])->save();
        $this->assertSame(HandoverConsent::OPEN, $this->state());
        $this->first->forceFill(['details' => []])->save();
        $this->assertSame(HandoverConsent::YES, $this->state());
        TransitionGuardian::query()->whereKey($this->first->id)->toBase()->update(['handover_text' => '2026-01']);
        $this->assertSame(HandoverConsent::OPEN, $this->state());

        $this->second->forceFill(['authority' => GuardianAuthority::Information])->save();
        $this->expectException(ValidationException::class);
        HandoverConsent::answer($this->second, true);
    }

    public function test_andere_person_verliert_das_ja_und_behaelt_das_nein(): void
    {
        // Modell vor der Antwort geladen
        $stale = TransitionGuardian::query()->findOrFail($this->first->id);
        HandoverConsent::answer($this->first, true);
        $stale->forceFill(['last_name' => 'Andere', 'first_name' => 'Anna'])->save();
        $this->assertSame(HandoverConsent::OPEN, $this->state());

        HandoverConsent::answer($this->second, false);
        $this->second->forceFill(['last_name' => 'Neue', 'first_name' => 'Nora'])->save();
        $this->assertSame(HandoverConsent::NO, $this->state());
        $this->assertNull($this->second->refresh()->handover_answered_at);

        HandoverConsent::answer($this->first->refresh(), true);
        $this->second->delete();
        $this->assertSame(HandoverConsent::NO, $this->state(), 'das Nein bleibt ohne die Person');
    }

    public function test_sichtbar_erst_nach_abschluss_und_information(): void
    {
        HandoverConsent::answer($this->first, true);
        $this->assertFalse(HandoverConsent::allows($this->fresh()));
        $this->complete();
        TransitionStudent::query()->whereKey($this->student->id)->toBase()->update(['handover_informed_at' => null]);
        $this->assertFalse(HandoverConsent::allows($this->fresh()), 'Eltern nicht informiert');
        HandoverConsent::informed($this->fresh());
        $this->assertTrue(HandoverConsent::allows($this->fresh()));
        $this->class->forceFill(['status' => ClassStatus::InProgress])->save();
        $this->assertFalse(HandoverConsent::allows($this->fresh()), 'wieder geöffnet');
        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->restrictStudent($this->student);
        $this->assertFalse(HandoverConsent::allows($this->fresh()), 'eingeschränkte Bearbeitung');
    }

    public function test_werte_ohne_ja_auf_die_grunddaten_gekuerzt(): void
    {
        $values = ['gender' => 'f', 'isr' => true, 'unbekannt' => 'x'];
        $this->assertSame(['gender' => 'f'], HandoverConsent::limit($this->fresh(), 'transition_student_details', $values));
        $this->complete();
        HandoverConsent::informed($this->fresh());
        HandoverConsent::answer($this->first, true);
        $this->assertSame($values, HandoverConsent::limit($this->fresh(), 'transition_student_details', $values));
    }

    public function test_ja_ohne_zeitpunkt_lehnt_die_datenbank_ab(): void
    {
        $this->expectException(QueryException::class);
        TransitionGuardian::query()->whereKey($this->first->id)->toBase()->update(['handover_consent' => true]);
    }
}
