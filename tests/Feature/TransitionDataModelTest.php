<?php

namespace Tests\Feature;

use App\Data\Purposes;
use App\Data\RegistryDataClasses;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\OneTimeCode;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\ReadLog;
use EduKSX\Core\Logging\MaskPersonalData;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Datenmodell Übertritt (Datenmodell-Plan 2026-12-04, Datenschutz-Auflagen 12, 17, 18): Verschlüsselung,
 * Mandantentrennung, Löschen über die Runde, Zwecke, Leseprotokoll. Nur erfundene Daten.
 */
final class TransitionDataModelTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    public function test_besonders_schuetzenswerte_felder_sind_verschluesselt(): void
    {
        $decision = PlacementDecision::factory()->create([
            'division' => 'C',
            'parent_consent' => 'disagreed',
            'remark' => 'Erfundene Bemerkung Testkind',
            'conversation_remark' => 'Erfundenes Gespräch Testkind',
        ]);

        $raw = (array) DB::table('placement_decisions')->where('id', $decision->id)->first();
        foreach (['division' => 'C', 'parent_consent' => 'disagreed', 'remark' => 'Erfundene Bemerkung', 'conversation_remark' => 'Erfundenes Gespräch'] as $column => $plain) {
            $this->assertIsString($raw[$column]);
            $this->assertStringNotContainsString($plain, $raw[$column], "Spalte {$column} im Klartext");
        }
        $fresh = PlacementDecision::query()->findOrFail($decision->id);
        $this->assertSame('C', $fresh->division);
        $this->assertSame('disagreed', $fresh->parent_consent);

        // Historie: besonders schützenswert nur «changed»
        $changes = (string) DB::table('data_changes')->where('subject_type', 'placement_decisions')->where('subject_id', $decision->id)->value('changes');
        $this->assertStringContainsString('"division":"changed"', $changes);
        $this->assertStringNotContainsString('Erfundene Bemerkung', $changes);
    }

    public function test_totp_schluessel_und_zwischenstand_sind_verschluesselt(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $row = ImportRow::factory()->create(['values' => ['Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë']]);

        $this->assertNotSame($user->two_factor_secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertStringNotContainsString('Bärtschi', (string) DB::table('import_rows')->where('id', $row->id)->value('values'));
    }

    public function test_keine_spalten_fuer_geschlecht_geburtsdatum_adresse_elternkontakt(): void
    {
        $forbidden = ['gender', 'sex', 'birth_date', 'date_of_birth', 'address', 'street', 'parent_email', 'parent_phone', 'ahv_number'];
        foreach (array_keys(RegistryDataClasses::map()) as $table) {
            $this->assertSame([], array_values(array_intersect($forbidden, Schema::getColumnListing($table))), "Tabelle {$table}");
        }
        $this->assertFalse(Schema::hasTable('placement_decision_levels'), 'Keine Anforderungsstufen (U9)');
    }

    public function test_jede_tabelle_hat_zweck_und_frist(): void
    {
        $tables = array_keys(RegistryDataClasses::map());
        sort($tables);
        $purposes = array_keys(Purposes::all());
        sort($purposes);

        $this->assertSame($tables, $purposes);
        foreach (Purposes::all() as $table => $purpose) {
            $this->assertTrue(Schema::hasTable($table), "Tabelle {$table} fehlt");
            $this->assertNotSame('', $purpose['retention']);
        }
    }

    public function test_fremde_organisation_ist_unsichtbar(): void
    {
        $round = TransitionRound::factory()->create();

        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);

        $this->assertSame(0, TransitionRound::query()->count());
        $this->assertNull(TransitionRound::query()->find($round->id));
        $other = TransitionRound::factory()->create(['school_year_start' => $round->school_year_start]);
        $this->assertSame(self::OTHER_ORGANIZATION, $other->organization_id);
    }

    public function test_zusammengesetzter_fremdschluessel_verhindert_verweis_ueber_die_organisation(): void
    {
        $class = TransitionClass::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('transition_students')->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => self::OTHER_ORGANIZATION,
            'transition_round_id' => $class->transition_round_id,
            'transition_class_id' => $class->id,
            'family_name' => 'Fremd',
            'given_name' => 'Test',
            'birth_year' => 2015,
            'lock_version' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fremde_runde_in_der_verwaltung_nicht_erreichbar(): void
    {
        config(['registry.organization_id' => self::OTHER_ORGANIZATION]);
        $foreign = TransitionRound::factory()->create();
        $run = ImportRun::factory()->create(['transition_round_id' => $foreign->id]);
        config(['registry.organization_id' => '01937a00-0000-7000-8000-000000000001']);
        $this->signIn('admin');

        $this->get('/verwaltung/runden/'.$foreign->id)->assertNotFound();
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertNotFound();
    }

    public function test_loeschen_der_runde_loescht_alle_uebertrittsdaten(): void
    {
        $round = TransitionRound::factory()->create();
        $school = SendingSchool::factory()->create();
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'responsible_teacher_id' => $teacher->id]);
        $run = ImportRun::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $school->sending_municipality_id]);
        ImportRow::factory()->create(['import_run_id' => $run->id]);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'import_run_id' => $run->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id]);
        $link = AccessLink::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
        OneTimeCode::factory()->create(['access_link_id' => $link->id]);
        EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'access_link_id' => $link->id]);
        // andere Runde bleibt
        $otherStudent = TransitionStudent::factory()->create();

        $round->forceDelete();

        foreach (['transition_teachers', 'transition_classes', 'transition_students', 'import_runs', 'email_dispatches'] as $table) {
            $this->assertSame(0, DB::table($table)->where('transition_round_id', $round->id)->count(), "Tabelle {$table}");
        }
        foreach (['import_rows', 'placement_decisions', 'access_links', 'one_time_codes'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "Tabelle {$table}");
        }
        $this->assertSame(0, DB::table('transition_rounds')->where('id', $round->id)->count());
        $this->assertTrue(TransitionStudent::query()->whereKey($otherStudent->id)->exists());
        // Gemeinden und Schulen sind keine Rundendaten
        $this->assertTrue(SendingSchool::query()->whereKey($school->id)->exists());
        $this->assertTrue(SendingMunicipality::query()->whereKey($school->sending_municipality_id)->exists());
    }

    public function test_nur_ein_aktiver_link_je_klasse_und_lehrperson(): void
    {
        $link = AccessLink::factory()->create();

        $this->expectException(QueryException::class);
        AccessLink::factory()->create(['transition_class_id' => $link->transition_class_id, 'transition_teacher_id' => $link->transition_teacher_id]);
    }

    public function test_widerrufener_link_erlaubt_einen_neuen(): void
    {
        $link = AccessLink::factory()->create();
        $link->forceFill(['revoked_at' => now()])->save();

        $new = AccessLink::factory()->create(['transition_class_id' => $link->transition_class_id, 'transition_teacher_id' => $link->transition_teacher_id]);
        $this->assertNotSame($link->id, $new->id);
    }

    public function test_leseprotokoll_ohne_inhalte(): void
    {
        $student = TransitionStudent::factory()->create(['family_name' => 'Bärtschi']);

        ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
        ReadLog::placementDecisions('list', [$student->id, (string) Str::uuid7()], $student->transition_round_id);

        $events = DB::table('security_events')->where('action', 'placement_decisions.read')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $first = json_decode((string) $events[0]->details, true);
        $this->assertSame(['context' => 'detail', 'round_id' => $student->transition_round_id, 'count' => 1, 'student_id' => $student->id], $first);
        $second = json_decode((string) $events[1]->details, true);
        $this->assertSame(2, $second['count']);
        $this->assertArrayNotHasKey('student_id', $second);
        $this->assertStringNotContainsString('Bärtschi', (string) $events[0]->details);

        $this->expectException(\InvalidArgumentException::class);
        ReadLog::placementDecisions('irgendwas', []);
    }

    public function test_protokoll_maskiert_uebertrittsfelder(): void
    {
        $mask = new MaskPersonalData((array) config('eduksx.logging.mask_keys'));

        $masked = $mask->maskArray([
            'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'division' => 'B', 'parent_consent' => 'agreed',
            'remark' => 'Erfunden', 'conversation_remark' => 'Erfunden', 'values' => 'Zeile', 'code' => '123456',
            'token' => 'abc', 'student_id' => 'bleibt',
        ]);

        foreach (['family_name', 'given_name', 'division', 'parent_consent', 'remark', 'conversation_remark', 'values', 'code', 'token'] as $key) {
            $this->assertSame(MaskPersonalData::MASK, $masked[$key], $key);
        }
        $this->assertSame('bleibt', $masked['student_id']);
    }
}
