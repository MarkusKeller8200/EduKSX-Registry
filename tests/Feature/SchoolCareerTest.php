<?php

namespace Tests\Feature;

use App\Career\CareerEventType;
use App\Career\CareerTimeline;
use App\Models\CareerEvent;
use App\Models\Learner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Schullaufbahn (#32): Person mit Eintritt erfassen, Ereignisse erfassen und anzeigen, Reihenfolge, Rechte (R8),
 * Verschlüsselung und Leseprotokoll für Abteilung und Bemerkung, Mandantentrennung. Nur erfundene Daten.
 */
final class SchoolCareerTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    /** @return array<string, mixed> */
    private function newPerson(array $overrides = []): array
    {
        return $overrides + [
            'family_name' => 'Testkind',
            'given_name' => 'Erfunden',
            'born_on' => '2014-05-12',
            'occurred_on' => '2027-08-16',
            'school_level' => 'secondary',
            'grade' => 1,
            'origin_school' => 'Primarschule Erfunden',
        ];
    }

    private function learnerWithEntry(): Learner
    {
        $event = CareerEvent::factory()->create();

        return $event->learner;
    }

    public function test_person_mit_eintritt_erfassen_und_anzeigen(): void
    {
        $this->signIn('editor');

        $response = $this->post('/verwaltung/schullaufbahn', $this->newPerson());

        $learner = Learner::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/schullaufbahn/'.$learner->id);
        $event = $learner->events()->firstOrFail();
        $this->assertSame(CareerEventType::Entry, $event->event_type);
        $this->assertSame(2027, $event->school_year_start);
        $this->assertSame('Sek 1', str_replace("\u{00A0}", ' ', (string) $event->placementLabel()));
        $this->assertNotNull($event->recorded_by_id);
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'career_events')->where('action', 'created')->exists());

        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/index')
            ->has('learners', 1)
            ->where('learners.0.name', 'Testkind, Erfunden')
            ->where('learners.0.active', true)
            ->where('learners.0.last_event.type_label', 'Eintritt'));

        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/show')
            ->has('events', 1)
            ->where('events.0.type_label', 'Eintritt')
            ->where('events.0.school_year', "SJ\u{00A0}27/28")
            ->where('events.0.origin_school', 'Primarschule Erfunden')
            ->where('sensitive', false)
            ->missing('events.0.division')
            ->missing('events.0.note'));
    }

    public function test_uebersicht_sortiert_nach_den_gezeigten_spalten(): void
    {
        $person = function (string $name, string $born, string $level, int $grade, string $on, bool $exited = false): void {
            $learner = Learner::factory()->create(['family_name' => $name, 'given_name' => 'Muster', 'born_on' => $born]);
            CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'entry', 'occurred_on' => $on, 'school_level' => $level, 'grade' => $grade]);
            if ($exited) {
                CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'exit', 'occurred_on' => '2027-07-09', 'school_level' => null, 'grade' => null, 'division' => null]);
            }
        };
        $person('Anton', '2013-05-01', 'secondary', 2, '2025-08-18');
        $person('Berta', '2015-05-01', 'primary', 6, '2026-08-17');
        $person('Carla', '2014-05-01', 'secondary', 1, '2026-01-10');
        $person('Dora', '2012-05-01', 'secondary', 3, '2024-08-19', exited: true);
        $this->signIn('admin');
        $names = fn (string $query): array => array_map(fn (array $l): string => explode(',', $l['name'])[0],
            $this->get('/verwaltung/schullaufbahn?status=all'.$query)->assertOk()->viewData('page')['props']['learners']);

        $this->assertSame(['Anton', 'Berta', 'Carla', 'Dora'], $names(''));
        $this->assertSame(['Dora', 'Carla', 'Berta', 'Anton'], $names('&sort=name&dir=desc'));
        $this->assertSame(['Dora', 'Anton', 'Carla', 'Berta'], $names('&sort=born_on'));
        $this->assertSame(['Berta', 'Carla', 'Anton', 'Dora'], $names('&sort=born_on&dir=desc'));
        $this->assertSame(['Anton', 'Carla', 'Berta', 'Dora'], $names('&sort=last_event'));
        $this->assertSame(['Dora', 'Berta', 'Carla', 'Anton'], $names('&sort=last_event&dir=desc'));
        $this->assertSame(['Berta', 'Carla', 'Anton', 'Dora'], $names('&sort=placement'));
        // Ausgetretene haben keine Stufe und stehen immer am Schluss
        $this->assertSame(['Anton', 'Carla', 'Berta', 'Dora'], $names('&sort=placement&dir=desc'));
        $this->assertSame(['Dora', 'Anton', 'Berta', 'Carla'], $names('&sort=status&dir=desc'));

        // Reihenfolge der Ausgetretenen verrät die frühere Stufe nicht: nach Name (Auflage 2561)
        $person('Zita', '2012-06-01', 'secondary', 1, '2024-08-19', exited: true);
        $person('Yara', '2012-06-01', 'primary', 6, '2024-08-19', exited: true);
        foreach (['asc', 'desc'] as $dir) {
            $this->assertSame(['Dora', 'Yara', 'Zita'], array_slice($names('&sort=placement&dir='.$dir), 3));
        }

        // nach Abteilung oder Bemerkung lässt sich nicht sortieren (Auflage 2561)
        foreach (['division', 'note', 'platform_id'] as $column) {
            $this->get('/verwaltung/schullaufbahn?sort='.$column)->assertSessionHasErrors('sort');
        }
        $this->get('/verwaltung/schullaufbahn?sort=name&dir=desc&q=ber')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('learners', 1)->where('filters.sort', 'name')->where('filters.dir', 'desc')->where('filters.q', 'ber'));
    }

    public function test_uebersicht_sortiert_ueber_alle_seiten(): void
    {
        foreach (range(1, 51) as $i) {
            $learner = Learner::factory()->create(['family_name' => sprintf('Muster%02d', $i), 'born_on' => sprintf('2013-%02d-%02d', intdiv($i - 1, 28) + 1, ($i - 1) % 28 + 1)]);
            CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'entry']);
        }
        $this->signIn('admin');
        $first = $this->get('/verwaltung/schullaufbahn?sort=born_on&dir=desc')->assertOk()->viewData('page')['props'];
        $this->assertCount(50, $first['learners']);
        $this->assertStringStartsWith('Muster51', $first['learners'][0]['name']);
        // der Link zur nächsten Seite behält die Sortierung
        $this->get($first['pagination']['next_url'])->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 1)
            ->where('learners.0.name', fn (string $name): bool => str_starts_with($name, 'Muster01'))->where('filters.sort', 'born_on')->where('filters.dir', 'desc'));
    }

    public function test_ereignisse_in_zeitlicher_folge(): void
    {
        $this->signIn('editor');
        $learner = $this->learnerWithEntry();
        $base = '/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse';

        $this->post($base, ['event_type' => 'promotion', 'occurred_on' => '2028-08-14', 'school_level' => 'secondary', 'grade' => 2])->assertSessionHasNoErrors();
        $this->post($base, ['event_type' => 'exit', 'occurred_on' => '2029-02-01', 'destination_school' => 'Sekundarschule Erfunden'])->assertSessionHasNoErrors();

        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('events', 3)
            ->where('events.0.type_label', 'Eintritt')
            ->where('events.1.type_label', 'Promotion')
            ->where('events.1.school_year', "SJ\u{00A0}28/29")
            ->where('events.2.type_label', 'Austritt')
            ->where('events.2.placement', null)
            ->where('learner.active', false));

        // ausgetreten: nur noch in der Liste «Ausgetreten»
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0));
        $this->get('/verwaltung/schullaufbahn?status=exited')->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 1));
        $this->get('/verwaltung/schullaufbahn?status=all&q=testk')->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 1));
        $this->get('/verwaltung/schullaufbahn?status=all&q=gibtsnicht')->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0));
    }

    public function test_reihenfolge_wird_geprueft(): void
    {
        $this->signIn('editor');
        $learner = $this->learnerWithEntry(); // Eintritt 16.08.2027
        $base = '/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse';

        // vor dem Eintritt
        $this->post($base, ['event_type' => 'promotion', 'occurred_on' => '2026-08-17', 'school_level' => 'secondary', 'grade' => 2])->assertSessionHasErrors('event_type');
        // zweiter Eintritt ohne Austritt
        $this->post($base, ['event_type' => 'entry', 'occurred_on' => '2028-01-10', 'school_level' => 'secondary', 'grade' => 1])->assertSessionHasErrors('event_type');
        // nach dem Austritt nur Wiedereintritt
        $this->post($base, ['event_type' => 'exit', 'occurred_on' => '2028-01-10'])->assertSessionHasNoErrors();
        $this->post($base, ['event_type' => 'repetition', 'occurred_on' => '2028-08-14', 'school_level' => 'secondary', 'grade' => 1])->assertSessionHasErrors('event_type');
        $this->post($base, ['event_type' => 'entry', 'occurred_on' => '2028-08-14', 'school_level' => 'secondary', 'grade' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, $learner->events()->count());

        $this->assertNull(CareerTimeline::problem([]));
    }

    public function test_stufe_und_jahrgang_werden_geprueft(): void
    {
        $this->signIn('admin');
        $learner = $this->learnerWithEntry();
        $base = '/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse';

        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2027-10-01', 'school_level' => 'secondary', 'grade' => 4])->assertSessionHasErrors('grade');
        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2027-10-01'])->assertSessionHasErrors(['school_level', 'grade']);
        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2027-10-01', 'school_level' => 'primary', 'grade' => 6, 'division' => 'A'])->assertSessionHasErrors('division');
        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2027-10-01', 'school_level' => 'kindergarten', 'grade' => 3])->assertSessionHasErrors('grade');
        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2027-10-01', 'school_level' => 'secondary', 'grade' => 1, 'division' => 'D'])->assertSessionHasErrors('division');
        $this->post($base, ['event_type' => 'change', 'occurred_on' => '2010-10-01', 'school_level' => 'secondary', 'grade' => 1])->assertSessionHasErrors('occurred_on');
        $this->assertSame(1, $learner->events()->count());

        // Austritt: Stufe wird nicht gespeichert
        $this->post($base, ['event_type' => 'exit', 'occurred_on' => '2028-01-10', 'school_level' => 'secondary', 'grade' => 2])->assertSessionHasNoErrors();
        $exit = $learner->events()->where('event_type', 'exit')->firstOrFail();
        $this->assertNull($exit->school_level);
        $this->assertNull($exit->grade);
    }

    public function test_abteilung_und_bemerkung_verschluesselt_mit_leseprotokoll(): void
    {
        $this->signIn('admin');
        $learner = $this->learnerWithEntry();

        $this->post('/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse', [
            'event_type' => 'change', 'occurred_on' => '2027-11-01', 'school_level' => 'secondary', 'grade' => 1,
            'division' => 'B', 'note' => 'Erfundene Bemerkung Testkind',
        ])->assertSessionHasNoErrors();

        $event = $learner->events()->where('event_type', 'change')->firstOrFail();
        $raw = (array) DB::table('career_events')->where('id', $event->id)->first();
        foreach (['division' => 'B', 'note' => 'Erfundene Bemerkung Testkind'] as $column => $plain) {
            $this->assertNotSame($plain, $raw[$column], "Spalte {$column} im Klartext");
            $this->assertSame($plain, Crypt::decryptString((string) $raw[$column]));
        }
        $changes = (string) DB::table('data_changes')->where('subject_type', 'career_events')->where('subject_id', $event->id)->value('changes');
        $this->assertStringNotContainsString('Erfundene Bemerkung', $changes);

        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', true)
            ->where('events.1.division', 'B')
            ->where('events.1.note', 'Erfundene Bemerkung Testkind'));

        $log = DB::table('security_events')->where('action', 'career_events.read')->get();
        $this->assertCount(1, $log);
        $this->assertStringContainsString($learner->id, (string) $log[0]->details);
        $this->assertStringNotContainsString('Erfundene Bemerkung', (string) $log[0]->details);
    }

    public function test_rechte_je_rolle(): void
    {
        $learner = $this->learnerWithEntry();
        $event = $learner->events()->firstOrFail();
        $event->forceFill(['division' => 'A', 'note' => 'Erfunden geheim'])->save();
        $base = '/verwaltung/schullaufbahn/'.$learner->id;

        // reader: lesen ohne Abteilung und Bemerkung, nichts schreiben
        $this->signIn('reader');
        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('events.0.division')->missing('events.0.note'));
        $this->post('/verwaltung/schullaufbahn', $this->newPerson())->assertForbidden();
        $this->post($base.'/ereignisse', ['event_type' => 'exit', 'occurred_on' => '2028-01-10'])->assertForbidden();
        $this->assertSame(0, DB::table('security_events')->where('action', 'career_events.read')->count());

        // editor: korrigiert, ohne Abteilung und Bemerkung zu sehen oder zu ändern
        $this->signIn('editor');
        $this->put($base.'/ereignisse/'.$event->id, [
            'event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'secondary', 'grade' => 1,
            'division' => 'C', 'note' => 'überschrieben', 'lock_version' => $event->lock_version,
        ])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame('2027-08-17', $event->occurred_on->toDateString());
        $this->assertSame('A', $event->division);
        $this->assertSame('Erfunden geheim', $event->note);
        $this->delete($base.'/ereignisse/'.$event->id, ['lock_version' => $event->lock_version])->assertForbidden();
        // Abteilung, die der editor nicht sieht, wird nicht stillschweigend gelöscht
        $this->put($base.'/ereignisse/'.$event->id, [
            'event_type' => 'entry', 'occurred_on' => '2027-08-17', 'school_level' => 'primary', 'grade' => 6, 'lock_version' => $event->lock_version,
        ])->assertSessionHasErrors('school_level');
        $this->assertSame('A', $event->refresh()->division);

        // Schulleitung: liest Abteilung und Bemerkung, erfasst aber nicht
        $this->signIn('school_head');
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->where('events.0.division', 'A'));
        $this->post($base.'/ereignisse', ['event_type' => 'exit', 'occurred_on' => '2028-01-10'])->assertForbidden();

        // SHP: kein Zugriff auf Abteilung
        $this->signIn('special_needs');
        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('events.0.division'));
    }

    public function test_loeschen_nur_admin_und_nicht_das_einzige_ereignis(): void
    {
        $this->signIn('admin');
        $learner = $this->learnerWithEntry();
        $entry = $learner->events()->firstOrFail();
        $base = '/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse/';

        $this->from('/verwaltung/schullaufbahn/'.$learner->id)
            ->delete($base.$entry->id, ['lock_version' => $entry->lock_version])->assertSessionHasErrors('event');
        $this->assertSame(1, $learner->events()->count());

        $this->post('/verwaltung/schullaufbahn/'.$learner->id.'/ereignisse', ['event_type' => 'exit', 'occurred_on' => '2028-01-10'])->assertSessionHasNoErrors();
        $exit = $learner->events()->where('event_type', 'exit')->firstOrFail();
        // Eintritt löschen, solange der Austritt besteht: Reihenfolge verletzt
        $this->delete($base.$entry->id, ['lock_version' => $entry->lock_version])->assertSessionHasErrors('event');

        $this->delete($base.$exit->id, ['lock_version' => $exit->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(1, $learner->events()->count());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'career_events')->where('action', 'deleted')->exists());
    }

    public function test_gleichzeitige_aenderung_wird_erkannt(): void
    {
        $this->signIn('editor');
        $learner = $this->learnerWithEntry();

        $this->put('/verwaltung/schullaufbahn/'.$learner->id, [
            'family_name' => 'Testkind', 'given_name' => 'Zweitname', 'born_on' => '2014-05-12', 'lock_version' => $learner->lock_version + 5,
        ])->assertSessionHasErrors('lock_version');

        $this->put('/verwaltung/schullaufbahn/'.$learner->id, [
            'family_name' => 'Testkind', 'given_name' => 'Zweitname', 'born_on' => '2014-05-12', 'lock_version' => $learner->lock_version,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Zweitname', $learner->refresh()->given_name);
    }

    public function test_fremde_organisation_ist_unsichtbar(): void
    {
        $this->signIn('admin');
        $learner = $this->learnerWithEntry();
        $event = $learner->events()->firstOrFail();

        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);
        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertNotFound();
        $this->get('/verwaltung/schullaufbahn')->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0));

        // Ereignis einer anderen Person über fremde Adresse
        config(['registry.organization_id' => $learner->organization_id]);
        $other = $this->learnerWithEntry();
        $this->put('/verwaltung/schullaufbahn/'.$other->id.'/ereignisse/'.$event->id, [
            'event_type' => 'entry', 'occurred_on' => '2027-08-16', 'school_level' => 'secondary', 'grade' => 1, 'lock_version' => 0,
        ])->assertNotFound();
    }
}
