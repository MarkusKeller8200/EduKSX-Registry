<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Löschvorschlag der Schullaufbahn und Löschen einer Person (#256, Story 22-8, R9, Auflagen 128, 225, 534, 970–979):
 * Frist (Schuljahr nach dem Austritt + 30 Tage), Rekurs-Sperre, Recht learners.delete, Bestätigung, frischer zweiter
 * Faktor, Kaskade mit Historie, Übertritt bleibt, Nachweis ohne Inhalte, Mandantentrennung. Nur erfundene Daten.
 */
final class CareerDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const LIST = '/verwaltung/schullaufbahn/loeschvorschlag';

    /** beide Bestätigungen (Auflage 2565) */
    private const CONFIRMED = ['archived' => true, 'confirm' => true];

    private const A = '01937a00-0000-7000-8000-0000000000aa';

    private const B = '01937a00-0000-7000-8000-0000000000bb';

    protected function tearDown(): void
    {
        Organization::set(null);
        parent::tearDown();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Europe/Zurich'));
        // neue Sitzung (sonst gilt die frühere Sitzung nach der Zeitreise als abgelaufen)
        $this->flushSession();
    }

    /** Erfundene Person: Eintritt Sek 1 am 12.08.2024, Austritt am 09.07.2027 (Schuljahr 2026/27). */
    private function exited(string $family = 'Merkwertli', bool $exit = true): Learner
    {
        $learner = Learner::factory()->create(['family_name' => $family, 'given_name' => 'Zoë', 'born_on' => '2012-03-12']);
        CareerEvent::factory()->create([
            'learner_id' => $learner->id, 'event_type' => 'entry', 'occurred_on' => '2024-08-12', 'school_year_start' => 2024,
            'school_level' => 'secondary', 'grade' => 1, 'division' => 'A', 'note' => 'MERKWERT-BEMERKUNG',
            'origin_school' => 'MERKWERT-PRIMAR',
        ]);
        if ($exit) {
            CareerEvent::factory()->create([
                'learner_id' => $learner->id, 'event_type' => 'exit', 'occurred_on' => '2027-07-09', 'school_year_start' => 2026,
                'school_level' => null, 'grade' => null, 'destination_school' => 'MERKWERT-ZIEL',
            ]);
        }

        return $learner;
    }

    private function details(Learner $learner): void
    {
        CareerClassAssignment::query()->forceCreate([
            'organization_id' => $learner->organization_id, 'learner_id' => $learner->id, 'school_year_start' => 2024,
            'starts_on' => '2024-08-12', 'ends_on' => '2027-07-09', 'school_house_name' => 'MERKWERT-SCHULHAUS', 'class_name' => '1a',
        ]);
        $measure = new CareerMeasure;
        $measure->forceFill([
            'organization_id' => $learner->organization_id, 'learner_id' => $learner->id,
            'measure_type' => 'daz', 'detail' => 'MERKWERT-MASSNAHME', 'starts_on' => '2024-08-12',
        ])->save();
    }

    private function url(Learner $learner): string
    {
        return '/verwaltung/schullaufbahn/'.$learner->id;
    }

    public function test_vorschlag_erst_nach_der_frist_und_nur_fuer_ausgetretene(): void
    {
        $exited = $this->exited();
        $this->exited('Aktiv', exit: false);

        $this->at('2027-08-30 23:00:00');
        $this->signIn('admin');
        $this->get(self::LIST)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/loeschvorschlag')->has('learners', 0));
        $this->get($this->url($exited))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.due', false)->where('deletion.due_on', '2027-08-31'));

        // Schuljahr 2027/28 beginnt am 1. August, + 30 Tage
        $this->at('2027-08-31 00:00:00');
        $this->signIn('admin');
        $this->get(self::LIST)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('learners', 1)
            // nur nötige Felder: Name, Austritt, fällig seit
            ->where('learners.0', ['id' => $exited->id, 'name' => 'Merkwertli, Zoë', 'exit_on' => '2027-07-09', 'due_on' => '2027-08-31'])
            ->where('held', 0));
        $response = $this->get($this->url($exited));
        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.due', true)->where('deletion.held', false)->where('deletion.deletable', true));
    }

    public function test_wiedereintritt_hebt_den_vorschlag_auf(): void
    {
        $learner = $this->exited();
        CareerEvent::factory()->create([
            'learner_id' => $learner->id, 'event_type' => 'entry', 'occurred_on' => '2027-08-16', 'school_year_start' => 2027,
            'school_level' => 'secondary', 'grade' => 3,
        ]);
        $this->at('2028-09-01 00:00:00');
        $this->signIn('admin');
        $this->get(self::LIST)->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0));
        $this->get($this->url($learner))->assertInertia(fn (AssertableInertia $page) => $page->where('deletion', null));
    }

    public function test_nur_mit_recht_learners_delete(): void
    {
        $learner = $this->exited();
        $this->at('2027-09-01 00:00:00');
        // Sekretariat darf löschen (Auflage 970, bestätigt Markus 14.12.2026), siehe test_sekretariat_darf_loeschen_*
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get(self::LIST)->assertForbidden();
            $this->delete($this->url($learner), self::CONFIRMED)->assertForbidden();
            if ($role !== 'special_needs') {
                $this->get($this->url($learner))->assertInertia(fn (AssertableInertia $page) => $page->where('deletion', null));
            }
        }
        $this->assertNotNull(Learner::query()->find($learner->id));
    }

    public function test_sekretariat_darf_loeschen_ohne_einblick_in_die_zuteilung(): void
    {
        $learner = $this->exited();
        $held = $this->exited('Gesperrt');
        $student = TransitionStudent::factory()->create();
        $student->forceFill(['learner_id' => $held->id, 'career_transferred_at' => '2024-08-20 10:00:00'])->save();
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted']);
        $decision->forceFill(['referred_on' => '2024-06-01', 'decided_on' => '2024-06-20', 'notified_on' => '2024-06-25', 'appeal_filed_on' => '2024-07-10'])->save();

        $this->at('2027-09-01 08:00:00');
        $this->signIn('secretariat');
        // Sekretariat ohne placement_decisions.read_sensitive: gesperrte Person weder in der Liste noch als Zahl
        $this->get(self::LIST)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/schullaufbahn/loeschvorschlag')
            ->has('learners', 1)->where('learners.0.id', $learner->id)->where('held', null));
        $this->get($this->url($learner))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.due', true)->where('deletion.held', null)->where('deletion.deletable', true));
        $this->delete($this->url($held), self::CONFIRMED)
            ->assertSessionHasErrors(['learner' => 'Die Person kann zurzeit nicht gelöscht werden.']);

        $this->delete($this->url($learner), self::CONFIRMED)->assertSessionHasNoErrors()->assertRedirect(self::LIST);
        $this->assertNull(Learner::query()->find($learner->id));
        $this->assertNotNull(Learner::query()->find($held->id));
        $this->assertSame(1, DB::table('security_events')->where('action', 'career.learner_deleted')->count());
    }

    public function test_loeschen_verlangt_bestaetigung_und_frischen_zweiten_faktor(): void
    {
        $learner = $this->exited();
        $this->at('2027-09-01 08:00:00');
        $this->signIn('admin');
        $this->delete($this->url($learner))->assertSessionHasErrors('confirm');
        $this->delete($this->url($learner), ['archived' => true, 'confirm' => false])->assertSessionHasErrors('confirm')->assertSessionDoesntHaveErrors('archived');
        // ohne bestätigte Archivierung keine Löschung (Auflage 2565)
        $this->delete($this->url($learner), ['confirm' => true])->assertSessionHasErrors('archived')->assertSessionDoesntHaveErrors('confirm');

        $this->travel(11)->minutes();
        $this->delete($this->url($learner), self::CONFIRMED)->assertRedirect('/admin/bestaetigen');
        $this->assertNotNull(Learner::query()->find($learner->id));
    }

    public function test_mehrere_loeschen_nur_mit_beiden_bestaetigungen_recht_und_zweitem_faktor(): void
    {
        $ids = [$this->exited()->id, $this->exited('Zweitli')->id];
        $this->at('2027-09-01 08:00:00');
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->delete(self::LIST, ['learners' => $ids] + self::CONFIRMED)->assertForbidden();
        }
        $this->signIn('secretariat');
        $this->delete(self::LIST, ['learners' => $ids])->assertSessionHasErrors(['archived', 'confirm']);
        $this->delete(self::LIST, ['learners' => $ids, 'confirm' => true])->assertSessionHasErrors('archived');
        $this->delete(self::LIST, self::CONFIRMED)->assertSessionHasErrors('learners');
        $this->delete(self::LIST, ['learners' => ['x']] + self::CONFIRMED)->assertSessionHasErrors('learners.0');
        $this->delete(self::LIST, ['learners' => array_map(fn (int $i): string => sprintf('01937a00-0000-7000-8000-%012d', $i), range(1, 101))] + self::CONFIRMED)
            ->assertSessionHasErrors('learners');
        $this->travel(11)->minutes();
        $this->delete(self::LIST, ['learners' => $ids] + self::CONFIRMED)->assertRedirect('/bestaetigen');
        $this->assertSame(2, Learner::query()->count());
    }

    public function test_mehrere_loeschen_prueft_jede_person_und_nennt_nur_anzahlen(): void
    {
        $due = [$this->exited(), $this->exited('Zweitli')];
        $active = $this->exited('Aktivli', exit: false);
        $other = $this->exited('Nichtgewaehlt');
        $this->at('2027-09-01 08:00:00');
        $this->signIn('secretariat');

        // unbekannte und nicht fällige Personen zählen gleich, ohne Grund und ohne Namen (Auflage 2566)
        $this->delete(self::LIST, ['learners' => [$due[0]->id, $due[0]->id, $due[1]->id, $active->id, '01937a00-0000-7000-8000-00000000dead']] + self::CONFIRMED)
            ->assertSessionHasNoErrors()->assertRedirect(self::LIST)
            ->assertSessionHas('status', '2 Personen sind mit ihrer Schullaufbahn gelöscht. 2 Personen konnten zurzeit nicht gelöscht werden.');
        $this->assertEqualsCanonicalizing([$active->id, $other->id], Learner::query()->pluck('id')->all());
        $logs = DB::table('security_events')->where('action', 'career.learner_deleted')->pluck('details');
        $this->assertCount(2, $logs);
        foreach ($logs as $details) {
            $this->assertTrue(json_decode((string) $details, true)['archive_confirmed'] ?? null);
        }

        $this->delete(self::LIST, ['learners' => [$active->id]] + self::CONFIRMED)
            ->assertSessionHasErrors(['learner' => 'Die Person kann zurzeit nicht gelöscht werden.']);
    }

    public function test_mehrere_loeschen_haelt_rekurs_zurueck_und_entfernt_aus_liste_und_suche(): void
    {
        $due = [$this->exited(), $this->exited('Zweitli')];
        $held = $this->exited('Rekursli');
        $student = TransitionStudent::factory()->create();
        $student->forceFill(['learner_id' => $held->id, 'career_transferred_at' => '2024-08-20 10:00:00'])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted'])
            ->forceFill(['referred_on' => '2024-06-01', 'decided_on' => '2024-06-20', 'notified_on' => '2024-06-25', 'appeal_filed_on' => '2024-07-10'])->save();
        $this->at('2027-09-01 08:00:00');
        $this->signIn('secretariat');

        // die Meldung nennt den Rekurs nicht (Auflage 973)
        $this->delete(self::LIST, ['learners' => [$due[0]->id, $due[1]->id, $held->id]] + self::CONFIRMED)
            ->assertSessionHas('status', '2 Personen sind mit ihrer Schullaufbahn gelöscht. 1 Person konnte zurzeit nicht gelöscht werden.');
        $this->assertSame([$held->id], Learner::query()->pluck('id')->all());
        $this->get(self::LIST)->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0));
        foreach (['Merkwertli', 'Zweitli'] as $name) {
            $this->get('/verwaltung/schullaufbahn?status=all&q='.$name)->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 0));
        }
    }

    public function test_loescht_person_mit_laufbahn_historie_und_nachweis_ohne_inhalte(): void
    {
        $learner = $this->exited();
        $this->details($learner);
        $other = $this->exited('Bleibt', exit: false);
        $student = TransitionStudent::factory()->create(['family_name' => 'Merkwertli', 'given_name' => 'Zoë']);
        $student->forceFill(['learner_id' => $learner->id, 'career_transferred_at' => '2024-08-20 10:00:00'])->save();
        $ids = [
            'career_events' => CareerEvent::query()->where('learner_id', $learner->id)->pluck('id')->all(),
            'career_class_assignments' => CareerClassAssignment::query()->where('learner_id', $learner->id)->pluck('id')->all(),
            'career_measures' => CareerMeasure::query()->where('learner_id', $learner->id)->pluck('id')->all(),
        ];
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'learners')->where('subject_id', $learner->id)->exists());

        $this->at('2027-09-01 08:00:00');
        $this->signIn('admin');
        $this->delete($this->url($learner), self::CONFIRMED)->assertSessionHasNoErrors()
            ->assertRedirect(self::LIST);

        $this->assertNull(Learner::query()->find($learner->id));
        $this->assertSame(0, CareerEvent::query()->where('learner_id', $learner->id)->count());
        $this->assertSame(0, CareerClassAssignment::query()->where('learner_id', $learner->id)->count());
        $this->assertSame(0, CareerMeasure::query()->where('learner_id', $learner->id)->count());
        // andere Person unverändert
        $this->assertNotNull(Learner::query()->find($other->id));
        $this->assertSame(1, CareerEvent::query()->where('learner_id', $other->id)->count());

        // Historie: nur der Eintrag «deleted» der Person, ohne Werte
        foreach ($ids as $table => $subjectIds) {
            $this->assertSame(0, DB::table('data_changes')->where('subject_type', $table)->whereIn('subject_id', $subjectIds)->count(), $table);
        }
        $rest = DB::table('data_changes')->where('subject_type', 'learners')->where('subject_id', $learner->id)->get();
        $this->assertCount(1, $rest);
        $this->assertSame('deleted', $rest[0]->action);
        $this->assertNull($rest[0]->changes);

        // Übertritt bleibt (eigene Frist), Verweis gelöst, Übernahme legt die Person nicht neu an
        $student->refresh();
        $this->assertNull($student->learner_id);
        $this->assertNotNull($student->career_transferred_at);

        // Nachweis nur mit ID und Anzahlen
        $log = DB::table('security_events')->where('action', 'career.learner_deleted')->sole();
        $context = json_decode((string) $log->details, true);
        $this->assertSame($learner->id, $context['learner_id'] ?? null);
        $this->assertTrue($context['archive_confirmed'] ?? null);
        $this->assertSame(2, $context['events'] ?? null);
        $this->assertSame(1, $context['class_assignments'] ?? null);
        $this->assertSame(1, $context['measures'] ?? null);
        $this->assertSame(1, $context['transition_links'] ?? null);

        // Merkwerte stehen nirgends mehr (Historie, Sicherheitsprotokoll), Suche findet die Person nicht
        $raw = json_encode(DB::table('data_changes')->get()).json_encode(DB::table('security_events')->get());
        foreach (['Merkwertli', 'MERKWERT', 'Zoë', 'Zoë', '2012-03-12'] as $needle) {
            $this->assertStringNotContainsString($needle, (string) $raw, $needle);
        }
        $this->get('/verwaltung/schullaufbahn?status=all&q=Merkwertli')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('learners', 0));
        $this->get($this->url($learner))->assertNotFound();
    }

    public function test_vor_der_frist_nicht_loeschbar(): void
    {
        $learner = $this->exited();
        $this->at('2027-08-30 08:00:00');
        $this->signIn('admin');
        $this->delete($this->url($learner), self::CONFIRMED)->assertSessionHasErrors('learner');
        $this->assertNotNull(Learner::query()->find($learner->id));
    }

    public function test_rekurs_sperre_stellt_zurueck(): void
    {
        $learner = $this->exited();
        $student = TransitionStudent::factory()->create();
        $student->forceFill(['learner_id' => $learner->id, 'career_transferred_at' => '2024-08-20 10:00:00'])->save();
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted']);
        $decision->forceFill(['referred_on' => '2024-06-01', 'decided_on' => '2024-06-20', 'notified_on' => '2024-06-25', 'appeal_filed_on' => '2024-07-10'])->save();

        $this->at('2027-09-01 08:00:00');
        $this->signIn('admin');
        $this->get(self::LIST)->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0)->where('held', 1));
        $this->get($this->url($learner))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.due', true)->where('deletion.held', true)->where('deletion.deletable', false));
        $this->delete($this->url($learner), self::CONFIRMED)->assertSessionHasErrors('learner');
        $this->assertNotNull(Learner::query()->find($learner->id));

        // Rekurs entschieden: Weiterzug 30 Tage, danach löschbar
        $decision->forceFill(['appeal_decided_on' => '2027-09-01'])->save();
        $this->at('2027-10-02 08:00:00');
        $this->signIn('admin');
        $this->delete($this->url($learner), self::CONFIRMED)->assertSessionHasNoErrors();
        $this->assertNull(Learner::query()->find($learner->id));
    }

    public function test_rekurs_sperre_ohne_einblick_in_die_zuteilung_nur_als_nicht_loeschbar(): void
    {
        $learner = $this->exited();
        $student = TransitionStudent::factory()->create();
        $student->forceFill(['learner_id' => $learner->id, 'career_transferred_at' => '2024-08-20 10:00:00'])->save();
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted']);
        $decision->forceFill(['referred_on' => '2024-06-01', 'decided_on' => '2024-06-20', 'notified_on' => '2024-06-25', 'appeal_filed_on' => '2024-07-10'])->save();
        // erfundene Rollenzuteilung: admin ohne Einblick in die Zuteilung (Auflage 973)
        Gate::before(fn (mixed $user, string $ability): ?bool => $ability === 'placement_decisions.read_sensitive' ? false : null);

        $this->at('2027-09-01 08:00:00');
        $this->signIn('admin');
        $this->get(self::LIST)->assertInertia(fn (AssertableInertia $page) => $page->has('learners', 0)->where('held', null));
        $this->get($this->url($learner))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.due', true)->where('deletion.held', null)->where('deletion.deletable', false));
        $this->delete($this->url($learner), self::CONFIRMED)
            ->assertSessionHasErrors(['learner' => 'Die Person kann zurzeit nicht gelöscht werden.']);
        $this->assertNotNull(Learner::query()->find($learner->id));
    }

    public function test_loesch_job_zaehlt_nur_und_entfernt_den_nachweis_nach_dreissig_tagen(): void
    {
        $kept = $this->exited('Gezaehlt');
        $gone = $this->exited();
        $this->at('2027-09-01 08:00:00');
        $this->signIn('admin');
        $this->delete($this->url($gone), self::CONFIRMED)->assertSessionHasNoErrors();

        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        // R9: gelöscht wird nur auf Knopfdruck
        $this->assertNotNull(Learner::query()->find($kept->id));
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'learners')->where('subject_id', $gone->id)->exists());

        $this->at('2027-10-02 08:00:00');
        $this->assertSame(0, Artisan::call('registry:loeschfristen'));
        $this->assertNotNull(Learner::query()->find($kept->id));
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'learners')->where('subject_id', $gone->id)->exists());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'learners')->where('subject_id', $kept->id)->exists());
    }

    public function test_mandanten_getrennt(): void
    {
        config(['registry.tenants' => ['schule-a.example' => self::A, 'schule-b.example' => self::B]]);
        $foreign = Organization::run(self::B, fn (): Learner => $this->exited('Fremd'));
        $own = Organization::run(self::A, fn (): Learner => $this->exited('Eigen'));

        $this->at('2027-09-01 08:00:00');
        $user = Organization::run(self::A, fn () => User::factory()->role('admin')->withTwoFactor()->create());
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        $this->get('http://schule-a.example'.self::LIST)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('learners', 1)->where('learners.0.id', $own->id));
        $this->delete('http://schule-a.example'.$this->url($foreign), self::CONFIRMED)->assertNotFound();
        $this->delete('http://schule-a.example'.self::LIST, ['learners' => [$foreign->id]] + self::CONFIRMED)->assertSessionHasErrors('learner');
        $this->assertTrue(Organization::run(self::B, fn (): bool => Learner::query()->whereKey($foreign->id)->exists()));
    }
}
