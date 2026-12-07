<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\OutboxEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Sonderpädagogische Massnahmen in der Schullaufbahn (#83): erfassen und anzeigen, nur Schulleitung und SHP
 * (Auflage 217, U15), Leseprotokoll auch ohne Einträge (Auflage 221), Werte verschlüsselt mit eigenem Schlüssel,
 * Historie nur «changed» (Auflage 215), nie in der Outbox. Nur erfundene Daten.
 */
final class CareerMeasuresTest extends TestCase
{
    use RefreshDatabase;

    private Learner $learner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->learner = CareerEvent::factory()->create()->learner;
    }

    private function base(): string
    {
        return '/verwaltung/schullaufbahn/'.$this->learner->id;
    }

    public function test_erfassen_anzeigen_aendern_loeschen(): void
    {
        $this->signIn('special_needs');
        $this->post($this->base().'/massnahmen', [
            'measure_type' => 'if_mathematics', 'detail' => 'Erfundene Förderung', 'starts_on' => '2027-08-16', 'ends_on' => '',
        ])->assertRedirect($this->base())->assertSessionHasNoErrors();

        $measure = CareerMeasure::query()->sole();
        $this->assertSame('if_mathematics', $measure->measure_type);
        $this->assertSame('2027-08-16', $measure->starts_on);

        $this->get($this->base())->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/show')
            ->has('measures.items', 1)
            ->where('measures.items.0.type_label', 'Integrative Förderung Mathematik')
            ->where('measures.items.0.detail', 'Erfundene Förderung')
            ->where('measures.items.0.ends_on', null));

        $this->put($this->base().'/massnahmen/'.$measure->id, [
            'measure_type' => 'if_mathematics', 'detail' => 'Erfundene Förderung', 'starts_on' => '2027-08-16',
            'ends_on' => '2028-07-10', 'lock_version' => $measure->lock_version,
        ])->assertSessionHasNoErrors();
        $this->assertSame('2028-07-10', $measure->refresh()->ends_on);

        $this->put($this->base().'/massnahmen/'.$measure->id, [
            'measure_type' => 'daz', 'starts_on' => '2027-08-16', 'ends_on' => '2027-01-01', 'lock_version' => $measure->lock_version,
        ])->assertSessionHasErrors('ends_on');
        $this->put($this->base().'/massnahmen/'.$measure->id, [
            'measure_type' => 'daz', 'starts_on' => '2027-08-16', 'lock_version' => 0,
        ])->assertSessionHasErrors('lock_version');

        $this->delete($this->base().'/massnahmen/'.$measure->id, ['lock_version' => $measure->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(0, CareerMeasure::query()->count());
        $this->assertSame(['career_measures.created', 'career_measures.updated', 'career_measures.deleted'], DB::table('security_events')
            ->where('action', 'like', 'career_measures.%')->where('action', '<>', 'career_measures.read')->orderBy('id')->pluck('action')->all());
        $this->assertSame(0, OutboxEvent::query()->count(), 'Massnahmen nie als Ereignis');
    }

    public function test_werte_verschluesselt_und_historie_ohne_werte(): void
    {
        $this->signIn('school_head');
        $this->post($this->base().'/massnahmen', ['measure_type' => 'speech_therapy', 'detail' => 'Erfundenes Detail', 'starts_on' => '2027-08-16']);
        $measure = CareerMeasure::query()->sole();
        $this->put($this->base().'/massnahmen/'.$measure->id, [
            'measure_type' => 'daz', 'detail' => 'Anderes Detail', 'starts_on' => '2027-09-01', 'lock_version' => $measure->lock_version,
        ])->assertSessionHasNoErrors();
        $this->delete($this->base().'/massnahmen/'.$measure->id, ['lock_version' => $measure->refresh()->lock_version]);

        $raw = json_encode(DB::table('data_changes')->where('subject_type', 'career_measures')->get());
        $this->assertSame(3, DB::table('data_changes')->where('subject_type', 'career_measures')->count());
        foreach (['speech_therapy', 'daz', 'Erfundenes', 'Anderes', '2027-08-16', '2027-09-01'] as $needle) {
            $this->assertStringNotContainsString($needle, (string) $raw);
        }
        $log = json_encode(DB::table('security_events')->get());
        $this->assertStringNotContainsString('Detail', (string) $log);
    }

    public function test_spalten_in_der_datenbank_verschluesselt(): void
    {
        $this->signIn('special_needs');
        $this->post($this->base().'/massnahmen', ['measure_type' => 'daz', 'detail' => 'Erfundenes Detail', 'starts_on' => '2027-08-16', 'ends_on' => '2028-06-30']);
        $row = (array) DB::table('career_measures')->sole();
        foreach (['measure_type', 'detail', 'starts_on', 'ends_on'] as $column) {
            $this->assertStringNotContainsString('daz', (string) $row[$column]);
            $this->assertStringNotContainsString('2027', (string) $row[$column]);
            $this->assertStringNotContainsString('Erfunden', (string) $row[$column]);
        }
    }

    public function test_nur_schulleitung_und_shp(): void
    {
        CareerMeasure::query()->forceCreate([
            'organization_id' => $this->learner->organization_id, 'learner_id' => $this->learner->id,
            'measure_type' => 'daz', 'starts_on' => '2027-08-16',
        ]);
        $measure = CareerMeasure::query()->sole();
        foreach (['reader', 'editor', 'secretariat', 'admin'] as $role) {
            $this->signIn($role);
            $this->get($this->base())->assertInertia(fn (AssertableInertia $page) => $page->where('measures', null));
            $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'verwaltung/schullaufbahn/show', 'X-Inertia-Partial-Data' => 'measures'])
                ->get($this->base())->assertJsonPath('props.measures', null);
            $this->flushHeaders();
            $this->post($this->base().'/massnahmen', ['measure_type' => 'daz', 'starts_on' => '2027-08-16'])->assertForbidden();
            $this->put($this->base().'/massnahmen/'.$measure->id, ['measure_type' => 'daz', 'starts_on' => '2027-08-16', 'lock_version' => 0])->assertForbidden();
            $this->delete($this->base().'/massnahmen/'.$measure->id, ['lock_version' => 0])->assertForbidden();
        }
        $this->assertSame(0, DB::table('security_events')->where('action', 'career_measures.read')->count());
        $this->assertSame(1, CareerMeasure::query()->count());
    }

    public function test_leseprotokoll_auch_ohne_eintraege(): void
    {
        $this->signIn('school_head');
        $this->get($this->base())->assertInertia(fn (AssertableInertia $page) => $page->has('measures.items', 0));
        $log = DB::table('security_events')->where('action', 'career_measures.read')->sole();
        $this->assertStringContainsString($this->learner->id, (string) $log->details);
        $this->assertStringContainsString('"count":0', str_replace(' ', '', (string) $log->details));
    }

    public function test_massnahme_einer_anderen_person_404_und_mit_person_geloescht(): void
    {
        $other = CareerEvent::factory()->create()->learner;
        CareerMeasure::query()->forceCreate([
            'organization_id' => $other->organization_id, 'learner_id' => $other->id, 'measure_type' => 'daz', 'starts_on' => '2027-08-16',
        ]);
        $measure = CareerMeasure::query()->sole();
        $this->signIn('special_needs');
        $this->delete($this->base().'/massnahmen/'.$measure->id, ['lock_version' => 0])->assertNotFound();

        $other->delete();
        $this->assertSame(0, CareerMeasure::query()->count());
    }
}
