<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountDeletion;
use App\Access\AccountDisclosure;
use App\Access\PrimaryStaff;
use App\Career\LearnerDeletion;
use App\Models\CareerEvent;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\EscolaTransfer;
use App\Models\Learner;
use App\Models\PaperScan;
use App\Models\PlacementWish;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkRequest;
use App\Models\SendingMunicipality;
use App\Models\SignatureRequest;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictionLifted;
use EduKSX\Core\Access\ProcessingRestrictions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Fristenlauf bei eingeschränkter Bearbeitung (#506, DB-Standard B13 EB6, Auflagen 2146–2149). Die Tabelle des Core ist in der Registry nicht
 * eingerichtet; die Tests legen sie an und lösen die Ereignisse aus wie der Core. Einschulung SJ 27/28: Stichtag 1. August 2027, Angaben
 * zum Kind bis 1. November 2027. Nur erfundene Daten.
 */
final class RestrictionHoldTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private TransitionClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'closed']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id]);
    }

    private function core(): void
    {
        foreach (['2026_12_18_001100_create_processing_restrictions_table', '2026_12_18_004100_create_processing_restriction_watch_table'] as $file) {
            (require base_path('vendor/eduksx/core/database/migrations/processing-restrictions/'.$file.'.php'))->up();
        }
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Europe/Zurich'));
    }

    private function restrict(string $resource, string $record, bool $event = true): string
    {
        $id = (string) Str::uuid7();
        DB::table(ProcessingRestrictions::TABLE)->insert(['id' => $id, 'organization_id' => Organization::id(), 'resource' => $resource, 'record_id' => $record,
            'case_ref' => 'GV-2027-1', 'review_on' => '2028-01-31', 'created_at' => now('UTC')->toDateTimeString(), 'updated_at' => now('UTC')->toDateTimeString()]);
        if ($event) {
            event(new ProcessingRestricted(Organization::id(), $id, $resource, $record));
        }

        return $id;
    }

    private function lift(string $id, bool $event = true): void
    {
        /** @var object{resource: string, record_id: string} $row */
        $row = DB::table(ProcessingRestrictions::TABLE)->where('id', $id)->first();
        DB::table(ProcessingRestrictions::TABLE)->where('id', $id)->delete();
        if ($event) {
            event(new ProcessingRestrictionLifted(Organization::id(), $id, $row->resource, $row->record_id));
        }
    }

    private function kid(string $family = 'Merkwertli'): TransitionStudent
    {
        $student = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => $family]);
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1]);

        return $student;
    }

    private function retention(): string
    {
        $code = Artisan::call('registry:loeschfristen');
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        return $output;
    }

    private function exists(TransitionStudent $student): bool
    {
        return TransitionStudent::query()->whereKey($student->id)->exists();
    }

    public function test_ohne_baustein_des_core_bleibt_alles_wie_bisher(): void
    {
        $this->assertFalse(Schema::hasTable(ProcessingRestrictions::TABLE), 'ab Werk nicht eingerichtet');
        $kid = $this->kid();
        $this->at('2027-11-01 03:00:00');
        $this->assertStringNotContainsString('eingeschränkter Bearbeitung', $this->retention());
        $this->assertFalse($this->exists($kid));
    }

    public function test_haelt_waehrend_der_einschraenkung_und_dreissig_tage_danach(): void
    {
        $this->core();
        $kid = $this->kid();
        $other = $this->kid('Anderes');
        $this->at('2027-09-01 10:00:00');
        $id = $this->restrict('transition_students', $kid->id);

        $this->at('2027-12-01 03:00:00');
        $output = $this->retention();
        $this->assertStringContainsString('Zurückgestellt wegen eingeschränkter Bearbeitung:', $output);
        $this->assertStringNotContainsString('Merkwertli', $output);
        $this->assertTrue($this->exists($kid));
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $kid->id)->count(), 'auch einzelne Teile bleiben');
        $this->assertFalse($this->exists($other));

        $this->lift($id);
        $this->at('2027-12-31 02:59:00');
        $this->retention();
        $this->assertTrue($this->exists($kid), 'Nachfrist');
        $this->at('2027-12-31 03:00:00');
        $this->retention();
        $this->assertFalse($this->exists($kid));
        $this->assertDatabaseCount('restriction_periods', 0);
    }

    public function test_vor_dem_fristablauf_aufgehoben_gilt_die_frist_unveraendert(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->at('2027-09-01 10:00:00');
        $id = $this->restrict('transition_students', $kid->id);
        $this->at('2027-10-31 10:00:00');
        $this->lift($id);
        $this->at('2027-11-01 03:00:00');
        $this->retention();
        $this->assertFalse($this->exists($kid));
    }

    public function test_erneute_einschraenkung_beginnt_keine_neue_nachfrist(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->at('2027-10-01 12:00:00');
        $first = $this->restrict('transition_students', $kid->id);
        $this->at('2027-12-01 12:00:00');
        $this->lift($first);
        // nach 20 Tagen erneut eingeschränkt: die Nachfrist ruht, es bleiben 10 Tage
        $this->at('2027-12-21 12:00:00');
        $second = $this->restrict('transition_students', $kid->id);
        $this->at('2028-03-01 12:00:00');
        $this->retention();
        $this->assertTrue($this->exists($kid));
        $this->lift($second);
        $this->at('2028-03-11 11:59:00');
        $this->retention();
        $this->assertTrue($this->exists($kid));
        $this->at('2028-03-11 12:00:00');
        $this->retention();
        $this->assertFalse($this->exists($kid));
    }

    public function test_verpasste_ereignisse_und_fehlende_tabelle_loeschen_nie_zu_frueh(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->at('2027-10-01 12:00:00');
        $id = $this->restrict('transition_students', $kid->id, event: false);
        $this->at('2027-12-01 12:00:00');
        $this->retention();
        $this->assertDatabaseHas('restriction_periods', ['restriction_id' => $id, 'record_id' => $kid->id, 'lifted_at' => null]);
        $this->assertSame('2027-10-01 10:00:00', substr((string) DB::table('restriction_periods')->value('restricted_at'), 0, 19), 'Beginn nach dem Core, UTC');

        // Tabelle des Core fehlt: unbekannt, ob die Einschränkung noch gilt
        Schema::rename(ProcessingRestrictions::TABLE, 'weg');
        $this->at('2028-02-01 12:00:00');
        $this->retention();
        $this->assertTrue($this->exists($kid));
        Schema::rename('weg', ProcessingRestrictions::TABLE);

        $this->lift($id, event: false);
        $this->assertTrue(RestrictionHold::pending('transition_students', $kid->id, now()));
        $this->retention();   // trägt das Ende nach
        $this->at('2028-03-02 11:59:00');
        $this->retention();
        $this->assertTrue($this->exists($kid));
        $this->at('2028-03-02 12:00:00');
        $this->retention();
        $this->assertFalse($this->exists($kid));
    }

    public function test_andere_ressourcen_und_andere_schulen_bleiben_ohne_wirkung(): void
    {
        $this->core();
        $kid = $this->kid();
        event(new ProcessingRestricted(Organization::id(), (string) Str::uuid7(), 'pupils', $kid->id));
        $this->assertDatabaseCount('restriction_periods', 0);
        event(new ProcessingRestricted('01937a00-0000-7000-8000-0000000000c3', (string) Str::uuid7(), 'transition_students', $kid->id));
        $this->assertFalse(RestrictionHold::pending('transition_students', $kid->id, now()));
        $this->assertSame([[], []], [RestrictionHold::held('transition_students', now()), RestrictionHold::tracked('transition_students')]);
    }

    public function test_vorschau_loescht_und_schreibt_nichts(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->restrict('transition_students', $kid->id, event: false);
        $this->at('2027-12-01 03:00:00');
        $this->assertSame(0, Artisan::call('registry:loeschfristen', ['--vorschau' => true]));
        $this->assertStringNotContainsString('eingeschränkt', Artisan::output());
        $this->assertTrue($this->exists($kid));
        $this->assertDatabaseCount('restriction_periods', 0);
    }

    public function test_nachweis_nennt_nur_die_summe(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->kid('Anderes');
        $this->restrict('transition_students', $kid->id);
        $this->at('2027-12-01 03:00:00');
        $this->retention();
        $rows = DB::table('security_events')->whereIn('action', ['retention.deleted', 'retention.run'])->get(['action', 'details']);
        $this->assertGreaterThan(0, (int) (json_decode((string) $rows->firstWhere('action', 'retention.run')?->details, true)['deferred_restricted'] ?? 0));
        foreach ($rows->where('action', 'retention.deleted') as $row) {
            $this->assertStringNotContainsString('restricted', (string) $row->details);
        }
    }

    public function test_auch_die_rueckseite_bleibt_vor_u14(): void
    {
        $this->core();
        $kid = $this->kid();
        TransitionMeasure::factory()->create(['transition_student_id' => $kid->id]);
        $this->restrict('transition_students', $kid->id);
        $this->at('2027-12-01 03:00:00');
        $this->retention();
        $this->assertSame(1, TransitionMeasure::query()->where('transition_student_id', $kid->id)->count());
    }

    public function test_wuensche_anfragen_und_unterschriften_bleiben(): void
    {
        $this->core();
        $kid = $this->kid();
        $other = $this->kid('Anderes');
        // der Wunsch des anderen Kindes nennt das eingeschränkte Kind
        PlacementWish::factory()->create(['transition_student_id' => $other->id, 'kind' => 'with_student', 'content' => null, 'target_student_id' => $kid->id, 'transition_round_id' => $this->round->id]);
        PlacementWish::factory()->create(['transition_student_id' => $other->id, 'kind' => 'with_student', 'content' => null, 'target_student_id' => $this->kid('Drittes')->id, 'transition_round_id' => $this->round->id]);
        foreach ([$kid, $other] as $student) {
            (new SecondTalkRequest)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $student->id, 'message' => 'Erfunden', 'requested_at' => '2027-05-01 10:00:00', 'done_at' => '2027-06-01 10:00:00'])->save();
            (new SignatureRequest)->forceFill(['transition_student_id' => $student->id, 'document_kind' => 'form', 'status' => 'declined', 'provider' => 'fake', 'initiated_by_type' => 'user', 'includes_second_stage' => false])->save();
        }
        $this->restrict('transition_students', $kid->id);
        $this->at('2027-10-20 03:00:00');
        $this->retention();
        $this->assertSame([$kid->id], PlacementWish::query()->pluck('target_student_id')->all());
        $this->assertSame([$kid->id], SecondTalkRequest::query()->pluck('transition_student_id')->all());
        $this->at('2027-11-02 03:00:00');
        $this->retention();
        $this->assertSame([$kid->id], SignatureRequest::query()->pluck('transition_student_id')->all());
    }

    public function test_scans_und_escola_protokoll_bleiben(): void
    {
        $this->core();
        $kid = $this->kid();
        $other = $this->kid('Anderes');
        foreach ([$kid, $other, null] as $student) {
            (new EscolaTransfer)->forceFill(['transition_student_id' => $student?->id, 'document_kind' => 'form', 'escola_student_id' => 4711, 'dry_run' => true, 'status' => 'succeeded', 'performed_at' => '2026-01-10 10:00:00'])->save();
        }
        foreach ([$kid, $other] as $student) {
            $scan = new PaperScan(['transition_student_id' => $student->id, 'document' => 'ze2', 'pages' => 1, 'delete_after' => '2027-05-31 12:00:00']);
            $scan->setPdf('%PDF-1.4 erfunden');
            $scan->save();
        }
        $this->restrict('transition_students', $kid->id);
        $this->at('2027-06-01 03:00:00');
        $this->artisan('registry:scans-aufraeumen')->assertSuccessful();
        $this->assertSame([$kid->id], PaperScan::query()->withoutContent()->pluck('transition_student_id')->all());
        $this->artisan('registry:escola-protokoll-aufraeumen')->assertSuccessful();
        $this->assertSame([$kid->id], EscolaTransfer::query()->pluck('transition_student_id')->all(), 'auch Zeilen ohne Kind gehen');
    }

    public function test_varianten_behalten_nur_plaetze_gehaltener_kinder(): void
    {
        $this->core();
        $kid = $this->kid();
        $other = $this->kid('Anderes');
        $house = SecondarySchoolHouse::factory()->create();
        foreach ([[$kid, $other], [$other]] as $i => $students) {
            $variant = new ClassAssignmentVariant;
            $variant->forceFill(['transition_round_id' => $this->round->id, 'label' => ['A', 'B'][$i], 'origin' => 'empty'])->save();
            foreach ($students as $student) {
                (new ClassAssignmentVariantPlace)->forceFill(['organization_id' => Organization::id(), 'transition_round_id' => $this->round->id, 'class_assignment_variant_id' => $variant->id,
                    'transition_student_id' => $student->id, 'secondary_school_house_id' => $house->id])->save();
            }
        }
        $this->restrict('transition_students', $kid->id);
        $this->assertSame(1, ClassAssignmentVariants::clear($this->round, RestrictionHold::held('transition_students', now())));
        $this->assertSame([$kid->id], ClassAssignmentVariantPlace::query()->pluck('transition_student_id')->all());
        $this->assertSame(1, ClassAssignmentVariants::clear($this->round));
    }

    public function test_person_der_schullaufbahn_bleibt_mit_neutraler_meldung(): void
    {
        $this->core();
        $learner = Learner::factory()->create();
        CareerEvent::factory()->create(['learner_id' => $learner->id, 'event_type' => 'exit', 'occurred_on' => '2027-07-09', 'school_year_start' => 2026, 'school_level' => null, 'grade' => null]);
        $id = $this->restrict('learners', $learner->id);
        $this->at('2027-09-15 10:00:00');
        $this->signIn('admin');
        $this->get('/verwaltung/schullaufbahn/loeschvorschlag')->assertInertia(fn ($page) => $page->has('learners', 0)->where('held', 0));
        $this->get('/verwaltung/schullaufbahn/'.$learner->id)->assertInertia(fn ($page) => $page->where('deletion.due', true)->where('deletion.deletable', false)->where('deletion.held', false)->missing('deletion.restricted'));
        $this->assertSame(['result' => 'restricted'], app(LearnerDeletion::class)->delete($learner, CarbonImmutable::now(), true));

        $this->lift($id);
        $this->at('2027-10-15 09:59:00');
        $this->assertSame('restricted', app(LearnerDeletion::class)->delete($learner, CarbonImmutable::now(), true)['result']);
        $this->at('2027-10-15 10:00:00');
        $this->assertSame('deleted', app(LearnerDeletion::class)->delete($learner, CarbonImmutable::now(), true)['result']);
        $this->assertDatabaseCount('restriction_periods', 0);
    }

    public function test_konto_bleibt_und_erscheint_in_der_auskunft(): void
    {
        $this->core();
        $user = User::factory()->create(['disabled_at' => now()]);
        $this->assertNotContains('restriction', array_column(AccountDisclosure::of($user), 'key'));
        $id = $this->restrict('users', $user->id);
        $this->assertContains('restriction', array_column(AccountDisclosure::of($user), 'key'));
        $this->assertFalse(AccountDeletion::delete($user, 'account.deleted'));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(0, DB::table('security_events')->where('action', 'account.deleted')->count(), 'kein Nachweis ohne Löschung');

        $this->lift($id);
        $this->travel(30)->days();
        // die Zeiten gehen mit dem Ende der Nachfrist, auch wenn das Konto bleibt
        $this->retention();
        $this->assertDatabaseCount('restriction_periods', 0);
        $this->assertTrue(AccountDeletion::delete($user, 'account.deleted'));
    }

    public function test_zugang_der_primarschule_endet_am_angekuendigten_tag_auch_wenn_das_leeren_wartet(): void
    {
        $this->core();
        $this->at('2028-11-01 03:00:00');
        $municipality = SendingMunicipality::factory()->create();
        $user = User::factory()->create(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipality->id, 'name' => 'Beliebig Muster', 'created_at' => '2026-10-01 10:00:00',
            'last_login_on' => '2026-10-02', 'primary_access_ends_on' => '2028-11-01', 'primary_access_end' => 'delete']);
        $id = $this->restrict('users', $user->id);
        $this->retention();
        $fresh = $user->fresh();
        $this->assertNotNull($fresh?->disabled_at, 'gesperrt');
        $this->assertSame('Beliebig Muster', $fresh->name);

        $this->lift($id);
        $this->at('2028-12-01 03:00:00');
        $this->retention();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    /** Die Sperre macht aus dem Aussetzen kein Löschen. */
    public function test_zugang_der_schulgemeinde_wird_nach_dem_halten_ausgesetzt(): void
    {
        $this->core();
        $this->at('2028-11-01 03:00:00');
        $municipality = SendingMunicipality::factory()->create(['contact_email' => 'verwaltung@musterhausen.example']);
        $user = User::factory()->create(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipality->id, 'name' => 'Beliebig Muster', 'email' => 'verwaltung@musterhausen.example',
            'created_at' => '2026-10-01 10:00:00', 'last_login_on' => '2026-10-02', 'primary_access_ends_on' => '2028-11-01', 'primary_access_end' => 'pause']);
        $id = $this->restrict('users', $user->id);
        $this->retention();
        $this->retention();
        $fresh = $user->fresh();
        $this->assertNotNull($fresh?->disabled_at);
        $this->assertSame(['pause', '2028-11-01', 'Beliebig Muster'], [$fresh->primary_access_end, $fresh->primary_access_ends_on?->toDateString(), $fresh->name]);

        $this->lift($id);
        $this->at('2028-12-02 03:00:00');
        $this->retention();
        $fresh = $user->fresh();
        $this->assertNotNull($fresh?->primary_access_paused_at, 'ausgesetzt, nicht gelöscht');
        $this->assertNotSame('Beliebig Muster', $fresh->name);
    }

    /** Neue Einladung (#616): Das ersetzte Konto wartet ohne Adresse, bis der tägliche Lauf es löschen darf. */
    public function test_ersetztes_konto_der_schulgemeinde_wartet_auf_das_ende_der_einschraenkung(): void
    {
        $this->core();
        $this->at('2027-11-01 03:00:00');
        $municipality = SendingMunicipality::factory()->create(['contact_email' => 'verwaltung@musterhausen.example']);
        $user = User::factory()->create(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipality->id, 'email' => 'verwaltung@musterhausen.example',
            'created_at' => '2025-10-01 10:00:00', 'disabled_at' => '2027-10-01 03:00:00', 'primary_access_paused_at' => '2027-10-01 03:00:00']);
        $id = $this->restrict('users', $user->id);
        $accounts = app(AccountAdministration::class);
        $admin = User::factory()->create(['role' => 'admin']);
        [$new, $created, $replaced] = $accounts->primaryOffice($admin, $municipality, 'Neu Muster', 'verwaltung@musterhausen.example');
        $this->assertTrue($created);
        $this->assertSame($user->id, $replaced?->id);
        $accounts->eraseReplaced($admin, $replaced);
        $fresh = $user->fresh();
        $this->assertNotNull($fresh?->primary_access_paused_at);
        $this->assertNotSame($new->email, $fresh->email);

        $this->lift($id);
        $this->at('2028-10-02 03:00:00');
        $this->retention();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $new->id]);
    }

    public function test_unbestaetigtes_konto_wird_nach_der_frist_wenigstens_gesperrt(): void
    {
        $this->core();
        $user = User::factory()->create(['email_unconfirmed_since' => now(), 'last_login_on' => null]);
        $this->restrict('users', $user->id);
        $this->travel(31)->days();
        $this->assertSame(['deleted' => 0, 'failed' => 0], PrimaryStaff::purgeUnconfirmed());
        $this->assertNotNull($user->fresh()?->disabled_at);
    }

    /** Zwei Einschränkungen, die erste vor dem Fristablauf beendet: Das Aufräumen verkürzt die Nachfrist nicht. */
    public function test_aufraeumen_verkuerzt_die_nachfrist_der_schullaufbahn_nicht(): void
    {
        $this->core();
        $learner = Learner::factory()->create();
        $due = CarbonImmutable::parse('2027-09-10 00:00:00', 'Europe/Zurich');
        $this->at('2027-08-01 12:00:00');
        $first = $this->restrict('learners', $learner->id);
        $this->at('2027-08-10 12:00:00');
        $this->lift($first);
        $this->at('2027-08-30 12:00:00');
        $second = $this->restrict('learners', $learner->id);
        $this->at('2027-10-01 12:00:00');
        $this->lift($second);
        $this->at('2027-10-31 10:59:00');   // seit der Nacht gilt Winterzeit
        RestrictionHold::reconcile();
        $this->assertTrue(RestrictionHold::pending('learners', $learner->id, now(), $due));
        $this->at('2027-10-31 11:00:00');
        $this->assertFalse(RestrictionHold::pending('learners', $learner->id, now(), $due));
        RestrictionHold::reconcile();
        $this->assertDatabaseCount('restriction_periods', 0);
    }

    public function test_knopf_nennt_nur_eine_gemeinsame_zahl(): void
    {
        config(['registry.features.career' => false]);
        $this->core();
        $kid = $this->kid();
        $this->kid('Anderes');
        $this->restrict('transition_students', $kid->id);
        $this->at('2027-09-15 12:00:00');
        $this->signIn('admin');
        $this->delete('/verwaltung/einschulungen/'.$this->round->id.'/uebertrittsdaten', ['confirm' => true, 'archived' => true])
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'gelöscht: 1 Kinder. Zurückgestellt 1: Ein Verfahren') && ! str_contains($s, 'eingeschränkt'));
        $this->assertTrue($this->exists($kid));
        $this->assertStringNotContainsString('restricted', (string) DB::table('security_events')->where('action', 'transition_students.round_data_deleted')->value('details'));
    }

    public function test_mit_dem_kind_gehen_zeiten_und_eintrag_im_core(): void
    {
        $this->core();
        $kid = $this->kid();
        $this->restrict('transition_students', $kid->id);
        $kid->delete();
        $this->assertDatabaseCount('restriction_periods', 0);
        $this->assertDatabaseCount(ProcessingRestrictions::TABLE, 0);
    }
}
