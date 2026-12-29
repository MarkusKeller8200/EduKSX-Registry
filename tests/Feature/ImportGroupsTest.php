<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportGroups;
use App\Transition\ImportStatus;
use EduKSX\Core\Access\AccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Import je Feldgruppe mit eigenem Schreibrecht (DB-Standard B2b RS8, #322, Auflagen 1420, 1424). Erfundene Angaben. */
final class ImportGroupsTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    private const HEADER = ['Name', 'Vorname', 'Geburtsdatum', 'Name Vater', 'Strasse', 'Erstsprache', 'Umgangssprache', 'Nationalität', 'Heimatort', 'Herkunftsland', 'AHV-Nummer', 'Escola-ID', 'Sprache', 'Mitteilung', 'Aufenthaltsbewilligung', 'Allergien'];

    private const CHILD = ['Beispiel', 'Noah', '01.07.2015', 'Elternteil', 'Musterweg 1', 'Portugiesisch', 'MERK-UMGANG', 'Portugal', 'MERK-HEIMAT', 'MERK-LAND', '756.0000.0000.02', '756.0000.0000.02', 'MERK-UNKLAR', 'MERK-FREI', 'MERK-AUFENTHALT', 'MERK-ALLERGIE'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
    }

    private function upload(): ImportRun
    {
        $content = implode(';', self::HEADER)."\n".implode(';', self::CHILD)."\n";
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $content), 'new_municipality_name' => 'Primarschule Beispielhausen',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return ImportRun::query()->orderByDesc('id')->firstOrFail();
    }

    private function map(ImportRun $run): void
    {
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
    }

    private function stored(ImportRun $run): string
    {
        return (string) json_encode($run->rows()->get()->pluck('values'), JSON_UNESCAPED_UNICODE);
    }

    public function test_ohne_schreibrecht_wird_die_gruppe_vor_dem_speichern_verworfen(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'import_column_map' => ['nationality_code' => 'Staat', 'locality' => 'Ortschaft']]);
        $this->signIn('editor');
        $run = $this->upload();

        $this->assertSame(['Name', 'Vorname', 'Geburtsdatum', 'Name Vater', 'Strasse', 'Escola-ID'], $run->source_columns);
        $this->assertSame(['languages', 'origins', 'social_security_number', 'special_details'], $run->denied_groups);
        foreach (['MERK', 'Portug', '756.'] as $value) {
            $this->assertStringNotContainsString($value, $this->stored($run));
        }
        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('run.denied_groups', ['Sprache', 'Herkunft', 'AHV-Nummer', 'Besondere Angaben'])
            ->where('droppedColumns', ['Erstsprache', 'Umgangssprache', 'Nationalität', 'Heimatort', 'Herkunftsland', 'AHV-Nummer', 'Sprache', 'Mitteilung', 'Aufenthaltsbewilligung', 'Allergien']));
        $this->map($run);
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page->where('run.denied_groups', ['Sprache', 'Herkunft', 'AHV-Nummer', 'Besondere Angaben']));
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $student = TransitionStudent::query()->firstOrFail();
        $this->assertSame(['Musterweg 1', null, null, null], [$student->street_address, $student->nationality_code, $student->first_language_code, $student->social_security_number]);
        $this->assertSame(0, TransitionStudentDetail::query()->count());
        // die gemerkte Zuordnung der Gemeinde bleibt für die abgewiesene Gruppe stehen
        $this->assertSame('Staat', $municipality->refresh()->import_column_map['nationality_code'] ?? null);
        $context = $this->applied();
        $this->assertSame([[], ['languages', 'origins', 'social_security_number', 'special_details'], 1], [$context['written_groups'], $context['denied_groups'], $context['students']]);
    }

    public function test_mit_schreibrecht_wird_alles_ausser_dem_aufenthalt_uebernommen(): void
    {
        $this->signIn('secretariat');
        $run = $this->upload();
        $this->assertNull($run->denied_groups);
        $this->assertStringNotContainsString('MERK-AUFENTHALT', $this->stored($run));
        $this->assertStringContainsString('MERK-ALLERGIE', $this->stored($run));
        $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect();

        // Escola-ID mit AHV-Nummer lehnt der Import ohnehin ab: hier ohne diese Spalte
        $content = implode(';', [...array_slice(self::HEADER, 0, 11), 'Allergien'])."\n".implode(';', [...array_slice(self::CHILD, 0, 11), 'MERK-ALLERGIE'])."\n";
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content), 'new_municipality_name' => 'Primarschule Beispielhausen']);
        $run = ImportRun::query()->where('status', ImportStatus::Mapping)->firstOrFail();
        $this->map($run);
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $student = TransitionStudent::query()->firstOrFail();
        $this->assertSame(['PT', 'pt'], [$student->nationality_code, $student->first_language_code]);
        $this->assertNotNull($student->social_security_number);
        $context = $this->applied();
        $this->assertSame([['languages', 'origins', 'social_security_number', 'special_details'], []], [$context['written_groups'], $context['denied_groups']]);
        $this->assertStringNotContainsString('MERK', (string) json_encode(DB::table('security_events')->get()));
    }

    /** Die AHV-Nummer liest und schreibt nur das Sekretariat (U15); besondere Angaben importiert auch die Administration, ohne sie zu sehen (1432). */
    public function test_administration_ohne_ahv_nummer_mit_besonderen_angaben(): void
    {
        $this->signIn('admin');
        $run = $this->upload();
        $this->assertSame(['social_security_number'], $run->denied_groups);
        $this->assertStringNotContainsString('756.', $this->stored($run));
        $this->assertStringContainsString('MERK-ALLERGIE', $this->stored($run));
        $this->assertStringContainsString('Portugal', $this->stored($run));

        $this->assertStringNotContainsString('MERK-ALLERGIE', (string) $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertOk()->getContent());
        $this->map($run);
        foreach (['vorschau', 'fehler.csv'] as $page) {
            $response = $this->get('/verwaltung/importe/'.$run->id.'/'.$page)->assertOk();
            $this->assertStringNotContainsString('MERK-ALLERGIE', $page === 'vorschau' ? (string) $response->getContent() : $response->getContent());
        }
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame('MERK-ALLERGIE', TransitionStudentDetail::query()->sole()->special['allergies'] ?? null);
        $student = TransitionStudent::query()->sole();
        $this->assertStringNotContainsString('MERK-ALLERGIE', (string) $this->get(route('verwaltung.kinder.show', $student))->assertOk()->getContent());
        $this->assertStringNotContainsString('MERK', (string) json_encode(DB::table('security_events')->get()));
        $this->assertSame(['languages', 'origins', 'special_details'], $this->applied()['written_groups']);
    }

    /** 1432: Die Vorschau verrät der Administration je Kind nichts über besondere Angaben. */
    public function test_vorschau_ohne_hinweise_zu_besonderen_angaben(): void
    {
        $content = "Name;Vorname;Geburtsdatum;Name Vater;ISR;Medikamente\nBeispiel;Noah;01.07.2015;Elternteil;Setting im Haus;".str_repeat('x', 600)."\n"
            ."Muster;Lea;02.07.2015;Elternteil;Nein;\n";
        foreach (['admin' => true, 'secretariat' => false] as $role => $hidden) {
            $this->signIn($role);
            $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content), 'new_municipality_name' => 'Primarschule Beispielhausen '.$role])
                ->assertSessionHasNoErrors();
            $run = ImportRun::query()->where('status', ImportStatus::Mapping)->firstOrFail();
            $this->map($run);
            $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
                ->where('hiddenWarnings', $hidden)
                ->where('summary.warnings', $hidden ? 0 : 1)
                ->has('validRows', 2)
                ->has('validRows.0.warnings', $hidden ? 0 : 2));
            $this->assertCount(2, $run->rows()->orderBy('line_number')->firstOrFail()->warning_codes ?? []);
            $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect();
        }
    }

    /** 1432: Eine Spalte mit besonderen Angaben geht ohne Leserecht in kein sichtbares Feld. */
    public function test_besondere_angaben_nicht_als_anderes_feld(): void
    {
        $this->signIn('admin');
        $run = $this->upload();
        $column = array_search('Allergien', $run->source_columns, true);
        $map = ['allergies' => null, 'class' => $column] + ImportFields::suggest($run->source_columns, null);
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => $map, 'confirmed' => ImportFields::keys()])->assertSessionHasErrors('map.class');
        $this->assertSame(ImportStatus::Mapping, $run->refresh()->status);

        // auch nach dem gemerkten Spaltennamen der Gemeinde
        $this->assertSame([1], ImportGroups::specialColumns(['Name', 'Besonderes X'], ['allergies' => 'Besonderes X']));
        $this->assertSame([], ImportGroups::specialColumns(['Name', 'Vorname', 'Klasse', 'Schulhaus', 'Geburtsdatum', 'Strasse', 'Ort'], null));
    }

    public function test_lauf_mit_mehr_rechten_fuehrt_niemand_mit_weniger_weiter(): void
    {
        $this->signIn('secretariat');
        $run = $this->upload();
        $this->signIn('editor');
        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertForbidden();
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => []])->assertForbidden();
        $run->forceFill(['status' => ImportStatus::Preview])->save();
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertForbidden();
        $this->get('/verwaltung/importe/'.$run->id.'/fehler.csv')->assertForbidden();
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertForbidden();
        $this->assertSame(0, TransitionStudent::query()->count());
        // verwerfen löscht nur
        $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect();
        $this->assertSame(0, $run->rows()->count());
    }

    /** Ein Lauf von vor dem Schreibrecht für besondere Angaben (1432) kann solche enthalten. */
    public function test_frueherer_lauf_mit_besonderen_angaben_bleibt_gesperrt(): void
    {
        $this->signIn('editor');
        $run = $this->upload();
        $run->forceFill(['denied_groups' => ['languages', 'origins', 'social_security_number']])->save();
        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertForbidden();
        $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect();
        $this->assertSame(0, $run->rows()->count());
    }

    /** Ein neues Feld mit besonderen Angaben gehört in die Gruppe. */
    public function test_jede_besondere_angabe_hat_das_schreibrecht(): void
    {
        $special = array_keys(array_filter(ImportFields::all(), fn (array $field): bool => $field['group'] === 'special'));
        $this->assertNotSame([], $special);
        $this->assertEqualsCanonicalizing($special, ImportGroups::fields(['special_details']));
    }

    /** Auflage 1428: Eine falsche gemerkte Zuordnung öffnet keine abgewiesene Spalte. */
    public function test_profil_der_gemeinde_umgeht_die_sperre_nicht(): void
    {
        SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen', 'import_column_map' => ['locality' => 'Nationalität', 'country' => 'Sprache', 'colloquial_language' => 'Mitteilung', 'phone' => 'Umgangssprache']]);
        $this->signIn('editor');
        $run = $this->upload();
        $this->assertSame(['Name', 'Vorname', 'Geburtsdatum', 'Name Vater', 'Strasse', 'Escola-ID'], $run->source_columns);
        $this->assertStringNotContainsString('MERK', $this->stored($run));
        $this->assertStringNotContainsString('Portug', $this->stored($run));
    }

    public function test_abgewiesene_felder_sind_kein_ziel_der_zuordnung(): void
    {
        $this->signIn('editor');
        $run = $this->upload();
        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('fields', fn ($fields): bool => array_intersect(array_column($fields->all(), 'key'), ['nationality_code', 'first_language_code', 'social_security_number', 'residence_permit', 'allergies', 'isr']) === []));
        $map = ImportFields::suggest($run->source_columns, null);
        $map = ['nationality_code' => $map['street_address'], 'street_address' => null] + $map;
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => $map, 'confirmed' => ImportFields::keys()])->assertSessionHasErrors('map.nationality_code');
        $this->assertSame(ImportStatus::Mapping, $run->refresh()->status);
    }

    /** Auflage 1429: Ohne Kopfzeile gälte das erste Kind als Spaltenname. */
    public function test_datei_ohne_kopfzeile_hinterlaesst_nichts(): void
    {
        $content = implode(';', self::CHILD)."\n".implode(';', self::CHILD)."\n";
        $send = fn () => $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content), 'new_municipality_name' => 'Primarschule Beispielhausen']);
        $this->signIn('editor');
        $send()->assertSessionHasErrors('file');
        $this->assertSame(0, ImportRun::query()->count());
        // mit allen Rechten bleibt nie eine AHV-Nummer als Spaltenname stehen
        $this->signIn('secretariat');
        $send();
        $this->assertStringNotContainsString('756.', (string) json_encode(DB::table('import_runs')->get()));
    }

    public function test_ahv_nummer_in_anderer_spalte_wird_geleert(): void
    {
        $this->signIn('admin');
        foreach (['756.0000.0000.02', "756\u{00A0}0000\u{00A0}0000\u{00A0}02", '756 - 0000 - 0000 - 02', '7560000000002', 'siehe 756.0000.0000.02'] as $number) {
            $content = "Name;Vorname;Geburtsdatum;Name Vater;Strasse\nBeispiel;Noah;01.07.2015;Elternteil;".$number."\n";
            $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', ['file' => UploadedFile::fake()->createWithContent('liste.csv', $content), 'new_municipality_name' => 'Primarschule Beispielhausen'])->assertSessionHasNoErrors();
            $this->assertSame('', ImportRun::query()->orderByDesc('id')->firstOrFail()->rows()->firstOrFail()->values[4], $number);
        }
    }

    /** Auflage 1430: ohne Eintrag keine Übernahme. */
    public function test_uebernahme_und_eintrag_gemeinsam_oder_gar_nicht(): void
    {
        $this->signIn('admin');
        $run = $this->upload();
        $this->map($run);
        Schema::rename('security_events', 'security_events_weg');
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertServerError();
        Schema::rename('security_events_weg', 'security_events');
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertSame(ImportStatus::Preview, $run->refresh()->status);
    }

    public function test_entzogenes_recht_vor_dem_uebernehmen_und_lauf_der_primarverwaltung(): void
    {
        $user = $this->signIn('secretariat');
        $run = $this->upload();
        $this->map($run);
        $user->forceFill(['role' => 'editor'])->save();
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertForbidden();
        $this->assertSame(0, TransitionStudent::query()->count());

        // Lauf der Primarverwaltung: ohne abgewiesene Gruppen, für «Bearbeiten» darum gesperrt
        $primary = ImportRun::factory()->create(['status' => ImportStatus::Mapping, 'source_columns' => self::HEADER]);
        $this->get('/verwaltung/importe/'.$primary->id.'/zuordnung')->assertForbidden();
    }

    public function test_neues_rollenmodell_je_gruppe_ein_eintrag_und_ohne_protokoll_keine_uebernahme(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.clerk'));
        $this->assertCount(4, $this->upload()->denied_groups ?? []);

        $this->login($this->account('administration.pupils_head'));
        $run = $this->upload();
        $this->assertSame(['social_security_number'], $run->denied_groups);
        $this->map($run);
        AccessAudit::using(function (mixed ...$arguments): void {
            if (str_contains((string) json_encode($arguments), 'write_protected')) {
                throw new \RuntimeException('nicht schreibbar');
            }
        });
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertServiceUnavailable();
        $this->assertSame(0, TransitionStudent::query()->count());
        AccessAudit::toSecurityLog();
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(1, TransitionStudent::query()->count());
        $written = array_values(array_filter($this->entries(), fn (array $entry): bool => str_ends_with((string) $entry['ability'], '.write_protected')));
        $this->assertSame(['student_languages.write_protected', 'student_origins.write_protected'], array_column($written, 'ability'));
        $this->assertSame([[$run->id], [$run->id]], array_column($written, 'records'));
        $this->assertCount(1, array_filter($this->entries(), fn (array $entry): bool => $entry['ability'] === 'transition_students.write_special_details'));
    }

    public function test_migration_loescht_gespeicherte_aufenthaltsbewilligungen(): void
    {
        $student = TransitionStudent::factory()->create();
        $only = TransitionStudent::factory()->create();
        $detail = TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'personal' => ['residence_permit' => 'MERK', 'call_name' => 'Zoe']]);
        $alone = TransitionStudentDetail::query()->create(['transition_student_id' => $only->id, 'personal' => ['residence_permit' => 'MERK']]);
        $mapping = ImportRun::factory()->create(['status' => ImportStatus::Mapping, 'source_columns' => ['Name', 'S_Aufenthaltsbewilligung']]);
        $raw = $mapping->rows()->create(['line_number' => 2, 'values' => ['Beispiel', 'MERK']]);
        $preview = ImportRun::factory()->create(['status' => ImportStatus::Preview, 'source_columns' => ['Name', 'S_Aufenthaltsbewilligung']]);
        $mapped = $preview->rows()->create(['line_number' => 2, 'values' => ['family_name' => 'Beispiel', 'residence_permit' => 'MERK']]);

        // vor #896 lag der Zwischenstand unter dem App-Schlüssel, so findet ihn die Migration
        foreach ([$raw, $mapped] as $row) {
            DB::table('import_rows')->where('id', $row->id)->update(['values' => Crypt::encryptString((string) json_encode($row->values))]);
        }
        $migration = require database_path('migrations/2026_12_23_000600_import_groups_without_residence_permit.php');
        $version = $detail->lock_version;
        Log::shouldReceive('info')->once()->with('Aufenthaltsbewilligung gelöscht (#322)', ['students' => 2, 'import_rows' => 2]);
        $migration->up();
        $this->assertSame($version + 1, $detail->refresh()->lock_version);
        $change = DB::table('data_changes')->where('subject_id', $detail->id)->orderByDesc('occurred_at')->pluck('changes')->all();
        $this->assertStringNotContainsString('MERK', (string) json_encode($change));
        $this->assertCount(2, $change);   // angelegt und bereinigt

        $this->assertSame(['call_name' => 'Zoe'], $detail->refresh()->personal);
        $this->assertNull($alone->refresh()->personal);
        $this->assertSame(['Beispiel', ''], $raw->refresh()->values);
        $this->assertSame(['family_name' => 'Beispiel'], $mapped->refresh()->values);
    }

    /** @return array<string, mixed> */
    private function applied(): array
    {
        $context = json_decode((string) DB::table('security_events')->where('action', 'imports.applied')->value('details'), true);
        $this->assertIsArray($context);

        return $context;
    }
}
