<?php

namespace Tests\Feature;

use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\SignatureRequest;
use App\Models\TransitionDataTransfer;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\RestoreHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * «Abschluss und Datenübernahme» (#644, #645, Auflagen 1760–1762): letzter Export je Datei, Bestätigung der Übernahme,
 * Abschlusskontrolle und Auswirkungen. Nur Zahlen und Zeiten, nur erfundene Daten.
 */
final class ClosingPageTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.features.class_assignment' => true, 'registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'status' => 'open'])->save();
        TransitionStudent::query()->where('transition_round_id', $this->round->id)->whereKeyNot($this->student->id)
            ->get()->each(fn (TransitionStudent $s) => $s->forceFill(['not_entering_at' => now()])->save());
        $this->signIn('admin');
    }

    private function place(): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'special_needs_completed_at' => now()->subDays(11)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B', 'parent_consent' => 'agreed',
        ]);
    }

    private function assignClass(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Erfundenes Schulhaus']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1b', 'division' => 'B']);
        $this->post($this->base().'/klasseneinteilung', ['versions' => [$this->student->id => null], 'house_id' => $house->id, 'class_id' => $class->id])->assertSessionHasNoErrors();
    }

    private function base(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id;
    }

    private function page(string $extra = ''): string
    {
        return '/verwaltung/abschluss?einschulung='.$this->round->id.$extra;
    }

    /** @return array<string, array{state: string, open: int}> */
    private function checklist(): array
    {
        $points = [];
        $this->get($this->page())->assertOk()->assertInertia(function (AssertableInertia $page) use (&$points): void {
            foreach ((array) $page->toArray()['props']['checklist'] as $point) {
                $points[$point['key']] = ['state' => $point['state'], 'open' => $point['open']];
            }
        });

        return $points;
    }

    public function test_abschlusskontrolle_folgt_dem_stand(): void
    {
        $this->assertSame([
            'placement' => ['state' => 'open', 'open' => 1],
            'house' => ['state' => 'open', 'open' => 0],
            'class' => ['state' => 'open', 'open' => 0],
            'signatures' => ['state' => 'open', 'open' => 1],
            'proceedings' => ['state' => 'done', 'open' => 0],
            'parent_reports' => ['state' => 'done', 'open' => 0],
            'transfer' => ['state' => 'open', 'open' => 0],
        ], $this->checklist());

        $this->place();
        $points = $this->checklist();
        $this->assertSame('done', $points['placement']['state']);
        $this->assertSame(['state' => 'open', 'open' => 1], $points['house']);
        $this->assertSame(['state' => 'open', 'open' => 1], $points['class']);

        $this->assignClass();
        $points = $this->checklist();
        $this->assertSame('done', $points['house']['state']);
        // alle in einer Klasse, aber die Einteilung ist noch nicht abgeschlossen
        $this->assertSame(['state' => 'open', 'open' => 0], $points['class']);
        $this->round->refresh()->forceFill(['placement_completed_at' => now()])->save();
        $this->assertSame('done', $this->checklist()['class']['state']);

        (new ParentReportItem)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id,
            'target' => 'student', 'field' => 'street_address', 'new_value' => 'Musterweg 1', 'status' => ParentReportItem::OPEN])->save();
        $this->assertSame(['state' => 'open', 'open' => 1], $this->checklist()['parent_reports']);
    }

    public function test_fehlende_unterschriften_stehen_in_der_abschlusskontrolle(): void
    {
        $this->place();
        $this->assertSame(['state' => 'open', 'open' => 1], $this->checklist()['signatures']);

        // ein Kind ohne Klasse fehlt in der Übersicht je Klasse, zählt hier aber dazu
        $class = $this->student->transition_class_id;
        $this->student->forceFill(['transition_class_id' => null])->save();
        $this->assertSame(['state' => 'open', 'open' => 1], $this->checklist()['signatures']);
        $this->student->forceFill(['transition_class_id' => $class])->save();

        $request = new SignatureRequest;
        $request->forceFill(['transition_student_id' => $this->student->id, 'document_kind' => SignatureRequest::KIND_FORM, 'status' => 'completed',
            'provider' => 'fake', 'initiated_by_type' => 'user', 'completed_at' => now()])->save();
        $this->assertSame(['state' => 'done', 'open' => 0], $this->checklist()['signatures']);

        // nicht einzuteilen: keine Unterschrift nötig
        $this->student->forceFill(['exit_outcome' => 'gymnasium_passed', 'exit_outcome_at' => now()])->save();
        $this->assertSame(0, $this->checklist()['signatures']['open']);
    }

    public function test_haengiges_verfahren_und_rekursfrist_stehen_in_der_abschlusskontrolle(): void
    {
        $this->place();
        $board = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted',
            'division' => 'B', 'referred_on' => now()->subDays(10), 'decided_on' => now()->subDays(5), 'notified_on' => now()->subDays(2)]);
        $this->assertSame(['state' => 'open', 'open' => 1], $this->checklist()['proceedings']);

        $board->forceFill(['referred_on' => now()->subDays(100), 'decided_on' => now()->subDays(95), 'notified_on' => now()->subDays(90)])->save();
        $this->assertSame(['state' => 'done', 'open' => 0], $this->checklist()['proceedings']);
    }

    public function test_ausgeschaltete_bereiche_entfallen(): void
    {
        config(['registry.features.class_assignment' => false, 'registry.parents.enabled' => false]);
        $points = $this->checklist();
        foreach (['house', 'class', 'parent_reports'] as $key) {
            $this->assertSame('none', $points[$key]['state']);
        }
    }

    public function test_letzter_export_und_bestaetigung(): void
    {
        $this->place();
        $this->assignClass();
        $this->round->refresh()->forceFill(['placement_completed_at' => now()])->save();
        $url = $this->base().'/datenuebernahme';

        // ohne Download keine Bestätigung
        $this->from($this->page())->post($url)->assertRedirect($this->page())->assertSessionHasErrors('transfer');
        $this->get($this->base().'/export/cmi-import.csv')->assertOk();
        $this->get($this->base().'/export/cmi-import.csv')->assertOk();
        $this->assertSame(1, TransitionDataTransfer::query()->count());
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('transfer.downloads.cmi.count', 1)->where('transfer.downloads.escola', null)->where('transfer.downloads.list', null)
            ->where('transfer.state', 'open'));

        // Schritt im Ablauf, wenn die direkte Übertragung ruht: folgt der Bestätigung
        config(['registry.features.escola_transfer' => false]);
        $step = function (): array {
            $steps = $this->get($this->base().'/ablauf')->viewData('page')['props']['steps'];

            return collect($steps)->firstWhere('key', 'escola_import');
        };
        $this->assertSame(['running', 'Importdatei heruntergeladen, Übernahme noch nicht bestätigt'], [$step()['state'], $step()['progress']]);
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('done', $this->checklist()['transfer']['state']);
        $this->assertSame(['done', 'Datenübernahme bestätigt'], [$step()['state'], $step()['progress']]);
        // die Lernendenliste ändert nichts, eine neue Importdatei verlangt eine neue Bestätigung
        $this->travel(1)->minutes();
        $this->get($this->base().'/export/einteilung.csv')->assertOk();
        $this->assertSame('done', $this->checklist()['transfer']['state']);
        $this->get($this->base().'/export/escola-import.csv')->assertOk();
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('transfer.state', 'outdated'));
        $this->assertSame('open', $this->checklist()['transfer']['state']);

        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('done', $this->checklist()['transfer']['state']);
        $this->delete($url)->assertSessionHasNoErrors();
        $this->assertSame('open', $this->checklist()['transfer']['state']);

        // wer es war, steht nur im Sicherheitsprotokoll
        $this->assertSame(2, DB::table('security_events')->where('action', 'transition_round.transfer_confirmed')->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'transition_round.transfer_confirmation_revoked')->count());
    }

    public function test_keine_bestaetigung_waehrend_der_sperre(): void
    {
        $this->get($this->base().'/export/einteilung.csv')->assertOk();
        RestoreHold::hold();
        $this->post($this->base().'/datenuebernahme')->assertSessionHasErrors('transfer');
        $this->assertSame(0, TransitionDataTransfer::query()->where('kind', 'confirmed')->count());
    }

    #[TestWith(['reader'])]
    #[TestWith(['editor'])]
    #[TestWith(['school_head'])]
    #[TestWith(['secretariat'])]
    public function test_bestaetigen_nur_mit_exportrecht(string $role): void
    {
        $this->signIn($role);
        $this->post($this->base().'/datenuebernahme')->assertForbidden();
        $this->delete($this->base().'/datenuebernahme')->assertForbidden();
    }

    public function test_vergleich_nennt_felder_ohne_werte(): void
    {
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('fields', null));
        $this->get($this->page('&ansicht=vergleich'))->assertInertia(function (AssertableInertia $page): void {
            $page->has('fields.list', 10)->has('fields.escola', 64);
            $props = $page->toArray()['props'];
            $cmi = collect((array) $props['fields']['cmi'])->keyBy('name');
            foreach (['S_Konfession', 'ISR', 'Allergien', 'S_Nationalität'] as $name) {
                $this->assertTrue($cmi[$name]['sensitive'], $name);
            }
            // die AHV-Nummer steht nur in der Datei des Sekretariats (#1081)
            $this->assertFalse($cmi->has('S_Sozialversicherungsnummer'));
            $this->assertFalse($cmi['S_Name']['sensitive']);
            // Aufenthaltsbewilligung gibt die Registry nicht weiter
            $this->assertTrue($cmi['S_Aufenthaltsbewilligung']['empty']);
            $this->assertFalse($cmi['S_Name']['empty']);
            $this->assertStringNotContainsString($this->student->family_name, (string) json_encode($props['fields'], JSON_UNESCAPED_UNICODE));
        });
    }

    public function test_offene_punkte_sperren_den_abschluss_nicht_und_fuehren_zurueck_auf_die_seite(): void
    {
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('closing.open_students_count', 1)
            ->has('closing.primary_access_ends_on')
            ->where('closing.work_deleted_on', '2027-08-31')
            ->where('closing.special_needs_deleted_on', '2027-10-31')
            ->where('closing.personal_deleted_on', '2027-11-01'));
        $this->post($this->base().'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version, 'from_transfer' => true])
            ->assertSessionHasNoErrors()->assertRedirect(route('verwaltung.abschluss', ['einschulung' => $this->round->id]));
        $this->assertTrue($this->round->refresh()->isClosed());
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('round.status', 'closed'));
    }

    /** #870: Hinweis zur Spalte «LP» der CMI-Datei vor und nach dem Löschen der Klassenlehrpersonen der Sek. */
    public function test_klassenlehrpersonen_der_sek_erfasst_nie_erfasst_oder_geloescht(): void
    {
        $state = function (): string {
            $value = '';
            $this->get($this->page())->assertOk()->assertInertia(function (AssertableInertia $page) use (&$value): void {
                $value = $page->toArray()['props']['closing']['class_teachers'];
            });

            return $value;
        };
        $this->assertSame('none', $state());
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Erfundenes Schulhaus']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1b', 'division' => 'B', 'teacher_name' => null]);
        $this->assertSame('none', $state());

        $class->update(['teacher_name' => 'Petra Muster']);
        $this->assertSame('present', $state());
        // der Name selbst gehört nicht auf die Seite
        $this->get($this->page())->assertDontSee('Petra Muster');

        // am Vortag der Frist geleert: nicht gelöscht, sondern nicht erfasst
        $class->update(['teacher_name' => null]);
        $this->travelTo('2027-08-30 12:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->assertSame('none', $state());

        $class->update(['teacher_name' => 'Petra Muster']);
        $this->travelTo('2027-08-31 12:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->assertSame('present', $state());
        ClassTeachers::clear($this->round);
        $this->assertSame('deleted', $state());
    }

    /** Ein Download ändert die Einschulung nicht: Eine offene Seite lässt sich danach noch abschliessen. */
    public function test_download_aendert_die_version_der_einschulung_nicht(): void
    {
        $version = $this->round->refresh()->lock_version;
        $this->get($this->base().'/export/einteilung.csv')->assertOk();
        $this->assertSame($version, $this->round->refresh()->lock_version);
    }

    public function test_mit_der_einschulung_geloescht_und_nach_schule_getrennt(): void
    {
        $this->get($this->base().'/export/einteilung.csv')->assertOk();
        $row = TransitionDataTransfer::query()->sole();
        $this->assertSame($this->round->organization_id, $row->organization_id);
        $other = Organization::run((string) Str::uuid7(), fn (): TransitionRound => TransitionRound::factory()->create(['status' => 'open']));
        $this->assertNotSame($this->round->organization_id, $other->organization_id);
        $this->post("/verwaltung/einschulungen/{$other->id}/datenuebernahme")->assertNotFound();
        $this->delete("/verwaltung/einschulungen/{$other->id}/datenuebernahme")->assertNotFound();
        $this->round->forceDelete();
        $this->assertSame(0, DB::table('transition_data_transfers')->count());
    }
}
