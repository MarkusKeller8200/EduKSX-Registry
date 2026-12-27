<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Primar\DeliveryImportController;
use App\Http\Controllers\Verwaltung\ImportController;
use App\Models\AccessLink;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\ParentAccess;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Form\TransitionFormService;
use App\Transition\Import\ImportStarter;
use App\Transition\Manual\ManualEntry;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\RoundLock;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\ConfirmsPlanning;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\ParentOneTimeCodes;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Übertritt eröffnen und Ende des Zugangs (#510 Paket 1, KONZEPT-IDENT UT1, UT4, UT8, Auflagen 1506, 1508): eigene Aktionen mit
 * Protokoll, Zugang nur bei offener Einschulung und höchstens bis zum Beginn des Sek-Schuljahres. Alle Angaben sind erfunden.
 */
final class TransitionOpeningTest extends TestCase
{
    use ConfirmsPlanning, ParentAccessFixtures, ParentOneTimeCodes, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-12-31'])->save();
    }

    private function url(string $action = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.$action;
    }

    /** @return array<string, mixed> */
    private function data(int $year = 2027): array
    {
        return [
            'school_year_start' => $year, 'submission_due_on' => '2027-03-31', 'links_valid_until_on' => '2027-06-30',
            'lock_version' => $this->round->refresh()->lock_version,
        ];
    }

    private function office(): User
    {
        $municipality = SendingMunicipality::query()->findOrFail($this->class->sending_municipality_id);
        $office = User::factory()->withTwoFactor()->make(['email' => 'amt@beispielhausen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id]);
        $delivery->forceFill(['due_on' => '2027-07-25', 'invited_at' => now(), 'invited_user_id' => $office->id])->save();

        return $office;
    }

    private function asOffice(User $office): self
    {
        return $this->actingAs($office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    public function test_eroeffnen_nur_mit_recht_und_bestaetigung_und_protokolliert(): void
    {
        $this->round->forceFill(['status' => 'draft'])->save();
        $this->confirmPlanning($this->round);
        $data = ['confirm' => true, 'lock_version' => $this->round->lock_version];

        $this->signIn('editor');
        $this->post($this->url('/eroeffnen'), $data)->assertForbidden();

        $admin = $this->signIn('admin');
        $this->post($this->url('/eroeffnen'), ['lock_version' => $this->round->lock_version])->assertSessionHasErrors('confirm');
        $this->post($this->url('/eroeffnen'), ['confirm' => true, 'lock_version' => 99])->assertSessionHasErrors('open');
        $this->assertSame('draft', $this->round->refresh()->status->value);
        $this->post($this->url('/eroeffnen'), $data)->assertSessionHasNoErrors();
        $this->assertSame('open', $this->round->refresh()->status->value);

        $event = DB::table('security_events')->where('action', 'round.opened')->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertStringContainsString($this->round->id, (string) json_encode($event));
        $this->assertStringNotContainsString($this->round->name, (string) json_encode($event, JSON_UNESCAPED_UNICODE));

        $this->post($this->url('/eroeffnen'), ['confirm' => true, 'lock_version' => $this->round->lock_version])->assertSessionHasErrors('open');
        $this->post($this->url('/wieder-oeffnen'), ['confirm' => true, 'lock_version' => $this->round->lock_version])->assertSessionHasErrors('reopen');
        $this->assertSame(1, DB::table('security_events')->whereIn('action', ['round.opened', 'round.reopened'])->count());
    }

    /** UT4, Entscheid E3: Das Sekretariat eröffnet und schliesst allein ab, erhält aber nicht die übrigen Rechte der Leitung. */
    public function test_sekretariat_eroeffnet_und_schliesst_ab(): void
    {
        $this->round->forceFill(['status' => 'draft'])->save();
        $this->confirmPlanning($this->round);
        $url = '/verwaltung/einschulungen/'.$this->round->id;
        $send = fn (string $action, array $more = []) => $this->post($url.'/'.$action, ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version] + $more);
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            foreach (['eroeffnen', 'abschliessen', 'wieder-oeffnen'] as $action) {
                $send($action)->assertForbidden();
            }
        }
        $this->signIn('secretariat');
        foreach ([['eroeffnen', [], 'open'], ['abschliessen', [], 'closed'], ['wieder-oeffnen', ['reason' => 'correction'], 'open']] as [$action, $more, $status]) {
            $send($action, $more)->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($status, $this->round->refresh()->status->value);
        }
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', [])->assertForbidden();
    }

    public function test_kein_weg_zurueck_und_schuljahr_nach_dem_eroeffnen_fest(): void
    {
        $this->signIn('admin');
        $this->put($this->url(), $this->data() + ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame('open', $this->round->refresh()->status->value);

        $this->put($this->url(), $this->data(2028))->assertSessionHasErrors('school_year_start');
        $this->assertSame(2027, $this->round->refresh()->school_year_start);

        $this->round->forceFill(['status' => 'draft'])->save();
        $this->put($this->url(), $this->data(2028))->assertSessionHasNoErrors();
        $this->assertSame(2028, $this->round->refresh()->school_year_start);
    }

    public function test_nach_beginn_des_sek_schuljahres_nicht_mehr_eroeffnen(): void
    {
        $this->round->forceFill(['status' => 'draft'])->save();
        $this->travelTo('2027-08-01 00:00:00');
        $this->signIn('admin');
        $this->post($this->url('/eroeffnen'), ['confirm' => true, 'lock_version' => $this->round->lock_version])->assertSessionHasErrors('open');
        $this->assertSame('draft', $this->round->refresh()->status->value);
    }

    /** Grenzen wie in EduKSX-Ident (KONZEPT-IDENT UT15). */
    public function test_schuljahr_hoechstens_zwei_jahre_voraus(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->signIn('admin');
        $this->round->forceFill(['status' => 'draft', 'school_year_start' => 2029, 'links_valid_until_on' => '2029-06-30'])->save();
        $this->confirmPlanning($this->round);
        $open = fn () => $this->post($this->url('/eroeffnen'), ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version]);
        $open()->assertSessionHasErrors('open');
        $this->assertSame('draft', $this->round->refresh()->status->value);
        $this->travelTo('2027-01-01 00:00:00');
        $this->signIn('admin');
        $open()->assertSessionHasNoErrors();
        $this->assertSame('open', $this->round->refresh()->status->value);

        $this->travelTo('2029-07-31 23:59:59');
        $this->assertTrue($this->round->schoolYearOpenable());
        $this->travelTo('2029-08-01 00:00:00');
        $this->assertFalse($this->round->schoolYearOpenable());
    }

    public function test_primar_verwaltung_hat_nur_bei_offener_einschulung_zugang(): void
    {
        $office = $this->office();
        $paths = [route('primar.kinder', $this->round, false), route('primar.klassen', $this->round, false), route('primar.import.create', $this->round, false)];

        foreach ([['open', '2027-07-31 23:59:00', true], ['open', '2027-08-01 00:00:00', false], ['draft', '2027-02-01 10:00:00', false], ['closed', '2027-02-01 10:00:00', false]] as [$status, $time, $allowed]) {
            $this->round->forceFill(['status' => $status])->save();
            $this->travelTo($time);
            $this->asOffice($office);
            $this->get('/primar')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('deliveries', $allowed ? 1 : 0));
            foreach ($paths as $path) {
                $this->assertSame($allowed ? 200 : 404, $this->get($path)->status(), $status.' '.$time.' '.$path);
            }
        }
    }

    public function test_link_der_lehrperson_endet_auch_in_der_laufenden_sitzung(): void
    {
        $this->travelTo('2027-07-31 23:50:00');
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk();

        // Sitzung und Link wären noch gültig
        $this->travelTo('2027-08-01 00:00:00');
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    public function test_eltern_nur_bei_offener_einschulung(): void
    {
        $student = $this->student->refresh();
        $this->assertTrue(ParentAccessService::studentOpen($student));
        $this->travelTo('2027-08-01 00:00:00');
        $this->assertFalse(ParentAccessService::studentOpen($student));
        $this->travelTo('2027-02-01 10:00:00');
        $student->round->forceFill(['status' => 'draft'])->save();
        $this->assertFalse(ParentAccessService::studentOpen($student));
    }

    public function test_einladen_der_gemeinde_erst_nach_dem_eroeffnen(): void
    {
        $this->round->forceFill(['status' => 'draft'])->save();
        $this->signIn('admin');
        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page->where('round', null));
        $this->post($this->url('/gemeinden/'.$this->class->sending_municipality_id.'/einladung'), [
            'name' => 'Petra Muster', 'email' => 'petra@beispielhausen.example', 'due_on' => '2027-03-01',
        ])->assertSessionHasErrors('delivery');
        $this->assertSame(0, MunicipalityDelivery::query()->count());
        Mail::assertNothingSent();
    }

    public function test_seite_zeigt_ende_des_zugangs(): void
    {
        $this->signIn('reader');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.access_ends_on', '2027-08-01')->where('round.access_ended', false));
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->travelTo('2027-08-01 00:00:00');
        $this->signIn('reader');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('round.access_ended', true));
    }

    public function test_klassen_eines_offenen_uebertritts_im_protokoll(): void
    {
        $new = TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => 'Geheimname 6x']);
        $new->forceFill(['name' => 'Geheimname 6y'])->save();
        $new->delete();
        $events = DB::table('security_events')->whereIn('action', ['round.class_added', 'round.class_removed', 'round.class_moved'])
            ->get()->filter(fn (object $e): bool => str_contains((string) json_encode($e), $new->id));
        $this->assertSame(['round.class_added', 'round.class_removed'], $events->pluck('action')->sort()->values()->all());
        $this->assertStringNotContainsString('Geheimname', (string) json_encode($events));

        // vorbereitet: kein Eintrag; verworfene Änderung: kein Eintrag
        $before = DB::table('security_events')->where('action', 'round.class_added')->count();
        try {
            DB::transaction(function (): void {
                TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6v']);
                throw new \RuntimeException('verworfen');
            });
        } catch (\RuntimeException) {
        }
        $this->round->forceFill(['status' => 'draft'])->save();
        TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6w']);
        $this->assertSame($before, DB::table('security_events')->where('action', 'round.class_added')->count());
    }

    public function test_laufende_sitzung_der_eltern_endet_mit_dem_enddatum(): void
    {
        $this->travelTo('2027-07-31 23:40:00');
        $this->createGuardians();
        $this->signInParent();
        $this->get('/eltern/uebersicht')->assertOk();

        $this->travelTo('2027-08-01 00:00:00');
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_abfrage_und_einzelpruefung_stimmen_ueberein(): void
    {
        TransitionRound::factory()->open()->create(['school_year_start' => 2028]);
        TransitionRound::factory()->create(['school_year_start' => 2029]);
        foreach (['2027-07-31 23:59:59', '2027-08-01 00:00:00', '2028-08-01 00:00:00'] as $time) {
            $this->travelTo($time);
            $this->assertSame(
                TransitionRound::query()->get()->filter(fn (TransitionRound $r): bool => $r->isAccessible())->pluck('id')->sort()->values()->all(),
                TransitionRound::query()->accessible()->pluck('id')->sort()->values()->all(), $time);
        }
    }

    public function test_verschobener_stichtag_verlaengert_den_zugang_nicht(): void
    {
        $this->assertSame('2027-08-01', $this->round->refresh()->access_ends_on?->toDateString());
        foreach (['12-31' => '2027-08-01', '06-01' => '2027-06-01'] as $cutoff => $end) {
            app(Settings::class)->set(['school_year.cutoff' => $cutoff]);
            $round = TransitionRound::query()->findOrFail($this->round->id);
            $this->assertSame($end, $round->accessEndsAt()->toDateString());
            foreach (['-1 minute' => true, '+0 minutes' => false] as $shift => $open) {
                $this->travelTo($round->accessEndsAt()->modify($shift));
                $this->assertSame($open, $round->isAccessible(), $cutoff.$shift);
                $this->assertSame($open, TransitionRound::query()->accessible()->whereKey($round->id)->exists(), $cutoff.$shift);
            }
        }
    }

    public function test_schreiben_prueft_die_einschulung_in_der_transaktion(): void
    {
        // Die Modelle kennen noch den offenen Stand, in der Datenbank ist inzwischen abgeschlossen
        $office = $this->office();
        $delivery = MunicipalityDelivery::query()->with('round')->firstOrFail();
        $student = $this->student->refresh()->load('round');
        $class = $this->class->refresh()->load('round');
        $teacher = $this->teacher->refresh();
        $run = new ImportRun(['transition_round_id' => $this->round->id]);
        $file = (string) tempnam(sys_get_temp_dir(), 'liste');
        file_put_contents($file, "Nachname;Vorname\nMuster;Mia\n");
        DB::table('transition_rounds')->where('id', $this->round->id)->update(['status' => 'closed', 'closed_at' => now()]);

        $writes = [
            fn () => app(ManualEntry::class)->write($office, $delivery, fn () => $this->fail('Schreiben trotz Abschluss')),
            fn () => app(TransitionFormService::class)->save($student, [], 0),
            fn () => app(TransitionFormService::class)->submit($student, 0),
            fn () => app(InvitationService::class)->issue($class, $teacher),
            fn () => (fn () => $this->lockRound($run))->call(app(ImportController::class)),
            fn () => (fn () => $this->lockRound($run))->call(app(DeliveryImportController::class)),
            fn () => app(ImportStarter::class)->start($class->round, $delivery->municipality, $file, null),
            fn () => app(ConversationWaivers::class)->waive($student, new ParentAccess),
            fn () => RoundLock::assertAccessible($this->round->id),
        ];
        foreach ($writes as $i => $write) {
            try {
                $write();
                $this->fail('Kein Abbruch bei '.$i);
            } catch (ValidationException|\InvalidArgumentException|NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, AccessLink::query()->count());
        $this->assertSame(0, ImportRun::query()->count());
        unlink($file);
    }

    public function test_wiederoeffnen_nach_dem_enddatum_gibt_keinen_zugang(): void
    {
        $token = $this->inviteTeacher();
        $this->round->refresh()->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->travelTo('2027-09-01 10:00:00');
        $this->flushSession();
        $this->signIn('admin');
        $this->post($this->url('/wieder-oeffnen'), ['confirm' => true, 'reason' => 'correction', 'lock_version' => $this->round->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('open', $this->round->refresh()->status->value);
        $this->assertFalse($this->round->isAccessible());
        $this->post('/uebertritt/einladung', ['token' => $token])->assertSessionHasErrors('token');
    }

    public function test_verschobene_klasse_nennt_beide_gemeinden(): void
    {
        $class = TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6z']);
        $old = $class->sending_municipality_id;
        $school = SendingSchool::factory()->create(['sending_municipality_id' => SendingMunicipality::factory()->create()->id]);
        $class->forceFill(['sending_school_id' => $school->id])->save();
        $details = (string) json_encode(DB::table('security_events')->where('action', 'round.class_moved')->sole());
        $this->assertStringContainsString($old, $details);
        $this->assertStringContainsString($school->sending_municipality_id, $details);
    }
}
