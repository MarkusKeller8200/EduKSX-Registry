<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Auth\TwoFactor;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Transition\Export\SignedDecisions;
use App\Transition\RestoreHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Unterschriebene Entscheide je Klasse als ZIP (#732, Auflagen 1990–1994): der letzte Entscheid je Kind, Fehlendes vorher
 * sichtbar, nie die Rückseite und nie ein Scan mit möglicher AHV-Nummer. Nur erfundene Daten.
 */
final class SignedDecisionsTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.features.class_assignment' => true]);
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
        TransitionStudent::query()->whereKeyNot($this->student->id)->get()->each(fn (TransitionStudent $s) => $s->forceFill(['not_entering_at' => now()])->save());
        $this->signIn('admin');
    }

    private function url(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/unterschriebene-entscheide';
    }

    private function child(string $family, string $given = 'Lena', string $consent = 'agreed'): TransitionStudent
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => $family, 'given_name' => $given]);
        $this->form($student, $consent);

        return $student;
    }

    private function form(TransitionStudent $student, string $consent = 'agreed'): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B', 'parent_consent' => $consent]);
    }

    private function signed(TransitionStudent $student, string $kind = SignatureRequest::KIND_FORM, bool $withSecond = false, bool $stored = true): void
    {
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $student->id, 'document_kind' => $kind, 'status' => $stored ? 'stored' : 'completed', 'provider' => 'fake', 'includes_second_stage' => $withSecond,
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => $stored ? now() : null,
            'signed_sha256' => $stored ? str_repeat('a', 64) : null, 'provider_document_id' => 'erfunden-'.$kind.$student->id,
        ])->save();
        if ($stored) {
            $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addYear()]);
            $document->setPdf("%PDF-1.4\nSIGNIERT-".$kind.'-'.$student->family_name."\n", SignedDocument::keyRefFor($kind));
            $document->save();
        }
    }

    private function scan(TransitionStudent $student, string $document, bool $ahv = false): PaperScan
    {
        $scan = new PaperScan(['transition_student_id' => $student->id, 'document' => $document, 'pages' => 1, 'delete_after' => now()->addYear()]);
        $scan->setPdf("%PDF-1.4\nSCAN-".$document.'-'.$student->family_name."\n");
        $scan->forceFill(['may_show_social_security_number' => $ahv])->save();

        return $scan;
    }

    /** @return array<string, mixed> */
    private function selected(string $class, string $grouping = SignedDecisions::BY_CLASS): array
    {
        $selected = [];
        $this->get($this->url().'?nach='.$grouping.'&auswahl='.$class)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$selected): void {
            $page->component('verwaltung/runden/unterschriebene-entscheide');
            $selected = $page->toArray()['props']['selected'];
        });

        return $selected;
    }

    /** @param  array<string, mixed>  $extra */
    private function load(string $class, array $extra = [], string $grouping = SignedDecisions::BY_CLASS): TestResponse
    {
        return $this->postJson($this->url(), $extra + ['nach' => $grouping, 'auswahl' => $class, 'stand' => $this->selected($class, $grouping)['version'], 'teil' => 1]);
    }

    /** @return list<string> Namen im ZIP */
    private static function names(string $zip): array
    {
        preg_match_all('/PK\x03\x04.{22}(..)\x00\x00/s', $zip, $m, PREG_OFFSET_CAPTURE);
        $names = [];
        foreach ($m[1] as [$length, $offset]) {
            $names[] = substr($zip, $offset + 4, unpack('v', $length)[1] ?? 0);
        }

        return $names;
    }

    public function test_ein_pdf_je_kind_und_fehlendes_steht_vorher_da(): void
    {
        $this->form($this->student);                                    // ohne Unterschrift
        $deepsign = $this->child('Ägypten', 'Änne');
        $this->signed($deepsign);
        $this->scan($deepsign, 'formular');                             // Original geht vor
        $this->signed($deepsign, SignatureRequest::KIND_SPECIAL_NEEDS); // Rückseite: nie dabei
        $this->scan($deepsign, 'rueckseite');
        $scan = $this->child('Berg');
        $this->scan($scan, 'formular');
        $ahv = $this->child('Chur');
        $this->scan($ahv, 'formular', ahv: true);
        $paper = $this->child('Dorf');
        $paper->form->forceFill(['form_paper_confirmed_at' => now()])->save();
        $fetching = $this->child('Egg');
        $this->signed($fetching, stored: false);

        $selected = $this->selected($this->class->id);
        $states = array_column($selected['children'], 'state', 'name');
        $this->assertSame(SignedDecisions::LABELS['signed'], $states['Ägypten Änne']);
        $this->assertSame(SignedDecisions::LABELS['scan'], $states['Berg Lena']);
        $this->assertSame(SignedDecisions::LABELS['single'], $states['Chur Lena']);
        $this->assertSame(SignedDecisions::LABELS['paper'], $states['Dorf Lena']);
        $this->assertSame(SignedDecisions::LABELS['fetching'], $states['Egg Lena']);
        $this->assertSame(SignedDecisions::LABELS['missing'], $states[$this->student->family_name.' '.$this->student->given_name]);
        $this->assertSame([2], $selected['parts']);
        $this->assertSame(1, DB::table('security_events')->where('action', 'placement_decisions.read')->where('details->context', 'list')->count());

        $response = $this->load($this->class->id)->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('gypten', (string) $response->headers->get('Content-Disposition'));
        $zip = (string) $response->getContent();
        $this->assertSame(['Ägypten_Änne_Übertrittsformular.pdf', 'Berg_Lena_Übertrittsformular.pdf'], self::names($zip));
        $this->assertStringContainsString('SIGNIERT-form-', $zip);
        $this->assertStringContainsString('SCAN-formular-Berg', $zip);
        foreach (['rueckseite', 'special_needs', 'Chur', 'SCAN-formular-Ägypten'] as $never) {
            $this->assertStringNotContainsString($never, $zip);
        }
        $event = DB::table('security_events')->where('action', 'signed_decisions.exported')->sole();
        $payload = json_decode((string) $event->details, true);
        $this->assertSame([2, 4, $this->class->id], [$payload['count'], $payload['not_included'], $payload['class_id']]);
        $this->assertStringNotContainsString('Berg', (string) $event->details);
        $this->assertSame(1, DB::table('security_events')->where('action', 'placement_decisions.read')->where('details->context', 'export')->count());
    }

    public function test_bei_uneinigkeit_zaehlt_der_ze2_und_nie_still_der_ze1(): void
    {
        $this->round->forceFill(['school_form' => false])->save();
        $this->form($this->student, 'disagreed');
        $this->scan($this->student, 'ze1');
        $child = $this->selected($this->class->id)['children'][0];
        $this->assertSame(['Zuteilungsentscheid 2', false], [$child['document'], $child['ready']]);
        $this->load($this->class->id)->assertNotFound();

        $this->signed($this->student, SignatureRequest::KIND_SECOND_DECISION, withSecond: true);
        $zip = (string) $this->load($this->class->id)->assertOk()->getContent();
        $this->assertCount(1, self::names($zip));
        $this->assertStringContainsString('SIGNIERT-ze2-', $zip);
        $this->assertStringNotContainsString('SCAN-ze1', $zip);
    }

    public function test_formular_vor_dem_ze2_unterschrieben_gilt_nicht(): void
    {
        $this->form($this->student, 'disagreed');
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'A', 'parent_consent' => 'agreed']);
        $this->signed($this->student);
        $this->assertSame(SignedDecisions::LABELS['outdated'], $this->selected($this->class->id)['children'][0]['state']);
    }

    public function test_vor_ort_unterschrieben_kommt_als_pdf_mit(): void
    {
        $this->form($this->student);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        foreach (array_keys(OnsiteSignatures::signers($this->student->refresh(), 'formular')) as $role) {
            $row = new OnsiteSignature(['transition_student_id' => $this->student->id, 'document' => 'formular', 'signer_role' => $role]);
            $row->setTypedName('Erfundene Person');
            $row->signed_at = now();
            $row->save();
        }
        $selected = $this->selected($this->class->id);
        $this->assertTrue($selected['children'][0]['ready']);
        $this->assertTrue($selected['paper_needed']);
        $zip = (string) $this->load($this->class->id)->assertOk()->getContent();
        $this->assertCount(1, self::names($zip));
        $this->assertStringContainsString('%PDF-', $zip);

        // während des Erstellens wieder geöffnet: keine Datei statt eines Blatts ohne Unterschrift
        $decisions = app(SignedDecisions::class);
        $entries = $decisions->classes($this->round->refresh(), SignedDecisions::BY_CLASS, HouseSight::everyone(), null)[$this->class->id]['entries'];
        OnsiteSignatures::forget($this->student);
        $this->assertNull($decisions->zip($entries, SignedDecisions::names($entries)));
    }

    public function test_geloeschte_kopie_steht_nicht_als_noch_unterwegs(): void
    {
        $this->form($this->student);
        $this->signed($this->student);
        SignedDocument::query()->delete();
        $this->assertSame(SignedDecisions::LABELS['removed'], $this->selected($this->class->id)['children'][0]['state']);
    }

    public function test_je_sek_klasse_und_ohne_klasse(): void
    {
        $this->form($this->student);
        $this->scan($this->student, 'formular');
        $other = $this->child('Berg');
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Erfundenes Schulhaus']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1b']);
        SecondaryClassAssignment::query()->forceCreate(['transition_round_id' => $this->round->id, 'assigned_at' => now(), 'transition_student_id' => $this->student->id, 'secondary_school_house_id' => $house->id, 'secondary_class_id' => $class->id, 'organization_id' => $this->student->organization_id]);

        $this->get($this->url().'?nach=sek-klasse')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('classes', 2)->where('classes.0.name', '1b')->where('classes.0.place', 'Erfundenes Schulhaus')->where('classes.0.ready', 1)
            ->where('classes.1.id', 'ohne')->where('classes.1.ready', 0)->where('selected', null));
        $this->assertSame(0, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
        $this->assertSame('Berg Lena', $this->selected('ohne', 'sek-klasse')['children'][0]['name']);
        $this->assertCount(1, self::names((string) $this->load($class->id, grouping: 'sek-klasse')->assertOk()->getContent()));

        config(['registry.features.class_assignment' => false]);
        $this->get($this->url().'?nach=sek-klasse')->assertInertia(fn (AssertableInertia $page) => $page->where('grouping', 'klasse')->where('groupings', ['klasse']));
        $this->postJson($this->url(), ['nach' => 'sek-klasse', 'auswahl' => $class->id, 'stand' => str_repeat('a', 64), 'teil' => 1])->assertUnprocessable();
    }

    public function test_grosse_klasse_in_teilen_und_gleiche_namen(): void
    {
        config(['registry.signed_decisions.max_mb' => 1]);
        $this->student->forceFill(['not_entering_at' => now()])->save();
        foreach ([1, 2, 3] as $n) {
            $child = $this->child('Berg');
            $child->forceFill(['born_on' => $n === 3 ? '2015-03-04' : '2015-01-02'])->save();
            $scan = $this->scan($child, 'formular');
            $scan->setPdf('%PDF-1.4'.str_repeat((string) $n, $n === 3 ? 900 * 1024 : 400 * 1024));
            $scan->save();
        }
        $parts = $this->selected($this->class->id)['parts'];
        $this->assertCount(2, $parts);
        $this->assertSame(3, array_sum($parts));
        $names = [];
        foreach ([1, 2] as $part) {
            $response = $this->load($this->class->id, ['teil' => $part])->assertOk();
            $this->assertStringContainsString('-teil-'.$part.'.zip', (string) $response->headers->get('Content-Disposition'));
            array_push($names, ...self::names((string) $response->getContent()));
        }
        $this->assertCount(3, array_unique($names));
        $this->load($this->class->id, ['teil' => 3])->assertNotFound();
    }

    public function test_geaenderter_stand_beschaedigte_kopie_und_sperre_geben_keine_datei(): void
    {
        $this->form($this->student);
        $scan = $this->scan($this->student, 'formular');
        $old = $this->selected($this->class->id)['version'];
        $this->signed($this->student);
        $this->load($this->class->id, ['stand' => $old])->assertStatus(409);
        SignedDocument::query()->delete();
        SignatureRequest::query()->delete();
        DB::table('paper_scans')->where('id', $scan->id)->update(['sha256' => str_repeat('0', 64)]);
        $this->load($this->class->id)->assertStatus(409)->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'nichts heruntergeladen'));
        RestoreHold::hold();
        $this->load($this->class->id)->assertStatus(409);
        $this->assertSame(0, DB::table('security_events')->where('action', 'signed_decisions.exported')->count());
    }

    #[TestWith(['reader'])]
    #[TestWith(['editor'])]
    public function test_nur_mit_eigenem_recht(string $role): void
    {
        $this->signIn($role);
        $this->get('/verwaltung/unterschriebene-entscheide')->assertForbidden();
        $this->get($this->url())->assertForbidden();
        $this->postJson($this->url(), [])->assertForbidden();
    }

    public function test_schulleitung_laedt_alle_blaetter_aber_keine_uebrigen_exporte(): void
    {
        $this->signed($this->child('Muster'));
        $this->signIn('school_head');
        $this->get('/verwaltung/unterschriebene-entscheide')->assertRedirect($this->url());
        $this->get($this->url().'?auswahl='.$this->class->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_close', false)->where('groupings', ['klasse', 'sek-klasse'])->where('selected.parts', [1]));
        $this->load($this->class->id)->assertOk();
        $this->get('/verwaltung/abschluss')->assertForbidden();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/einteilung.csv')->assertForbidden();
    }

    /** Entscheid Projektverantwortliche:r 28.12.2026: alle Blätter, aber weder einzeln noch nach Sek-Klasse noch die übrigen Exporte */
    public function test_sekretariat_laedt_alle_blaetter_nur_gesammelt(): void
    {
        $child = $this->child('Muster');
        $this->signed($child);
        $this->signIn('secretariat');
        $this->get($this->url().'?nach=sek-klasse&auswahl='.$this->class->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_close', false)->where('grouping', 'klasse')->where('groupings', ['klasse'])->where('selected.parts', [1]));
        $this->assertCount(1, self::names((string) $this->load($this->class->id)->assertOk()->getContent()));
        $this->assertSame(1, DB::table('security_events')->where('action', 'signed_decisions.exported')->count());

        $this->postJson($this->url(), ['nach' => 'sek-klasse', 'auswahl' => SignedDecisions::WITHOUT, 'stand' => str_repeat('a', 64), 'teil' => 1])->assertStatus(422);
        foreach (['/unterschrift/signiert-formular.pdf', '/unterschrift/signiert-b.pdf', '/entscheid-a.pdf'] as $single) {
            $this->get('/verwaltung/kinder/'.$child->id.$single)->assertForbidden();
        }
        foreach (['einteilung.csv', 'cmi-import.csv', 'escola-import.csv'] as $export) {
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/'.$export)->assertForbidden();
        }
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->postJson($this->url(), [])->assertStatus(423);
    }

    public function test_download_nur_mit_frischem_zweitem_faktor(): void
    {
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->get($this->url())->assertOk();
        $this->postJson($this->url(), [])->assertStatus(423);
    }

    /** #1012, Auflage 2523: Blätter mit geschützten Kontaktangaben nur für Administration und Sekretariat */
    public function test_geschuetzte_kontaktangaben_nicht_im_export_der_schulleitung(): void
    {
        $open = $this->child('Muster');
        $this->signed($open);
        $protected = $this->child('Schutz');
        $this->signed($protected);
        $this->scan($this->child('Scan'), 'formular');
        TransitionStudent::query()->where('family_name', '!=', 'Muster')->update(['contact_protected_at' => now()]);
        $this->signIn('school_head');
        $states = array_column($this->selected($this->class->id)['children'], 'state', 'name');
        $this->assertSame(SignedDecisions::LABELS['protected'], $states['Schutz Lena']);
        $this->assertSame(SignedDecisions::LABELS['protected'], $states['Scan Lena']);
        $names = self::names((string) $this->load($this->class->id)->assertOk()->getContent());
        $this->assertCount(1, $names);
        $this->assertStringContainsString('Muster', $names[0]);

        foreach (['secretariat', 'admin'] as $role) {
            $this->signIn($role);
            $this->assertCount(3, self::names((string) $this->load($this->class->id)->assertOk()->getContent()), $role);
        }
        // Scan mit möglicher AHV-Nummer: nicht «einzeln laden», denn auch einzeln bleibt er der Schulleitung verschlossen
        PaperScan::query()->toBase()->update(['may_show_social_security_number' => true]);
        $this->signIn('school_head');
        $states = array_column($this->selected($this->class->id)['children'], 'state', 'name');
        $this->assertSame(SignedDecisions::LABELS['protected'], $states['Scan Lena']);
    }
}
