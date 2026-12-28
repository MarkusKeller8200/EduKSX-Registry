<?php

namespace Tests\Feature;

use App\Models\ConversationAppointment;
use App\Models\ConversationSlot;
use App\Models\ConversationSlotBooking;
use App\Models\ConversationWaiver;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionClass;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use App\Transition\RoundLock;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Terminfenster als Serie (#679, #680, Auflagen 1850–1854): anlegen alles oder nichts, nur Genanntes freigeben, freie Fenster einer
 * Serie verschieben oder löschen, gebuchte bleiben; fremde Klasse 404; Seite ohne unnötige Angaben zu den Gesprächen.
 */
final class ConversationSlotSeriesTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const URL = '/uebertritt/gespraeche/fenster';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->signInTeacher();
    }

    private function day(int $days): string
    {
        return now('Europe/Zurich')->addDays($days)->toDateString();
    }

    /**
     * @param  list<string>  $starts  «JJJJ-MM-TT HH:MM»
     * @return array<string, mixed>
     */
    private function payload(array $starts, bool $release = false): array
    {
        return [
            'starts' => array_map(fn (string $at): array => array_combine(['date', 'time'], explode(' ', $at)), $starts),
            'duration' => 30, 'place' => 'Zimmer 12', 'release' => $release,
        ];
    }

    /** @return list<string> Beginn aller Fenster in Ortszeit */
    private function starts(): array
    {
        return array_values(ConversationSlot::query()->orderBy('starts_at')->get()
            ->map(fn (ConversationSlot $slot): string => $slot->starts_at->copy()->setTimezone('Europe/Zurich')->format('Y-m-d H:i'))->all());
    }

    private function series(): string
    {
        return (string) ConversationSlot::query()->whereNotNull('series_id')->orderBy('starts_at')->value('series_id');
    }

    /** @return list<array{id: string, lock_version: int}> */
    private function versions(string $series): array
    {
        return array_values(ConversationSlot::query()->where('series_id', $series)->whereDoesntHave('booking')->get()
            ->map(fn (ConversationSlot $slot): array => ['id' => $slot->id, 'lock_version' => $slot->lock_version])->all());
    }

    private function foreignSlot(?string $series = null): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->foreignStudent->transition_class_id, 'starts_at' => now()->addDays(9), 'duration_minutes' => 30, 'series_id' => $series])->save();

        return $slot;
    }

    public function test_je_tag_eine_serie_und_nur_eben_angelegte_freigegeben(): void
    {
        [$a, $b] = [$this->day(10), $this->day(11)];
        $this->post(self::URL, $this->payload(["{$b} 09:00"]))->assertSessionHasNoErrors();
        $this->post(self::URL, $this->payload(["{$a} 14:45", "{$a} 14:00", "{$b} 14:00", "{$b} 14:30"], true))->assertSessionHasNoErrors();

        $this->assertSame(["{$a} 14:00", "{$a} 14:45", "{$b} 09:00", "{$b} 14:00", "{$b} 14:30"], $this->starts());
        $slots = ConversationSlot::query()->orderBy('starts_at')->get();
        $this->assertSame($slots[0]->series_id, $slots[1]->series_id);
        $this->assertNotSame($slots[0]->series_id, $slots[3]->series_id);
        $this->assertNull($slots[2]->series_id);
        $this->assertNull($slots[2]->released_at);
        $this->assertSame(4, $slots->whereNotNull('released_at')->count());
    }

    public function test_anlegen_alles_oder_nichts(): void
    {
        $day = $this->day(10);
        // untereinander, mit bestehendem Fenster, in der Vergangenheit
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:15"]))->assertSessionHasErrors(['date' => ConversationSlots::OVERLAP]);
        $this->post(self::URL, $this->payload(["{$day} 14:00"]))->assertSessionHasNoErrors();
        $this->post(self::URL, $this->payload(["{$day} 13:00", "{$day} 14:15"]))->assertSessionHasErrors(['date' => ConversationSlots::OVERLAP]);
        $this->post(self::URL, $this->payload([$this->day(0).' 00:00', "{$day} 16:00"]))->assertSessionHasErrors(['date' => ConversationSlots::PAST]);
        $this->post(self::URL, ['starts' => []] + $this->payload(["{$day} 16:00"]))->assertSessionHasErrors('starts');
        $this->assertSame(["{$day} 14:00"], $this->starts());
        // angrenzend ist erlaubt
        $this->post(self::URL, $this->payload(["{$day} 13:30", "{$day} 14:30"]))->assertSessionHasNoErrors();
    }

    public function test_freigeben_nur_genannte_der_eigenen_klasse(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30"]));
        $first = ConversationSlot::query()->orderBy('starts_at')->firstOrFail();
        $foreign = $this->foreignSlot();

        $this->post(self::URL.'/freigeben', ['ids' => [$first->id, $foreign->id]])->assertNotFound();
        $this->post(self::URL.'/freigeben')->assertSessionHasErrors('ids');
        $this->post(self::URL.'/freigeben', ['ids' => []])->assertSessionHasErrors('ids');
        $this->assertSame(0, ConversationSlot::query()->whereNotNull('released_at')->count());

        $this->post(self::URL.'/freigeben', ['ids' => [$first->id]])->assertSessionHasNoErrors();
        $this->assertSame([$first->id], ConversationSlot::query()->whereNotNull('released_at')->pluck('id')->all());
    }

    public function test_belegtes_fenster_wird_nicht_freigegeben(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30"]));
        [$booked, $free] = ConversationSlot::query()->orderBy('starts_at')->get()->all();
        $appointment = ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => $booked->starts_at]);
        (new ConversationSlotBooking)->forceFill(['conversation_slot_id' => $booked->id, 'conversation_appointment_id' => $appointment->id])->save();

        $this->post(self::URL.'/freigeben', ['ids' => [$booked->id, $free->id]])->assertSessionHasNoErrors();
        $this->assertNull($booked->refresh()->released_at);
        $this->assertNotNull($free->refresh()->released_at);
    }

    public function test_serie_verschieben_gebuchtes_bleibt(): void
    {
        [$a, $b] = [$this->day(10), $this->day(12)];
        $this->post(self::URL, $this->payload(["{$a} 14:00", "{$a} 14:30", "{$a} 15:00"], true));
        $series = $this->series();
        app(ConversationAppointments::class)->book($this->student, ConversationSlot::query()->orderBy('starts_at')->firstOrFail());

        $this->put(self::URL."/serie/{$series}", ['date' => $b, 'time' => '09:15', 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(["{$a} 14:00", "{$b} 09:15", "{$b} 09:45"], $this->starts());
    }

    public function test_serie_auf_eigene_zeiten_verschieben(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30", "{$day} 15:00"]));
        $series = $this->series();
        foreach (['14:30' => ['14:30', '15:00', '15:30'], '14:00' => ['14:00', '14:30', '15:00']] as $time => $expected) {
            $this->put(self::URL."/serie/{$series}", ['date' => $day, 'time' => $time, 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
            $this->assertSame(array_map(fn (string $t): string => "{$day} {$t}", $expected), $this->starts());
        }
        $this->post(self::URL, $this->payload(["{$day} 16:00"]));
        $this->put(self::URL."/serie/{$series}", ['date' => $day, 'time' => '15:15', 'slots' => $this->versions($series)])->assertSessionHasErrors(['date' => ConversationSlots::OVERLAP]);
    }

    public function test_verschieben_ueber_die_zeitumstellung_behaelt_die_uhrzeit(): void
    {
        $this->travelTo(Carbon::parse('2027-03-22 08:00', 'Europe/Zurich'));
        $this->round->forceFill(['submission_due_on' => '2027-04-30'])->save();
        $this->signInTeacher();
        $this->post(self::URL, $this->payload(['2027-03-26 14:00', '2027-03-26 14:30']))->assertSessionHasNoErrors();
        $series = $this->series();
        $this->put(self::URL."/serie/{$series}", ['date' => '2027-03-30', 'time' => '14:00', 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(['2027-03-30 14:00', '2027-03-30 14:30'], $this->starts());
    }

    public function test_serie_loeschen_nur_im_angezeigten_stand(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30", "{$day} 15:00"], true));
        $series = $this->series();
        $shown = $this->versions($series);
        // inzwischen gebucht: Stand veraltet, nichts geschieht
        app(ConversationAppointments::class)->book($this->student, ConversationSlot::query()->orderBy('starts_at')->firstOrFail());
        $this->delete(self::URL."/serie/{$series}", ['slots' => $shown])->assertSessionHasErrors(['slot' => ConversationSlots::SERIES_STALE]);
        $this->assertCount(3, $this->starts());

        $this->delete(self::URL."/serie/{$series}", ['slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(["{$day} 14:00"], $this->starts());
    }

    public function test_fremde_serie_404(): void
    {
        $series = (string) Str::uuid();
        $slots = [['id' => $this->foreignSlot($series)->id, 'lock_version' => 0]];
        $this->put(self::URL."/serie/{$series}", ['date' => $this->day(11), 'time' => '09:00', 'slots' => $slots])->assertNotFound();
        $this->delete(self::URL."/serie/{$series}", ['slots' => $slots])->assertNotFound();
        $this->assertSame(1, ConversationSlot::query()->count());
    }

    public function test_seite_zeigt_gespraeche_sparsam_und_zaehlt_noetige_fenster(): void
    {
        $children = TransitionClass::query()->findOrFail($this->class->id)->students()->entering()->get();
        $waived = $children->firstWhere('given_name', 'Léa');
        $this->assertNotNull($waived);
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addDays(8), 'place' => 'Geheimort']);
        $waiver = new ConversationWaiver;
        $waiver->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $waived->id, 'waived_at' => now()])->save();

        $response = $this->get('/uebertritt/terminfenster')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('needed', $children->count() - 2)
            ->has('talks', 1)
            ->has('talks.0', 4)
            ->where('talks.0.name', 'Zoë Bärtschi')
            ->where('change_hours', 48));
        foreach (['Elternteil', 'eltern.example', 'Geheimort'] as $value) {
            $this->assertStringNotContainsString($value, (string) $response->getContent(), $value);
        }
    }

    /** Sonst stünde das Fenster auf der Seite in Kollision mit seinem eigenen Gespräch (#684). */
    public function test_von_der_lehrperson_belegtes_fenster_steht_nicht_zusaetzlich_als_gespraech(): void
    {
        $this->post(self::URL, $this->payload(["{$this->day(10)} 14:00"]))->assertSessionHasNoErrors();
        app(ConversationAppointments::class)->planInSlot($this->student, ConversationSlot::query()->sole(), null, 0);

        $this->get('/uebertritt/terminfenster')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('slots.items.0.booked_by', 'Zoë Bärtschi')
            ->has('talks', 0));
    }

    /** Der Name würde verraten, dass die Eltern mit dem ersten Entscheid nicht einverstanden sind (Auflage 1850). */
    public function test_zweites_gespraech_nur_als_belegte_zeit(): void
    {
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addDays(9), 'place' => 'Geheimort']);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'disagreed']);

        $response = $this->get('/uebertritt/terminfenster')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('talks', 1)->has('talks.0', 4)->where('talks.0.name', null));
        foreach (['Bärtschi', 'B\u00e4rtschi', 'Geheimort'] as $value) {
            $this->assertStringNotContainsString($value, (string) $response->getContent(), $value);
        }
    }

    public function test_einzeln_auf_einen_anderen_tag_verschoben_gehoert_nicht_mehr_zur_serie(): void
    {
        [$a, $b] = [$this->day(10), $this->day(12)];
        $this->post(self::URL, $this->payload(["{$a} 14:00", "{$a} 14:30", "{$a} 15:00"]))->assertSessionHasNoErrors();
        $series = $this->series();
        [$first, $second] = ConversationSlot::query()->orderBy('starts_at')->get()->all();
        $data = ['duration' => 30, 'place' => 'Zimmer 12', 'lock_version' => $first->lock_version];

        $this->put(self::URL."/{$first->id}", ['date' => $a, 'time' => '13:00'] + $data)->assertSessionHasNoErrors();
        $this->put(self::URL."/{$second->id}", ['date' => $b, 'time' => '14:30'] + $data)->assertSessionHasNoErrors();
        $this->assertSame($series, $first->refresh()->series_id);
        $this->assertNull($second->refresh()->series_id);

        $this->delete(self::URL."/serie/{$series}", ['slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(["{$b} 14:30"], $this->starts());
    }

    public function test_meldung_bei_fehlendem_datum(): void
    {
        $this->post(self::URL, $this->payload([$this->day(-1).' 14:00']))->assertSessionHasErrors(['starts.0.date' => ConversationSlots::PAST]);
    }

    public function test_eltern_sehen_die_serie_nicht(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30"], true));
        $series = $this->series();
        $this->flushSession();
        $this->signInParent();
        $response = $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page->has('slots', 2)->missing('slots.0.series'));
        $this->assertStringNotContainsString($series, (string) $response->getContent());
    }

    public function test_serie_mit_veraltetem_stand_bleibt_unveraendert(): void
    {
        [$a, $b] = [$this->day(10), $this->day(12)];
        $this->post(self::URL, $this->payload(["{$a} 14:00", "{$a} 14:30"]))->assertSessionHasNoErrors();
        $series = $this->series();
        $shown = $this->versions($series);
        // in einem anderen Tab geändert: gleiche Fenster, neuer Stand
        $second = ConversationSlot::query()->orderByDesc('starts_at')->firstOrFail();
        $change = ['date' => $a, 'time' => '15:00', 'duration' => 30, 'place' => 'Zimmer 12', 'lock_version' => $second->lock_version];
        $this->put(self::URL."/{$second->id}", $change)->assertSessionHasNoErrors();

        $foreign = ['id' => $this->foreignSlot()->id, 'lock_version' => 0];
        $current = $this->versions($series);
        // veralteter Stand, unvollständige Auswahl, fremdes Fenster dabei
        foreach ([$shown, [$current[0]], [...$current, $foreign]] as $slots) {
            $this->put(self::URL."/serie/{$series}", ['date' => $b, 'time' => '09:00', 'slots' => $slots])->assertSessionHasErrors(['slot' => ConversationSlots::SERIES_STALE]);
            $this->delete(self::URL."/serie/{$series}", ['slots' => $slots])->assertSessionHasErrors(['slot' => ConversationSlots::SERIES_STALE]);
        }
        $this->put(self::URL."/{$second->id}", ['time' => '16:00'] + $change)->assertSessionHasErrors(['slot' => ConversationSlots::STALE]);
        $this->assertEqualsCanonicalizing($current, $this->versions($series));
        $this->assertSame(3, ConversationSlot::query()->count());
    }

    public function test_serie_nicht_auf_ihr_gebuchtes_fenster_verschieben(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30", "{$day} 15:00"], true));
        $series = $this->series();
        $booked = ConversationSlot::query()->orderBy('starts_at')->firstOrFail();
        app(ConversationAppointments::class)->book($this->student, $booked);

        $this->put(self::URL."/serie/{$series}", ['date' => $day, 'time' => '14:15', 'slots' => $this->versions($series)])->assertSessionHasErrors(['date' => ConversationSlots::OVERLAP]);
        // auch einzeln bleibt das gebuchte Fenster
        $this->put(self::URL."/{$booked->id}", ['date' => $day, 'time' => '17:00', 'duration' => 30, 'lock_version' => $booked->refresh()->lock_version])->assertSessionHasErrors('slot');
        $this->delete(self::URL."/{$booked->id}")->assertSessionHasErrors('slot');
        $this->assertSame(["{$day} 14:00", "{$day} 14:30", "{$day} 15:00"], $this->starts());
        // angrenzend an das gebuchte Fenster geht es
        $this->put(self::URL."/serie/{$series}", ['date' => $day, 'time' => '13:00', 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(["{$day} 13:00", "{$day} 13:30", "{$day} 14:00"], $this->starts());
    }

    public function test_serie_beidseits_der_zeitumstellung_behaelt_den_abstand_in_ortszeit(): void
    {
        $this->travelTo(Carbon::parse('2027-03-22 08:00', 'Europe/Zurich'));
        $this->round->forceFill(['submission_due_on' => '2027-04-30'])->save();
        $this->signInTeacher();
        $this->post(self::URL, $this->payload(['2027-03-25 01:30', '2027-03-25 03:30']))->assertSessionHasNoErrors();
        $series = $this->series();

        // in dieser Nacht beginnt die Sommerzeit: 01:30 liegt davor, 03:30 danach
        $this->put(self::URL."/serie/{$series}", ['date' => '2027-03-28', 'time' => '01:30', 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $this->assertSame(['2027-03-28 01:30', '2027-03-28 03:30'], $this->starts());
    }

    public function test_nach_der_frist_ist_nichts_mehr_aenderbar(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30"]));
        $series = $this->series();
        $versions = $this->versions($series);
        $this->round->forceFill(['submission_due_on' => $this->day(-1)])->save();

        $this->post(self::URL, $this->payload(["{$day} 16:00"]))->assertSessionHasErrors('slot');
        $this->post(self::URL.'/freigeben', ['ids' => array_column($versions, 'id')])->assertSessionHasErrors('slot');
        $this->put(self::URL."/serie/{$series}", ['date' => $day, 'time' => '09:00', 'slots' => $versions])->assertSessionHasErrors('slot');
        $this->delete(self::URL."/serie/{$series}", ['slots' => $versions])->assertSessionHasErrors('slot');
        $this->assertSame(["{$day} 14:00", "{$day} 14:30"], $this->starts());
        $this->assertSame(0, ConversationSlot::query()->whereNotNull('released_at')->count());
    }

    public function test_abgeschlossene_einschulung_sperrt_serie_und_freigabe(): void
    {
        $day = $this->day(10);
        $this->post(self::URL, $this->payload(["{$day} 14:00", "{$day} 14:30"]));
        $series = $this->series();
        $versions = array_column($this->versions($series), 'lock_version', 'id');
        $this->assertNotEmpty($versions);
        // Stand der laufenden Anfrage: noch offen; gleichzeitig wird abgeschlossen (Auflage 1852)
        $open = TransitionClass::query()->with('round')->findOrFail($this->class->id);
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $closed = TransitionClass::query()->with('round')->findOrFail($this->class->id);

        $service = app(ConversationSlots::class);
        $at = Carbon::parse("{$day} 09:00", 'Europe/Zurich');
        foreach ([[$open, RoundLock::ENDED], [$closed, RoundLock::MESSAGE]] as [$class, $message]) {
            $writes = [
                'anlegen' => fn (): int => $service->create($class, [$at->copy()], 30, null, true),
                'freigeben' => fn (): int => $service->release($class, array_keys($versions)),
                'verschieben' => fn (): int => $service->moveSeries($class, $series, $at->copy(), $versions),
                'löschen' => fn (): int => $service->deleteSeries($class, $series, $versions),
            ];
            foreach ($writes as $name => $write) {
                $errors = [];
                try {
                    $write();
                } catch (ValidationException $e) {
                    $errors = $e->errors();
                }
                $this->assertSame(['slot' => [$message]], $errors, $name);
            }
        }
        $this->assertSame(["{$day} 14:00", "{$day} 14:30"], $this->starts());
        $this->assertSame(0, ConversationSlot::query()->whereNotNull('released_at')->count());
    }

    public function test_eltern_buchen_nur_freigegebene_auch_nach_dem_verschieben(): void
    {
        [$a, $b] = [$this->day(10), $this->day(12)];
        $this->post(self::URL, $this->payload(["{$a} 14:00", "{$a} 14:30"], true))->assertSessionHasNoErrors();
        $this->post(self::URL, $this->payload(["{$a} 16:00"]))->assertSessionHasNoErrors();
        $series = $this->series();
        $this->put(self::URL."/serie/{$series}", ['date' => $b, 'time' => '09:00', 'slots' => $this->versions($series)])->assertSessionHasNoErrors();
        $hidden = ConversationSlot::query()->whereNull('released_at')->sole();
        $free = ConversationSlot::query()->where('series_id', $series)->orderBy('starts_at')->firstOrFail();

        $this->flushSession();
        $this->signInParent();
        $this->get('/eltern/termin')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('slots', 2)
            ->where('slots.0.id', $free->id)
            ->where('slots.0.date', $b)
            ->where('slots.0.time', '09:00'));
        $this->post('/eltern/termin', ['slot' => $hidden->id, 'shown' => ConversationSlots::shownAs($hidden)])->assertSessionHasErrors('slot');
        $this->assertSame(0, ConversationSlotBooking::query()->count());
        $this->post('/eltern/termin', ['slot' => $free->id, 'shown' => ConversationSlots::shownAs($free)])->assertSessionHasNoErrors();
        $this->assertSame([$free->id], ConversationSlotBooking::query()->pluck('conversation_slot_id')->all());
        $this->assertTrue(ConversationAppointment::query()->sole()->scheduled_at->equalTo($free->starts_at));
    }
}
