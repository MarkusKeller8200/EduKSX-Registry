<?php

namespace Tests\Feature;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Import Paket I2 (#159 Teil B, Plan 3.4): Schulhaus, Klasse und KLP freiwillig, Pflicht je Kind Name, Vorname,
 * Geburtsdatum und eine erziehungsberechtigte Person; Abgleich mit dem Bestand der Gemeinde («!» bei ähnlichen
 * Namen), Kinder ohne Klasse, neue LP nur mit E-Mail. Alle Namen und Adressen sind erfunden.
 */
final class ImportAbgleichTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    private SendingSchool $school;

    private TransitionClass $class;

    private TransitionTeacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $this->school = SendingSchool::factory()->create(['sending_municipality_id' => $this->municipality->id, 'name' => 'Schulhaus Lindenhof']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->school->id, 'name' => '6a']);
        $this->teacher = TransitionTeacher::factory()->create([
            'transition_round_id' => $this->round->id, 'family_name' => 'Kälin', 'given_name' => 'Jürg', 'email' => 'k.kaelin@schule.example',
        ]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $this->teacher->id]);
        $this->signIn('secretariat');
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     */
    private function prepare(array $header, array $rows): ImportRun
    {
        $before = ImportRun::query()->pluck('id')->all();
        $lines = [implode(';', $header)];
        foreach ($rows as $row) {
            $lines[] = implode(';', $row);
        }
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', implode("\r\n", $lines)."\r\n"),
            'sending_municipality_id' => $this->municipality->id,
        ])->assertRedirect();
        $run = ImportRun::query()->whereNotIn('id', $before)->firstOrFail();
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    public function test_ohne_schulhaus_klasse_und_klp_kommt_das_kind_unter_ohne_klasse(): void
    {
        $run = $this->prepare(['Name', 'Vorname', 'Geburtsdatum', 'Name Mutter'], [
            ['Ohneklasse', 'Mia', '12.03.2015', 'Elternteil'],
            ['Ohneeltern', 'Ben', '12.03.2015', ''],
        ]);

        $rows = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->get();
        $this->assertNull($rows[0]->error_codes);
        $this->assertSame(['guardian.missing'], $rows[1]->error_codes);
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.valid', 1)
            ->where('summary.unassigned', 1)
            ->where('validRows.0.matches.class', 'none'));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $mia = TransitionStudent::query()->where('family_name', 'Ohneklasse')->firstOrFail();
        $this->assertNull($mia->transition_class_id);
        $this->assertSame($this->municipality->id, $mia->sending_municipality_id);
        $this->assertSame($this->round->id, $mia->transition_round_id);
        $this->assertFalse(TransitionStudent::query()->where('family_name', 'Ohneeltern')->exists());
        $run->refresh();
        $this->assertSame(1, $run->unassigned_count);
        $this->assertSame(1, $run->bista_incomplete_count);
    }

    public function test_gleiches_schulhaus_und_gleiche_klasse_werden_verknuepft(): void
    {
        $run = $this->prepare(['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP E-Mail', 'Name Mutter'], [
            ['schulhaus-lindenhof', '6 A', 'Bekannt', 'Lia', '12.03.2015', 'K.Kaelin@schule.example', 'Elternteil'],
        ]);
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('validRows.0.matches', ['school' => 'existing', 'class' => 'existing', 'teacher' => 'existing'])
            ->where('suggestions', []));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $this->assertSame(1, SendingSchool::query()->count());
        $this->assertSame(1, TransitionClass::query()->count());
        $this->assertSame(1, TransitionTeacher::query()->count());
        $this->assertSame($this->class->id, TransitionStudent::query()->where('family_name', 'Bekannt')->value('transition_class_id'));
    }

    public function test_aehnliches_schulhaus_nur_nach_bestaetigung_verknuepft(): void
    {
        $header = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'Name Mutter'];
        $run = $this->prepare($header, [['Lindenhof', '6a', 'Aehnlich', 'Noa', '12.03.2015', 'Elternteil']]);

        $row = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail();
        $this->assertSame('similar', $row->matches['school']['kind'] ?? null);
        $this->assertContains('school.similar', $row->warning_codes ?? []);
        $token = (string) ($row->matches['school']['token'] ?? '');
        // nur Art und IDs im Zwischenstand, keine Namen
        $this->assertStringNotContainsString('lindenhof', strtolower((string) json_encode($row->matches)));
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('suggestions.0.token', $token)
            ->where('suggestions.0.type', 'school')
            ->where('suggestions.0.value', 'Lindenhof')
            ->where('suggestions.0.suggestion', 'Schulhaus Lindenhof')
            // die Klasse gibt es dort schon: Nach dem Bestätigen zählt die Vorschau sie nicht als neu (#951)
            ->where('validRows.0.class_known_with', $token));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen', ['accept_suggestions' => [$token]])->assertRedirect();
        $this->assertSame(1, SendingSchool::query()->count());
        $this->assertSame($this->class->id, TransitionStudent::query()->where('family_name', 'Aehnlich')->value('transition_class_id'));

        // gibt es die Klasse dort nicht, entsteht sie auch nach dem Bestätigen neu
        $other = $this->prepare($header, [['Lindenhof', '6z', 'Drittes', 'Mio', '12.03.2015', 'Elternteil']]);
        $this->get('/verwaltung/importe/'.$other->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page->where('validRows.0.class_known_with', null));

        // ohne Bestätigung: neues Schulhaus mit neuer Klasse
        $second = $this->prepare($header, [['Lindenhof', '6a', 'Zweites', 'Ela', '12.03.2015', 'Elternteil']]);
        $this->post('/verwaltung/importe/'.$second->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(2, SendingSchool::query()->count());
        $this->assertNotSame($this->class->id, TransitionStudent::query()->where('family_name', 'Zweites')->value('transition_class_id'));
    }

    public function test_klasse_ohne_schulhaus_nur_bei_eindeutigem_treffer(): void
    {
        $run = $this->prepare(['Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'Name Mutter'], [
            ['6a', 'Eindeutig', 'Lou', '12.03.2015', 'Elternteil'],
            ['6z', 'Unbekannt', 'Kai', '12.03.2015', 'Elternteil'],
        ]);
        $rows = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->get();
        $this->assertSame('existing', $rows[0]->matches['class']['kind'] ?? null);
        $this->assertContains('class.no_school', $rows[1]->warning_codes ?? []);

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame($this->class->id, TransitionStudent::query()->where('family_name', 'Eindeutig')->value('transition_class_id'));
        $this->assertNull(TransitionStudent::query()->where('family_name', 'Unbekannt')->value('transition_class_id'));
        $this->assertSame(1, TransitionClass::query()->count());
    }

    public function test_klp_nach_name_der_gemeinde_neu_nur_mit_e_mail(): void
    {
        $header = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP Name', 'KLP Vorname', 'KLP E-Mail', 'Name Mutter'];
        $run = $this->prepare($header, [
            // gleicher Name wie die LP der Gemeinde: verknüpft
            ['Schulhaus Lindenhof', '6b', 'Kind', 'Eins', '12.03.2015', 'Kälin', 'Jürg', '', 'Elternteil'],
            // unbekannter Name ohne E-Mail: keine neue LP
            ['Schulhaus Lindenhof', '6c', 'Kind', 'Zwei', '12.03.2015', 'Unbekannt', 'Erfunden', '', 'Elternteil'],
            // neue LP mit E-Mail, aber ohne Klasse: an die Gemeinde gebunden (Entscheid 4)
            ['', '', 'Kind', 'Drei', '12.03.2015', 'Neu', 'Lehrerin', 'l.neu@schule.example', 'Elternteil'],
        ]);
        $rows = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->get();
        $this->assertSame(['kind' => 'existing', 'id' => $this->teacher->id], $rows[0]->matches['teacher'] ?? null);
        $this->assertContains('teacher.not_found', $rows[1]->warning_codes ?? []);
        $this->assertSame('new', $rows[2]->matches['teacher']['kind'] ?? null);

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $class6b = TransitionClass::query()->where('name', '6b')->firstOrFail();
        $this->assertSame([$this->teacher->id], $class6b->teachers->pluck('id')->all());
        $this->assertSame([], TransitionClass::query()->where('name', '6c')->firstOrFail()->teachers->pluck('id')->all());
        $this->assertFalse(TransitionTeacher::query()->where('family_name', 'Unbekannt')->exists());
        $new = TransitionTeacher::query()->where('email_normalized', 'l.neu@schule.example')->firstOrFail();
        $this->assertSame($this->municipality->id, $new->sending_municipality_id);
        $this->assertSame(0, TransitionClassTeacher::query()->where('transition_teacher_id', $new->id)->count());
        // bestehende LP ohne Gemeinde wird an die Gemeinde gebunden
        $this->assertSame($this->municipality->id, $this->teacher->refresh()->sending_municipality_id);
    }

    public function test_dublette_auch_ohne_klasse(): void
    {
        TransitionStudent::factory()->create([
            'transition_class_id' => $this->class->id, 'family_name' => 'Vorhanden', 'given_name' => 'Ida', 'born_on' => '2015-03-12',
        ]);
        $run = $this->prepare(['Name', 'Vorname', 'Geburtsdatum', 'Name Mutter'], [['Vorhanden', 'Ida', '12.03.2015', 'Elternteil']]);

        $row = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail();
        $this->assertSame('existing', $row->duplicate_kind);
        // fehlende Klasse in der Datei ist keine Abweichung
        $this->assertNull($row->difference_codes);
    }
}
