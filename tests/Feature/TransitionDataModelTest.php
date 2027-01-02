<?php

namespace Tests\Feature;

use App\Casts\SpecialNeedsEncrypted;
use App\Data\Purposes;
use App\Data\RegistryDataClasses;
use App\Models\AccessLink;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\ConversationAppointment;
use App\Models\EmailDispatch;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\OneTimeCode;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkPlan;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Handover\HandoverConsent;
use App\Transition\ReadLog;
use App\Transition\StudentView;
use Database\Factories\TransitionStudentFactory;
use EduKSX\Core\Data\Masking;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\GivesHandoverConsent;
use Tests\TestCase;

/**
 * Datenmodell Übertritt (Datenmodell-Plan 2026-12-04, Datenschutz-Auflagen 12, 17, 18): Verschlüsselung,
 * Mandantentrennung, Löschen über die Einschulung, Zwecke, Leseprotokoll. Nur erfundene Daten.
 */
final class TransitionDataModelTest extends TestCase
{
    use GivesHandoverConsent, RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    public function test_besonders_schuetzenswerte_felder_sind_verschluesselt(): void
    {
        $decision = PlacementDecision::factory()->create([
            'division' => 'C',
            'parent_consent' => 'disagreed',
            'conversation_remark' => 'Erfundenes Gespräch Testkind',
        ]);

        $raw = (array) DB::table('placement_decisions')->where('id', $decision->id)->first();
        foreach (['division' => 'C', 'parent_consent' => 'disagreed', 'conversation_remark' => 'Erfundenes Gespräch Testkind'] as $column => $plain) {
            $this->assertIsString($raw[$column]);
            $this->assertNotSame($plain, $raw[$column], "Spalte {$column} im Klartext");
            $this->assertSame($plain, Crypt::decryptString($raw[$column]), "Spalte {$column} mit dem App-Schlüssel");
        }
        $fresh = PlacementDecision::query()->findOrFail($decision->id);
        $this->assertSame('C', $fresh->division);
        $this->assertSame('disagreed', $fresh->parent_consent);

        // Historie: besonders schützenswert nur «changed»
        $changes = (string) DB::table('data_changes')->where('subject_type', 'placement_decisions')->where('subject_id', $decision->id)->value('changes');
        $this->assertStringContainsString('"division":"changed"', $changes);
        $this->assertStringNotContainsString('Erfundenes Gespräch', $changes);
    }

    public function test_planung_und_wuensche_sind_verschluesselt(): void
    {
        $plan = SecondTalkPlan::factory()->create(['secondary_teacher_email' => 'erfunden.sek@example.org']);
        $wish = PlacementWish::factory()->create(['content' => 'Erfundener Wunsch Testkind', 'outcome' => 'considered'])
            ->forceFill(['outcome_reason' => 'Erfundener Grund Testkind']);
        $wish->save();

        $raw = (array) DB::table('second_talk_plans')->where('id', $plan->id)->first();
        $this->assertSame('erfunden.sek@example.org', Crypt::decryptString((string) $raw['secondary_teacher_email']));
        $raw = (array) DB::table('placement_wishes')->where('id', $wish->id)->first();
        foreach (['content' => 'Erfundener Wunsch Testkind', 'outcome_reason' => 'Erfundener Grund Testkind'] as $column => $plain) {
            $this->assertNotSame($plain, $raw[$column], "Spalte {$column} im Klartext");
            $this->assertSame($plain, Crypt::decryptString((string) $raw[$column]));
        }
    }

    public function test_totp_schluessel_und_zwischenstand_sind_verschluesselt(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $row = ImportRow::factory()->create(['values' => ['Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë']]);

        $this->assertNotSame($user->two_factor_secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertStringNotContainsString('Bärtschi', (string) DB::table('import_rows')->where('id', $row->id)->value('values'));
    }

    public function test_geschlecht_nur_in_den_details_und_keine_anforderungsstufen(): void
    {
        // Geschlecht seit #159 Teil B (Entscheid Markus 09.12.2026, BISTA) nur verschlüsselt in transition_student_details;
        // Konfession nur im K5-Block, keine Akten-Uploads
        $forbidden = ['gender', 'sex', 'religion', 'file', 'file_path', 'attachment', 'consent'];
        foreach (array_keys(RegistryDataClasses::map()) as $table) {
            if ($table === 'transition_student_details') {
                $this->assertSame([], array_values(array_intersect(['sex', 'religion', 'file', 'file_path', 'attachment', 'consent'], Schema::getColumnListing($table))));

                continue;
            }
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
            'born_on' => '2015-03-12',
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

        $this->get('/verwaltung/einschulungen/'.$foreign->id)->assertNotFound();
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertNotFound();
    }

    public function test_loeschen_der_runde_loescht_alle_uebertrittsdaten(): void
    {
        $round = TransitionRound::factory()->create();
        $school = SendingSchool::factory()->create();
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
        $run = ImportRun::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $school->sending_municipality_id]);
        ImportRow::factory()->create(['import_run_id' => $run->id]);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'import_run_id' => $run->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id]);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'import_run_id' => $run->id]);
        TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $student->id]);
        TransitionMeasure::factory()->create(['transition_student_id' => $student->id]);
        $link = AccessLink::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
        OneTimeCode::factory()->create(['access_link_id' => $link->id]);
        EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'access_link_id' => $link->id]);
        // Planung zweites Gespräch und Einteilungswünsche (#114, #115)
        SecondTalkPlan::factory()->create(['transition_student_id' => $student->id]);
        PlacementWish::factory()->create(['transition_student_id' => $student->id]);
        // Termin Zuteilungsgespräch (#198, Auflage 603)
        ConversationAppointment::factory()->create(['transition_student_id' => $student->id]);
        // Variante der Klasseneinteilung (#757, Auflage 2054)
        $variant = new ClassAssignmentVariant;
        $variant->forceFill(['transition_round_id' => $round->id, 'label' => 'A', 'origin' => ClassAssignmentVariant::FROM_EMPTY])->save();
        (new ClassAssignmentVariantPlace)->forceFill(['transition_round_id' => $round->id, 'class_assignment_variant_id' => $variant->id, 'transition_student_id' => $student->id,
            'secondary_school_house_id' => SecondarySchoolHouse::factory()->create()->id])->save();
        // andere Einschulung bleibt
        $otherStudent = TransitionStudent::factory()->create();

        $round->forceDelete();

        foreach (['transition_teachers', 'transition_classes', 'transition_students', 'import_runs', 'email_dispatches'] as $table) {
            $this->assertSame(0, DB::table($table)->where('transition_round_id', $round->id)->count(), "Tabelle {$table}");
        }
        foreach (['import_rows', 'placement_decisions', 'access_links', 'one_time_codes', 'transition_class_teachers', 'transition_guardians', 'transition_forms', 'transition_measures', 'second_talk_plans', 'placement_wishes', 'conversation_appointments', 'class_assignment_variants', 'class_assignment_variant_places'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "Tabelle {$table}");
        }
        $this->assertSame(0, DB::table('transition_rounds')->where('id', $round->id)->count());
        $this->assertTrue(TransitionStudent::query()->whereKey($otherStudent->id)->exists());
        // Gemeinden und Schulen sind keine Daten einer Einschulung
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
        $masked = Masking::fromConfig()->array([
            'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'division' => 'B', 'parent_consent' => 'agreed',
            'remark' => 'Erfunden', 'conversation_remark' => 'Erfunden', 'values' => 'Zeile', 'code' => '123456',
            'token' => 'abc', 'student_id' => 'bleibt',
        ]);

        foreach (['family_name', 'given_name', 'division', 'parent_consent', 'remark', 'conversation_remark', 'values', 'code', 'token'] as $key) {
            $this->assertSame(Masking::MASK, $masked[$key], $key);
        }
        $this->assertSame('bleibt', $masked['student_id']);
    }

    public function test_rueckseite_mit_eigenem_schluessel_verschluesselt(): void
    {
        $student = TransitionStudent::factory()->create();
        $form = TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $student->id, 'special_attention_note' => 'Erfundenes Augenmerk']);
        $measure = TransitionMeasure::factory()->create(['transition_student_id' => $student->id, 'measure_type' => 'psychotherapy']);

        $rawForm = (array) DB::table('transition_forms')->where('id', $form->id)->first();
        $rawMeasure = (array) DB::table('transition_measures')->where('id', $measure->id)->first();
        // keine Klartext-Flags: auch Ja/Nein ist verschlüsselt
        $this->assertNotContains($rawForm['disadvantage_compensation'], ['1', '0', 1, 0, true, false]);
        $this->assertStringNotContainsString('psychotherapy', (string) $rawMeasure['measure_type']);
        $this->assertStringNotContainsString('Augenmerk', (string) $rawForm['special_attention_note']);
        // Kenntnisnahme Abklärungsakten (K4) ebenfalls verschlüsselt
        $this->assertNotSame('signed', $rawForm['records_access_status']);
        $this->assertSame('signed', SpecialNeedsEncrypted::encrypter()->decryptString((string) $rawForm['records_access_status']));

        // eigener Schlüssel: mit dem App-Schlüssel nicht lesbar, mit dem K4-Schlüssel schon
        $this->assertSame('psychotherapy', SpecialNeedsEncrypted::encrypter()->decryptString((string) $rawMeasure['measure_type']));
        $this->assertNotSame(Crypt::getKey(), SpecialNeedsEncrypted::encrypter()->getKey());
        try {
            Crypt::decryptString((string) $rawMeasure['measure_type']);
            $this->fail('Beilage «Fördermassnahmen» darf mit dem App-Schlüssel nicht lesbar sein.');
        } catch (DecryptException) {
            $this->addToAssertionCount(1);
        }
        $this->assertTrue(TransitionForm::query()->findOrFail($form->id)->disadvantage_compensation);

        // Historie nur «changed»
        $changes = (string) DB::table('data_changes')->where('subject_type', 'transition_measures')->where('subject_id', $measure->id)->value('changes');
        $this->assertStringContainsString('"measure_type":"changed"', $changes);
        $this->assertStringNotContainsString('psychotherapy', $changes);
    }

    public function test_ohne_k4_schluessel_keine_rueckseite(): void
    {
        config(['registry.special_needs_key' => '']);

        $this->expectException(\RuntimeException::class);
        TransitionMeasure::factory()->create();
    }

    public function test_k4_schluessel_darf_nicht_der_app_schluessel_sein(): void
    {
        config(['registry.special_needs_key' => 'base64:'.base64_encode(Crypt::getKey())]);

        $this->expectException(\RuntimeException::class);
        SpecialNeedsEncrypted::encrypter();
    }

    public function test_hoechstens_zwei_erziehungsberechtigte(): void
    {
        $student = TransitionStudent::factory()->create();
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1]);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 2]);

        $this->expectException(QueryException::class);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 3]);
    }

    public function test_rechte_je_kategorie(): void
    {
        $student = TransitionStudent::factory()->withSocialSecurityNumber()->create(['street_address' => 'Musterweg 7']);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'last_name' => 'Erfunden']);
        TransitionMeasure::factory()->create(['transition_student_id' => $student->id]);
        $form = TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $student->id]);

        $views = [];
        foreach (['reader', 'editor', 'school_head', 'special_needs', 'admin', 'secretariat'] as $role) {
            $views[$role] = StudentView::forUser(User::factory()->role($role)->create(), $student);
        }

        // K1 für alle, K2 ab editor bzw. Fachrollen, K3 nur Sekretariat (#27; U15: admin nicht)
        $this->assertArrayNotHasKey('personal', $views['reader']);
        $this->assertSame('Musterweg 7', $views['editor']['personal']['street_address']);
        $this->assertSame('Erfunden', $views['school_head']['personal']['guardians'][0]['last_name']);
        foreach (['reader', 'editor', 'admin', 'school_head', 'special_needs'] as $role) {
            $this->assertArrayNotHasKey('social_security_number', $views[$role], $role);
        }
        $this->assertSame($student->social_security_number, $views['secretariat']['social_security_number']);
        $this->assertSame('Musterweg 7', $views['secretariat']['personal']['street_address']);

        // K4 nicht für reader/editor/admin/Sekretariat; für SL/SHP erst nach Abschluss und bestätigter Elternunterschrift
        foreach (['reader', 'editor', 'admin', 'secretariat'] as $role) {
            $this->assertArrayNotHasKey('special_needs', $views[$role], $role);
        }
        $this->assertArrayNotHasKey('special_needs', $views['special_needs']);
        $this->assertSame(HandoverConsent::HINT, $views['special_needs']['handover_hint']);

        // bestätigt, aber nicht abgeschlossen: noch nicht sichtbar
        $form->forceFill(['special_needs_completed_at' => now(), 'paper_signature_confirmed_at' => now()])->save();
        $this->assertArrayNotHasKey('special_needs', StudentView::forUser(User::factory()->role('special_needs')->create(), $student->refresh()));

        $form->forceFill(['submitted_at' => now()])->save();
        $this->giveHandoverConsent($student);
        $view = StudentView::forUser(User::factory()->role('special_needs')->create(), $student->refresh());
        $this->assertSame('Logopädie', $view['special_needs']['measures'][0]['type']);
        $this->assertTrue($view['special_needs']['disadvantage_compensation']);

        // Leseprotokoll für K3 und K4, ohne Inhalte
        $this->assertSame(1, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'special_needs.read')->count());
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString('756.', (string) $details);
            $this->assertStringNotContainsString('Logopädie', (string) $details);
        }
    }

    public function test_ahv_testnummern_haben_falsche_pruefziffer(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame(SocialSecurityNumber::CHECK_DIGIT, SocialSecurityNumber::problem(TransitionStudentFactory::invalidSocialSecurityNumber()));
        }
        // Prüfziffer im Test berechnen (erfundene Nummer, nie eine echte aus Beispielen)
        $base = '756000000012';
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $base[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $valid = $base.(10 - $sum % 10) % 10;
        $this->assertTrue(SocialSecurityNumber::isValid($valid));
        $this->assertFalse(SocialSecurityNumber::isValid($base.((int) $valid[12] + 1) % 10));
    }
}
