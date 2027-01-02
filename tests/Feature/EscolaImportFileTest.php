<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Support\RegistrySettings;
use App\Transition\Export\EscolaImportFile;
use App\Transition\RestoreHold;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Importdateien für CMI und Escola (#142, Auflagen 780–785): erst nach Abschluss der Klasseneinteilung, nur admin mit frischem zweitem
 * Faktor, mit der AHV-Nummer nur das Sekretariat (#1081), zwei feste Spaltenfolgen (Escola-Export 64, Vorlage Sek 102), alle Angaben inkl. K5 (Entscheid
 * Markus 11.12.2026), nie K4, Bemerkungen oder nicht eintretende Kinder; protokolliert. Nur erfundene Daten.
 */
final class EscolaImportFileTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    private const REMARK = 'ERFUNDENE-BEMERKUNG-NICHT-EXPORTIEREN';

    private TransitionStudent $gone;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027])->save();

        // Bärtschi: Abteilung B, bestätigte Escola-Zuordnung, AHV, alle Zusatzangaben, zwei Erziehungsberechtigte
        $this->placed($this->student, 'B');
        $this->student->forceFill(['platform_id' => '00000000-0000-4000-8000-000000000142', 'escola_student_id' => 650, 'escola_link_confirmed_at' => now(), 'nationality_code' => 'CH',
            'first_language_code' => 'de', 'street_address' => 'Erfundenweg 1', 'postal_code' => '9999', 'locality' => 'Erfundenstadt'])->save();
        TransitionStudentDetail::query()->create([
            'transition_student_id' => $this->student->id,
            'gender' => 'female',
            'isr' => 'no',
            'personal' => ['nationality_text' => 'Schweiz', 'call_name' => 'Zoe', 'emergency1_phone' => '000 000 00 01', 'emergency1_person' => 'Erfunden Gotte', 'moved_in_on' => '2020-08-01', 'residence_permit' => 'GEHEIM-AUFENTHALT', 'unbekannt' => 'GEHEIM-NICHT-EXPORTIEREN'],
            'schooling' => ['curriculum' => 'Lehrplan 21', 'division' => 'PRIMAR-ABTEILUNG'],
            'special' => ['religion' => 'erfunden-konfession', 'allergies' => 'Erfundene Allergie', 'medication' => 'Erfundenes Medikament', 'remarks' => 'Erfundene K5-Bemerkung', 'no_pork' => 'yes', 'complaints' => '=SUMME(A1)'],
        ]);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother',
            'last_name' => 'Bärtschi', 'first_name' => 'Anna', 'email' => 'anna@example.org', 'mobile_phone' => '000 000 00 02',
            'details' => ['street_address' => 'Erfundenweg 1', 'custody' => 'yes', 'born_on' => '1985-04-05']]);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father',
            'last_name' => 'Muster', 'first_name' => 'Beat', 'email' => 'beat@example.org', 'mobile_phone' => null, 'details' => null]);
        // Testerin: Abteilung A, ohne Zusatzangaben
        $this->placed(TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail(), 'A');
        // nicht eintretend
        $this->gone = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Weggezogen', 'given_name' => 'Wim']);
        $this->placed($this->gone, 'A');
        $this->gone->forceFill(['not_entering_at' => now()])->save();

        // Klasseneinteilung: Bärtschi in 1d, Testerin in 1a (anderes Schulhaus, alphabetisch zuerst)
        $this->signIn('admin');
        $ahorn = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $buche = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Buche']);
        $d = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $buche->id, 'name' => '1d', 'division' => 'B']);
        $a = SecondaryClass::factory()->create(['transition_round_id' => $this->round->id, 'secondary_school_house_id' => $ahorn->id, 'name' => '1a', 'division' => 'A']);
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung', [
            'versions' => [$this->student->id => null], 'house_id' => $buche->id, 'class_id' => $d->id,
        ])->assertSessionHasNoErrors();
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/klasseneinteilung', [
            'versions' => [TransitionStudent::query()->where('family_name', 'Testerin')->value('id') => null], 'house_id' => $ahorn->id, 'class_id' => $a->id,
        ])->assertSessionHasNoErrors();
        $this->round->forceFill(['placement_completed_at' => now()])->save();
        $this->giveHandoverConsent($this->student);
    }

    private function placed(TransitionStudent $student, string $division): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(10), 'special_needs_completed_at' => now()->subDays(11)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $division,
            'parent_consent' => 'agreed', 'conversation_remark' => self::REMARK,
        ]);
    }

    private function url(string $format): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/export/'.$format.'-import.csv';
    }

    private function numberUrl(string $format): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/export/'.$format.'-import-ahv.csv';
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, string>> Zeilen als Spalte → Wert
     */
    private function parse(TestResponse $response): array
    {
        $content = (string) $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = explode("\n", rtrim(substr($content, 3), "\n"));
        $header = str_getcsv(array_shift($lines), ';', '"', '');
        $rows = [];
        foreach ($lines as $line) {
            $cells = str_getcsv($line, ';', '"', '');
            $this->assertCount(count($header), $cells);
            $row = [];
            foreach ($header as $i => $column) {
                // leere Trennspalten der Vorlage mitzählen, aber nicht als Schlüssel
                if ($column !== '') {
                    $row[$column] = $cells[$i];
                } else {
                    $this->assertSame('', $cells[$i]);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** Unbestätigter Stand nach dem Zurückspielen einer Sicherung geht nicht hinaus (Auflage 1534). */
    public function test_keine_datei_waehrend_der_sperre(): void
    {
        $this->round->forceFill(['status' => 'open'])->save();
        $this->signIn('admin');
        $this->get($this->url('escola'))->assertOk();
        RestoreHold::hold();
        $this->get($this->url('escola'))->assertStatus(409);
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', null));
    }

    public function test_spaltenzahl_der_beiden_formate(): void
    {
        $this->assertCount(64, EscolaImportFile::ESCOLA_COLUMNS);
        $this->assertCount(102, EscolaImportFile::CMI_COLUMNS);
        // am Ende die Registry-ID, keine Plattform-ID (#142, Auflagen 852, 853)
        $this->assertCount(65, EscolaImportFile::columns('escola', true));
        $this->assertCount(103, EscolaImportFile::columns('cmi', true));
        // ohne das Recht fehlt genau die Spalte der AHV-Nummer (#1081)
        $this->assertSame(['AHV-Nummer'], array_values(array_diff(EscolaImportFile::columns('escola', true), EscolaImportFile::columns('escola'))));
        $this->assertCount(64, EscolaImportFile::columns('escola'));
        $this->assertSame(['S_Sozialversicherungsnummer'], array_values(array_diff(EscolaImportFile::columns('cmi', true), EscolaImportFile::columns('cmi'))));
        $this->assertCount(102, EscolaImportFile::columns('cmi'));
        $this->assertSame(['Registry-ID'], array_slice(EscolaImportFile::columns('escola'), -1));
        $this->assertSame(['Registry-ID'], array_slice(EscolaImportFile::columns('cmi'), -1));
        $this->assertSame(EscolaImportFile::ESCOLA_COLUMNS, array_slice(EscolaImportFile::columns('escola', true), 0, 64));
        $this->assertSame(EscolaImportFile::CMI_COLUMNS, array_slice(EscolaImportFile::columns('cmi', true), 0, 102));
        // Format B hat keine Abteilung (Auflage 783)
        $this->assertNotContains('Abteilung', EscolaImportFile::ESCOLA_COLUMNS);
    }

    public function test_nur_admin_mit_frischem_zweitem_faktor(): void
    {
        foreach (['reader', 'editor', 'school_head', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($this->url('escola'))->assertForbidden();
            $this->get($this->url('cmi'))->assertForbidden();
            $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertForbidden();
        }
        $this->signIn('admin');
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', ['available' => true]));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/anders-import.csv')->assertNotFound();
        // alter Schlüssel der CMI-Vorlage gibt es nicht mehr
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/export/vorlage-import.csv')->assertNotFound();
        $this->travel(11)->minutes();
        $this->get($this->url('cmi'))->assertRedirect('/admin/bestaetigen');
        $this->assertSame(0, DB::table('security_events')->where('action', 'transition_students.escola_file_exported')->count());
    }

    /** Auflagen 1347 und 1351: der Export allein genügt nicht, die Dateien enthalten Sprache und Herkunft. */
    #[TestWith(['student_languages.export_protected'])]
    #[TestWith(['student_origins.export_protected'])]
    public function test_ohne_eigenes_recht_keine_datei(string $missing): void
    {
        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, [$missing]))]);
        $this->signIn('admin');
        $this->get($this->url('escola'))->assertForbidden();
        $this->get($this->url('cmi'))->assertForbidden();
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', null));
    }

    /** Neues Rollenmodell (#322, Auflage 1354): jede Datei steht im Protokoll, ohne Protokoll gibt es keine. */
    public function test_neues_rollenmodell_dateien_nur_mit_protokoll(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.pupils_head'));
        $urls = [$this->url('escola'), $this->url('cmi'), '/verwaltung/einschulungen/'.$this->round->id.'/export/einteilung.csv'];
        foreach ($urls as $url) {
            DB::table('security_events')->delete();
            $this->get($url)->assertOk();
            $rights = array_column($this->entries(), 'ability');
            $this->assertContains('transition_students.export', $rights, $url);
            $this->assertSame(str_contains($url, '-import'), array_diff(['student_languages.export_protected', 'student_origins.export_protected'], $rights) === [], $url);
        }
        AccessAudit::using(function (): void {
            throw new \RuntimeException('nicht schreibbar');
        });
        try {
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
            }
        } finally {
            AccessAudit::using(null);
        }
    }

    public function test_erst_nach_abschluss_der_klasseneinteilung(): void
    {
        $this->round->forceFill(['placement_completed_at' => null])->save();
        $this->signIn('admin');
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('escola_file', ['available' => false]));
        $this->get($this->url('escola'))->assertStatus(409);
    }

    public function test_format_escola_inhalt(): void
    {
        $this->signIn('admin');
        $response = $this->get($this->url('escola'))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('escola-import-sj-27-28.csv');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $content = (string) $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".implode(';', array_slice(EscolaImportFile::ESCOLA_COLUMNS, 0, 4)), $content);
        $rows = $this->parse($response);

        // sortiert nach Sek-Schulhaus: Ahorn (Testerin) vor Buche (Bärtschi); nicht eintretend fehlt
        $this->assertSame(['Testerin', 'Bärtschi'], array_column($rows, 'Name'));
        $z = $rows[1];
        $this->assertSame('650', $z['ID']);
        $this->assertSame('650', $z['Escola-ID']);
        $this->assertSame('Zoë', $z['Vorname']);
        $this->assertSame('weiblich', $z['Geschlecht']);
        $this->assertSame('12.03.2015', $z['Geburtstag']);
        $this->assertSame('Schweiz', $z['Nationalität']);
        $this->assertSame('de', $z['Erstsprache']);
        $this->assertArrayNotHasKey('AHV-Nummer', $z);
        $this->assertStringNotContainsString((string) $this->student->social_security_number, $content);
        $this->assertSame('1d', $z['Klasse']);
        $this->assertSame($this->class->school->name, $z['Schulort Vorjahr']);
        $this->assertSame('erfunden-konfession', $z['Konfession']);
        $this->assertSame('Erfundene Allergie', $z['Allergien allgemein']);
        $this->assertSame('Ja', $z['Schweinefleisch-Verzicht']);
        $this->assertSame('Nein', $z['Integrierte Sonderschulung']);
        $this->assertSame('Anna', $z['Vertreter 1 Vorname']);
        $this->assertSame('weiblich', $z['Vertreter 1 Geschlecht']);
        $this->assertSame('anna@example.org', $z['Vertreter 1 E-Mail privat']);
        $this->assertSame('Erfundenweg 1', $z['Vertreter 1 Strasse']);
        $this->assertSame('männlich', $z['Vertreter 2 Geschlecht']);
        $this->assertSame('Anna Bärtschi und Beat Muster', $z['Vertreter zusammengefasst']);
        $this->assertSame('000 000 00 01', $z['Notfall-Telefon: Nummer']);
        $this->assertSame(now()->format('d.m.Y'), $z['Erstelldatum']);
        $this->assertSame('', $z['Benutzername']);
        $this->assertSame('', $rows[0]['ID']);
        // eindeutige Kennung; platform_id nie im Export (#142, Auflage 852)
        $this->assertSame($this->student->id, $z['Registry-ID']);
        $this->assertArrayNotHasKey('Plattform-ID', $z);
        $this->assertStringNotContainsString('00000000-0000-4000-8000-000000000142', (string) $response->streamedContent());
        $this->assertNotSame($z['Registry-ID'], $rows[0]['Registry-ID']);

        // nie: Bemerkung der Zuteilung, unbekannte Felder der Details, Abteilung der Primar, nicht eintretend
        foreach ([self::REMARK, 'GEHEIM-NICHT-EXPORTIEREN', 'GEHEIM-AUFENTHALT', 'PRIMAR-ABTEILUNG', 'Weggezogen', 'Fremdklasse'] as $marker) {
            $this->assertStringNotContainsString($marker, $content);
        }
    }

    /** «divers» nur mit dem Wert, den die Schule einträgt (#880) */
    public function test_geschlecht_divers_mit_dem_wert_der_einstellung(): void
    {
        $this->signIn('admin');
        $this->student->details->forceFill(['gender' => 'diverse'])->save();
        $gender = fn (): array => array_column($this->parse($this->get($this->url('escola'))->assertOk()), 'Geschlecht', 'Name');
        $this->assertSame('', $gender()['Bärtschi']);
        app(Settings::class)->set([RegistrySettings::ESCOLA_DIVERSE => 'x-divers'], null);
        $this->assertSame('x-divers', $gender()['Bärtschi']);
    }

    public function test_format_cmi_inhalt(): void
    {
        $this->signIn('admin');
        SecondaryClass::query()->where('name', '1d')->sole()->forceFill(['teacher_name' => 'Beliebig Muster'])->save();
        $response = $this->get($this->url('cmi'))->assertOk()->assertDownload('cmi-import-sj-27-28.csv');
        $this->assertStringNotContainsString('Beliebig Muster', (string) $this->get($this->url('escola'))->assertOk()->streamedContent());
        $rows = $this->parse($response);
        $this->assertSame(['Testerin', 'Bärtschi'], array_column($rows, 'S_Name'));
        $z = $rows[1];
        $this->assertSame('Schulhaus Buche', $z['aktuelles Schulhaus']);
        $this->assertSame('1d', $z['Klasse']);
        $this->assertSame('B', $z['Abteilung']);
        $this->assertSame('A', $rows[0]['Abteilung']);
        $this->assertSame('Lehrplan 21', $z['Klassenlehrplan']);
        $this->assertSame('Liebe Zoë', $z['S_Briefanrede']);
        $this->assertSame('Zoe', $z['S_Rufname']);
        $this->assertSame('01.08.2020', $z['S_Zuzugsdatum']);
        $this->assertArrayNotHasKey('S_Sozialversicherungsnummer', $z);
        $this->assertSame('Mutter', $z['A_Bezieungsart']);
        $this->assertSame('Ja', $z['A_Sorgeberechtigt']);
        $this->assertSame('05.04.1985', $z['A_Geb.datum']);
        $this->assertSame('Sehr geehrte Frau Bärtschi', $z['A_Briefanrede']);
        $this->assertSame('Vater', $z['B_Bezieungsart']);
        $this->assertSame('Sehr geehrter Herr Muster', $z['B_Briefanrede']);
        $this->assertSame('Nein', $z['ISR']);
        $this->assertSame('Erfundenes Medikament', $z['Medikamente']);
        $this->assertSame('Erfundene K5-Bemerkung', $z['Bemerkungen']);
        $this->assertSame('', $z['A_Parentkey']);
        // vorgesehene Klassenlehrperson der Sek (#736); ohne erfasste Lehrperson leer
        $this->assertSame('Beliebig Muster', $z['LP']);
        $this->assertSame('', $rows[0]['LP']);
        $this->assertSame($this->student->id, $z['Registry-ID']);
        // Schutz vor Formeln auch in den Zusatzangaben
        $this->assertSame("'=SUMME(A1)", $z['Beschwerden']);
    }

    public function test_download_wird_protokolliert(): void
    {
        $this->signIn('admin');
        $this->get($this->url('escola'))->assertOk();
        foreach (['placement_decisions.read', 'class_assignments.read', 'special_details.read'] as $action) {
            $events = DB::table('security_events')->where('action', $action)->get();
            $this->assertCount(1, $events, $action);
            $details = (array) json_decode((string) $events[0]->details, true);
            $this->assertSame(['context' => 'export', 'round_id' => $this->round->id, 'count' => 2], $details);
        }
        $this->assertSame(0, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());
        $exported = DB::table('security_events')->where('action', 'transition_students.escola_file_exported')->get();
        $this->assertCount(1, $exported);
        $this->assertSame(['round_id' => $this->round->id, 'format' => 'escola', 'with_social_security_number' => false, 'count' => 2], json_decode((string) $exported[0]->details, true));
    }

    public function test_download_cmi_wird_mit_format_cmi_protokolliert(): void
    {
        $this->signIn('admin');
        $this->get($this->url('cmi'))->assertOk();
        $exported = DB::table('security_events')->where('action', 'transition_students.escola_file_exported')->get();
        $this->assertCount(1, $exported);
        $this->assertSame(['round_id' => $this->round->id, 'format' => 'cmi', 'with_social_security_number' => false, 'count' => 2], json_decode((string) $exported[0]->details, true));
    }

    /** #1081, Auflage 2751: dieselbe Datei mit der AHV-Nummer erhält nur das Sekretariat; im Protokoll stehen die Kinder mit Nummer. */
    public function test_datei_mit_ahv_nummer_nur_fuer_das_sekretariat(): void
    {
        foreach (['reader', 'editor', 'school_head', 'special_needs', 'admin'] as $role) {
            $this->signIn($role);
            $this->get($this->numberUrl('escola'))->assertForbidden();
            $this->get($this->numberUrl('cmi'))->assertForbidden();
        }
        $number = (string) $this->student->social_security_number;
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $other->forceFill(['social_security_number' => null])->save();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/unterschriebene-entscheide')->assertInertia(fn (AssertableInertia $page) => $page->where('import_files', ['available' => true]));
        foreach (['escola' => 'AHV-Nummer', 'cmi' => 'S_Sozialversicherungsnummer'] as $format => $column) {
            $rows = $this->parse($this->get($this->numberUrl($format))->assertOk()->assertDownload($format.'-import-ahv-sj-27-28.csv'));
            $this->assertSame(['', $number], array_column($rows, $column));
        }
        $events = DB::table('security_events')->where('action', 'social_security_numbers.read')->pluck('details');
        $this->assertCount(2, $events);
        $this->assertEquals(['context' => 'export', 'round_id' => $this->round->id, 'count' => 1, 'student_id' => $this->student->id], json_decode((string) $events[0], true));
        $this->assertSame([true, true], DB::table('security_events')->where('action', 'transition_students.escola_file_exported')->pluck('details')
            ->map(fn (mixed $d): bool => json_decode((string) $d, true)['with_social_security_number'])->all());
        $this->travel(11)->minutes();
        $this->get($this->numberUrl('cmi'))->assertRedirect('/bestaetigen');

        // die Administration sieht, welche Fassung zuletzt geladen wurde
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/unterschriebene-entscheide')->assertInertia(fn (AssertableInertia $page) => $page->where('import_files', null));
        $this->get($this->url('cmi'))->assertOk();
        $this->get('/verwaltung/abschluss?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('transfer.downloads.escola.number', true)->where('transfer.downloads.cmi.number', false));
    }

    public function test_keine_datei_mit_ahv_nummer_waehrend_der_sperre_und_vor_dem_abschluss(): void
    {
        $this->signIn('secretariat');
        $this->round->forceFill(['placement_completed_at' => null])->save();
        $this->get($this->numberUrl('escola'))->assertStatus(409);
        $this->round->forceFill(['placement_completed_at' => now(), 'status' => 'open'])->save();
        RestoreHold::hold();
        $this->get($this->numberUrl('escola'))->assertStatus(409);
        $this->assertSame(0, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());
    }

    /** Neues Rollenmodell: Die Nummer verlangt den Eintrag je Kind. */
    public function test_neues_rollenmodell_ahv_nummer_nur_mit_protokoll(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.pupils_head'));
        $this->get($this->numberUrl('escola'))->assertForbidden();
        $this->login($this->account('administration.pupils'));
        DB::table('security_events')->delete();
        $this->get($this->numberUrl('escola'))->assertOk();
        $this->assertContains('transition_students.export_ahv_sensitive', array_column($this->entries(), 'ability'));
        AccessAudit::using(function (): void {
            throw new \RuntimeException('nicht schreibbar');
        });
        try {
            $this->get($this->numberUrl('escola'))->assertForbidden();
        } finally {
            AccessAudit::using(null);
        }
    }
}
