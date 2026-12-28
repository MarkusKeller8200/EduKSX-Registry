<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ParentConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Export der eingeteilten Lernenden als CSV (#116, Plan P4, Auflagen 274–276): nur mit Recht und frischem zweitem
 * Faktor, nur eintretende Kinder mit massgebender Abteilung, feste Spalten, Schutz vor Formeln, protokolliert. Nur
 * erfundene Daten.
 */
final class PlacementExportTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const HEADER = 'Escola-ID;Nachname;Vorname;Geburtsdatum;Abteilung;Primarschule;"Klasse Primar";"Schulhaus Sek";"Klasse Sek"';

    private const REMARK = 'ERFUNDENE-BEMERKUNG-NICHT-EXPORTIEREN';

    private TransitionStudent $appeal;

    private TransitionStudent $gone;

    private TransitionStudent $formula;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027])->save();

        // Bärtschi: ZE1 einverstanden, Abteilung B, bestätigte Escola-Zuordnung, AHV-Nummer (darf nicht in den Export)
        $this->placed($this->student, 'B');
        $this->student->forceFill(['escola_student_id' => 650, 'escola_link_confirmed_at' => now()])->save();
        // Testerin: Abteilung A, ohne Zuordnung
        $second = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->placed($second, 'A');
        // Fremdklasse: kein abgeschlossenes Formular → ohne massgebende Abteilung
        // Rekurs geändert → Abteilung C (Quelle darf nicht in den Export)
        $this->appeal = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Rekurs', 'given_name' => 'Rea', 'born_on' => '2015-01-02']);
        $this->placed($this->appeal, 'B', ParentConsent::Disagreed->value);
        PlacementDecision::factory()->create(['transition_student_id' => $this->appeal->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B'])
            ->forceFill(['decided_on' => '2027-05-01', 'appeal_filed_on' => '2027-05-10', 'appeal_decided_on' => '2027-06-01', 'appeal_outcome' => 'changed', 'appeal_division' => 'C'])->save();
        // nicht eintretend (mit Zuteilung)
        $this->gone = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Weggezogen', 'given_name' => 'Wim']);
        $this->placed($this->gone, 'A');
        $this->gone->forceFill(['not_entering_at' => now()])->save();
        // Formel im Namen (CSV-Injection)
        $this->formula = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => '=HYPERLINK("http://boese.example")', 'given_name' => "Zeile\nUmbruch", 'born_on' => '2015-07-08']);
        $this->placed($this->formula, 'A');
        // andere Einschulung
        $otherRound = TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $otherRound->id, 'name' => '6z']);
        $this->placed(TransitionStudent::factory()->create(['transition_class_id' => $otherClass->id, 'family_name' => 'Andere', 'given_name' => 'Runde']), 'A');
    }

    private function placed(TransitionStudent $student, string $division, string $consent = 'agreed'): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'special_needs_completed_at' => now()->subDays(11)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $division,
            'parent_consent' => $consent, 'conversation_remark' => self::REMARK,
        ]);
    }

    private function url(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/export/einteilung.csv';
    }

    /**
     * Inhalt ohne die erste Spalte Registry-ID (#142); prüft, dass jede Zeile mit einer UUID beginnt.
     *
     * @param  TestResponse<Response>  $response
     */
    private function content(TestResponse $response): string
    {
        $content = (string) $response->streamedContent();
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $this->assertStringStartsWith('Registry-ID;', $lines[0]);
        $lines[0] = substr($lines[0], strlen('Registry-ID;'));
        foreach (array_slice($lines, 1, null, true) as $i => $line) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12};/', $line);
            $lines[$i] = substr($line, 37);
        }

        return substr($content, 0, 3).implode("\n", $lines)."\n";
    }

    public function test_registry_id_als_erste_spalte(): void
    {
        $this->signIn('admin');
        $content = (string) $this->get($this->url())->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFRegistry-ID;Escola-ID;", $content);
        $this->assertStringContainsString("\n".$this->student->id.';650;Bärtschi;', $content);
    }

    public function test_nur_mit_beiden_rechten_und_frischem_zweitem_faktor(): void
    {
        $this->get($this->url())->assertRedirect('/anmelden');
        // school_head liest die Zuteilung, hat aber kein Exportrecht; andere Rollen haben keines der beiden
        foreach (['reader', 'editor', 'school_head', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->url())->assertForbidden();
            $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertForbidden();
        }
        // admin ohne placement_decisions.read_sensitive
        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, ['placement_decisions.read_sensitive']))]);
        $this->signIn('admin');
        $this->get($this->url())->assertForbidden();
        config(['eduksx.access.roles.admin' => $roles]);

        $this->signIn('admin');
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('export', ['exportable' => 4, 'not_entering' => 1, 'without_placement' => 1, 'without_house' => 4, 'without_class' => 4, 'without_teacher' => 0]));
        $this->travel(11)->minutes();
        $this->get($this->url())->assertRedirect('/admin/bestaetigen');
        $this->assertSame([], DB::table('security_events')->where('action', 'transition_students.exported')->pluck('id')->all());
    }

    public function test_inhalt_spalten_und_reihenfolge(): void
    {
        $this->signIn('admin');
        $response = $this->get($this->url())->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('einteilung-sj-27-28.csv');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('Bärtschi', (string) $response->headers->get('Content-Disposition'));
        $content = $this->content($response);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $school = $this->class->school->name;

        // Abteilung, dann Nachname, Vorname; Escola-ID nur mit bestätigter Zuordnung; Schulhaus und Klasse Sek leer
        $this->assertSame([
            self::HEADER,
            ';"\'=HYPERLINK(""http://boese.example"")";"Zeile Umbruch";2015-07-08;A;"'.$school.'";6a;;',
            ';Testerin;Léa;'.TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail()->born_on->format('Y-m-d').';A;"'.$school.'";6a;;',
            '650;Bärtschi;Zoë;2015-03-12;B;"'.$school.'";6a;;',
            ';Rekurs;Rea;2015-01-02;C;"'.$school.'";6a;;',
        ], $lines);

        // keine Merkwerte: AHV-Nummer, Bemerkungen, Quelle der Zuteilung, nicht eintretend, andere Einschulung
        foreach ([(string) $this->student->social_security_number, self::REMARK, 'Rekursentscheid', 'Schulpflege', 'Weggezogen', 'Andere', 'Fremdklasse'] as $marker) {
            $this->assertNotSame('', $marker);
            $this->assertStringNotContainsString($marker, $content);
        }
    }

    public function test_schulhaus_und_klasse_sek_aus_der_einteilung(): void
    {
        // #31, K6, Auflage 533: Schulhaus und Klasse Sek gefüllt, nicht eingeteilte Kinder leer, keine Abteilung der Klasse
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $class = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $house->id, 'name' => '1d', 'division' => 'B']);
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung', [
            'versions' => [$this->student->id => null], 'house_id' => $house->id, 'class_id' => $class->id,
        ])->assertSessionHasNoErrors();
        $testerin = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung', [
            'versions' => [$testerin->id => null], 'house_id' => $house->id, 'class_id' => null,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, SecondaryClassAssignment::query()->count());

        $lines = explode("\n", rtrim(substr($this->content($this->get($this->url())->assertOk()), 3), "\n"));
        $school = $this->class->school->name;
        $this->assertContains('650;Bärtschi;Zoë;2015-03-12;B;"'.$school.'";6a;"Schulhaus Ahorn";1d', $lines);
        $this->assertContains(';Testerin;Léa;'.$testerin->born_on->format('Y-m-d').';A;"'.$school.'";6a;"Schulhaus Ahorn";', $lines);
        $this->assertContains(';Rekurs;Rea;2015-01-02;C;"'.$school.'";6a;;', $lines);
    }

    public function test_download_wird_protokolliert(): void
    {
        $admin = $this->signIn('admin');
        $this->get($this->url())->assertOk();

        $read = DB::table('security_events')->where('action', 'placement_decisions.read')->get();
        $this->assertCount(1, $read);
        $details = (array) json_decode((string) $read[0]->details, true);
        $this->assertSame('export', $details['context']);
        $this->assertSame(4, $details['count']);
        $this->assertSame($this->round->id, $details['round_id']);
        $this->assertSame($admin->id, $read[0]->actor_id);

        $exported = DB::table('security_events')->where('action', 'transition_students.exported')->get();
        $this->assertCount(1, $exported);
        $this->assertSame(['round_id' => $this->round->id, 'count' => 4], json_decode((string) $exported[0]->details, true));
        $this->assertStringNotContainsString('Bärtschi', (string) $exported[0]->details);
    }

    public function test_formel_injection_ueber_namen_im_exportinhalt(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2030]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'name' => '6f']);
        $this->placed(TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => ' =1+1', 'given_name' => "\n@SUMME(A1)", 'born_on' => '2016-01-02']), 'A');
        $this->placed(TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Kurz-Lang', 'given_name' => "+41\r\n-2", 'born_on' => '2016-02-03']), 'B');
        $this->signIn('admin');
        $content = $this->content($this->get('/verwaltung/einschulungen/'.$round->id.'/export/einteilung.csv')->assertOk());
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $school = $class->school->name;

        $this->assertSame([
            self::HEADER,
            ";\"' =1+1\";\"' @SUMME(A1)\";2016-01-02;A;\"{$school}\";6f;;",
            ";Kurz-Lang;\"'+41 -2\";2016-02-03;B;\"{$school}\";6f;;",
        ], $lines);
    }

    public function test_ohne_eingeteilte_kinder_leere_datei_und_kein_knopf(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2029]);
        $this->signIn('admin');
        $this->get('/verwaltung/abschluss?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('export', ['exportable' => 0, 'not_entering' => 0, 'without_placement' => 0, 'without_house' => 0, 'without_class' => 0, 'without_teacher' => 0]));
        $content = $this->content($this->get('/verwaltung/einschulungen/'.$round->id.'/export/einteilung.csv')->assertOk());
        $this->assertSame("\xEF\xBB\xBF".self::HEADER."\n", $content);
    }

    public function test_keine_zuteilungswuensche_im_export(): void
    {
        // Wünsche mit Auswahl und bisheriger Freitext (#204, Auflagen 640–645): nie im Export (Spalten fest)
        $house = SecondarySchoolHouse::factory()->create(['name' => 'ERFUNDENES-WUNSCHSCHULHAUS']);
        $classmate = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        foreach ([
            ['kind' => 'school_house', 'secondary_school_house_id' => $house->id],
            ['kind' => 'not_with_student', 'target_student_id' => $classmate->id],
            ['kind' => 'with_teacher', 'teacher_name' => 'ERFUNDENE-WUNSCHLEHRPERSON'],
            ['kind' => 'companion', 'content' => 'ERFUNDENER-WUNSCHFREITEXT'],
        ] as $values) {
            (new PlacementWish)->forceFill($values + ['transition_student_id' => $this->student->id])->save();
        }

        $this->signIn('admin');
        $content = $this->content($this->get($this->url())->assertOk());
        $this->assertStringStartsWith(self::HEADER, substr($content, 3));
        foreach (['ERFUNDENES-WUNSCHSCHULHAUS', 'ERFUNDENE-WUNSCHLEHRPERSON', 'ERFUNDENER-WUNSCHFREITEXT', 'Wunsch', 'Nicht mit'] as $marker) {
            $this->assertStringNotContainsString($marker, $content);
        }
        $this->assertSame(5, substr_count(rtrim($content, "\n"), "\n") + 1);
    }
}
