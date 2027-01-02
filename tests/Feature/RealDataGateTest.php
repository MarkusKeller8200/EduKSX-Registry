<?php

namespace Tests\Feature;

use App\Approvals\RealDataGate;
use App\Approvals\SchoolApprovals;
use App\Auth\TwoFactor;
use App\Documents\DocumentMarkup;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\OperatingContractDocument;
use App\Documents\OperatingContractFields;
use App\Documents\PriorCheckDocument;
use App\Documents\PriorCheckFields;
use App\Http\Middleware\RealDataLock;
use App\Mail\Templates\MailTemplates;
use App\Models\ImportRun;
use App\Models\Learner;
use App\Models\OperatingContract;
use App\Models\OperatingContractPerson;
use App\Models\PaperScan;
use App\Models\PriorCheck;
use App\Models\SchoolApproval;
use App\Models\SecondTalkTeacher;
use App\Models\SendingMunicipality;
use App\Models\SendingSchoolHead;
use App\Models\TransitionGuardian;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Models\User;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Vorgaben vor echten Daten: Vorabkontrolle, Bestätigungen und Sperre (#1070, AD123, Auflagen 2666–2675). */
final class RealDataGateTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/admin/vorabkontrolle';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-04 10:00:00');
        config(['registry.parents.enabled' => false, 'registry.parent_mail.enabled' => false, 'registry.features' => array_map(fn (): bool => false, config('registry.features'))]);
    }

    /** Wie auf PROD: Die Umgebung heisst nicht local, testing oder staging. */
    private function production(): void
    {
        $this->app['env'] = 'production';
        // ausserhalb von «testing» prüft Laravel das CSRF-Token
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /**
     * @param  array<string, string>  $change
     * @return array<string, mixed>
     */
    private function input(array $change = []): array
    {
        $details = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $details[$key] = match ($field['type']) {
                PriorCheckFields::FUNCTION => 'off',
                PriorCheckFields::CAPTURE => $key === 'vk_d_konfession' ? 'omit' : 'capture',
                default => $field['example'],
            };
        }

        return ['details' => $change + $details, 'lock_version' => PriorCheck::current()->lock_version];
    }

    private function documents(): void
    {
        app(Settings::class)->set(['school.name' => 'Sekundarschule Musterhausen', 'school.street' => 'Musterweg 1', 'school.locality' => '8888 Musterhausen'], null);
        OperatingContract::query()->create(['providers' => OperatingContract::SCHOOL, 'details' => array_map(fn (array $field): string => $field['example'], OperatingContractFields::FIELDS)]);
        foreach (array_keys(OperatingContractPerson::TASKS) as $task) {
            OperatingContractPerson::query()->create(['task' => $task, 'name' => 'Kim Muster', 'phone' => '044 000 00 01']);
        }
        SendingMunicipality::factory()->create(['name' => 'Musterdorf']);
        PriorCheck::current()->fill(['details' => $this->input()['details']])->save();
    }

    private function confirm(string $subject): void
    {
        $this->put('/admin/einstellungen/bestaetigungen/'.$subject, [
            'approved_by' => 'school_board', 'approved_on' => '2027-01-04', 'reference' => 'Beschluss 1', 'statement' => true,
            'text_hash' => $subject === SchoolApprovals::CONTRACT_SIGNED ? OperatingContractDocument::partiesHash() : PriorCheckDocument::scopeHash(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull(SchoolApprovals::valid($subject));
    }

    public function test_vorlage_und_felder_stimmen_ueberein(): void
    {
        $key = DocumentTemplateCatalog::PRIOR_CHECK;
        $text = DocumentTemplateCatalog::get($key)['body'] ?? '';
        $this->assertSame([], MailTemplates::unknown($text, DocumentTemplateCatalog::placeholders($key)));
        $this->assertNull(DocumentTemplates::problem($key, $text));
        $this->assertSame([], DocumentTemplates::openPoints($text));
        $this->assertDoesNotMatchRegularExpression('/b(ü|ue)lach|@|\b0\d\d \d{3}|ß|infomaniak|cloudflare|github|1password|anthropic/iu', $text.json_encode(PriorCheckFields::all(), JSON_UNESCAPED_UNICODE));
        foreach ([...PriorCheckFields::placeholders(), ...PriorCheckFields::CONTRACT] as $name) {
            $this->assertStringContainsString('{'.$name.'}', $text, $name.' wird abgefragt, steht aber nicht im Dokument');
        }
        $this->assertSame([], DocumentTemplates::missing($text, DocumentTemplates::exampleValues($key)));
        $this->assertSame(1, array_count_values(array_column(DocumentMarkup::parse($text), 'type'))[DocumentMarkup::SIGNATURES]);
        $this->signIn();
        $this->assertStringStartsWith('%PDF', (string) $this->get('/admin/mail/dokumente/'.$key.'/vorschau.pdf')->assertOk()->getContent());
    }

    public function test_vorabkontrolle_speichern_und_dokument(): void
    {
        foreach (['secretariat', 'school_head'] as $role) {
            $this->signIn($role);
            foreach ([self::PAGE, '/admin/vorgaben', self::PAGE.'/vorabkontrolle.pdf'] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->signIn();
        $this->get(self::PAGE)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/vorabkontrolle')
            ->where('saved', false)->where('values.vk_g_ahv', PriorCheckFields::DATA['ahv'][1])->where('values.vk_f_eltern', '')
            ->where('problems.missing', fn ($missing): bool => collect($missing)->contains('Firma (Betriebsvertrag)') && collect($missing)->contains('Konfession')));

        $this->documents();
        $this->put(self::PAGE, $this->input(['vk_freitext' => "Keine Diagnosen.\nKeine Dritten.", 'vk_f_eltern' => 'used', 'vk_eigene' => 'Online-Zugang: eigener Ablauf.']))->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $values = PriorCheckDocument::values();
        $this->assertSame('genutzt', $values['vk_f_eltern']);
        $this->assertSame(PriorCheckFields::OMITTED, $values['vk_angabe_konfession']);
        $this->assertSame('Musterdorf', $values['vk_gemeinden']);
        $this->assertTrue(PriorCheckDocument::complete());
        $this->put(self::PAGE, $this->input(['vk_f_eltern' => 'used']))->assertSessionHasNoErrors();
        $this->assertSame(['Eigene Themen: Online-Zugang für Eltern beschreiben'], PriorCheckDocument::problems()['missing']);
        foreach (['pdf' => '%PDF', 'docx' => 'PK'] as $format => $start) {
            $this->assertStringStartsWith($start, (string) $this->get(self::PAGE.'/vorabkontrolle.'.$format)->assertOk()->getContent());
        }
        $raw = json_encode([DB::table('prior_checks')->get(), DB::table('data_changes')->get(), DB::table('security_events')->get()]);
        $this->assertStringNotContainsString('Diagnosen', (string) $raw);
        $this->assertDatabaseHas('security_events', ['action' => 'prior_check.updated']);

        // veralteter Stand, falsche Auswahl, erfassen ohne Begründung
        $this->put(self::PAGE, ['lock_version' => 0] + $this->input())->assertSessionHasErrors('check');
        $this->put(self::PAGE, $this->input(['vk_f_eltern' => 'x']))->assertSessionHasErrors('details.vk_f_eltern');
        $this->put(self::PAGE, $this->input(['vk_d_konfession' => 'capture', 'vk_g_konfession' => '']))->assertSessionHasNoErrors();
        $this->assertSame(['Konfession'], PriorCheckDocument::problems()['missing']);

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()]);
        $version = PriorCheck::current()->lock_version;
        $this->put(self::PAGE, $this->input());
        $this->assertSame($version, PriorCheck::current()->lock_version);
    }

    public function test_bestaetigung_erst_mit_vollstaendigen_dokumenten_und_nur_ganze_administration(): void
    {
        $this->signIn();
        foreach (RealDataGate::REQUIRED as $subject) {
            $this->put('/admin/einstellungen/bestaetigungen/'.$subject, ['approved_by' => 'school_board', 'approved_on' => '2027-01-04', 'reference' => 'x', 'statement' => true, 'text_hash' => $subject === SchoolApprovals::CONTRACT_SIGNED ? OperatingContractDocument::partiesHash() : PriorCheckDocument::scopeHash()])
                ->assertSessionHasErrors('text_hash');
        }
        $this->assertSame(0, SchoolApproval::query()->count());
        $this->get('/admin/vorgaben')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/vorgaben')->count('steps', 5)
            ->where('steps.0.state', 'open')->where('applies', false)->where('fulfilled', false)->where('preparation.ends_on', '2027-01-18'));
    }

    /** @return array<string, array{class-string}> */
    public static function children(): array
    {
        return ['Kind' => [TransitionStudent::class], 'Eltern' => [TransitionGuardian::class], 'Angaben' => [TransitionStudentDetail::class], 'Schullaufbahn' => [Learner::class], 'Import' => [ImportRun::class], 'Scan' => [PaperScan::class]];
    }

    /** @param  class-string  $model */
    #[DataProvider('children')]
    public function test_modelle_zu_lernenden_sind_gesperrt(string $model): void
    {
        $this->production();
        try {
            (new $model)->save();
            $this->fail('Nicht gesperrt.');
        } catch (ValidationException $e) {
            $this->assertSame(RealDataGate::CHILDREN, $e->errors()[RealDataGate::KEY][0]);
        }
    }

    public function test_freigabe_rueckzug_und_geaenderte_funktion(): void
    {
        $this->signIn();
        $this->documents();
        $this->production();
        $this->assertTrue(RealDataGate::childrenBlocked());
        foreach (RealDataGate::REQUIRED as $subject) {
            $this->assertTrue(RealDataGate::childrenBlocked());
            $this->confirm($subject);
        }
        $this->assertFalse(RealDataGate::childrenBlocked());
        $this->get('/admin/vorgaben')->assertInertia(fn (AssertableInertia $page) => $page->where('fulfilled', true)->where('realData', null));

        // andere Worte ändern nichts, eine andere Funktion schon
        $this->put(self::PAGE, $this->input(['vk_freitext' => 'Anders formuliert.']))->assertSessionHasNoErrors();
        $this->assertFalse(RealDataGate::childrenBlocked());
        $this->put(self::PAGE, $this->input(['vk_f_eltern' => 'used', 'vk_eigene' => 'Online-Zugang: eigener Ablauf.']))->assertSessionHasNoErrors();
        $this->assertTrue(RealDataGate::childrenBlocked());
        $this->confirm(SchoolApprovals::PRIOR_CHECK);
        $this->confirm(SchoolApprovals::CONDITIONS_MET);
        $this->assertFalse(RealDataGate::childrenBlocked());

        $this->delete('/admin/einstellungen/bestaetigungen/'.SchoolApprovals::CONTRACT_SIGNED)->assertRedirect();
        $this->assertTrue(RealDataGate::childrenBlocked());
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('realData.link', true)->where('realData.contract_signed', false));
    }

    public function test_mitarbeitende_vierzehn_tage_dann_gesperrt(): void
    {
        $this->signIn();
        $this->production();
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('realData.ends_on', '2027-01-18')->where('realData.staff_blocked', false));
        $this->travelTo('2027-01-18 20:00:00');
        $this->assertFalse(RealDataGate::staffBlocked());
        User::factory()->create();

        $this->travelTo('2027-01-19 08:00:00');
        foreach ([TransitionTeacher::class, SendingSchoolHead::class, SecondTalkTeacher::class, TransitionLeadInvitation::class, User::class] as $model) {
            try {
                (new $model)->forceFill(['email' => 'kim@musterhausen.example'])->save();
                $this->fail($model.' nicht gesperrt.');
            } catch (ValidationException $e) {
                $this->assertSame(RealDataGate::STAFF, $e->errors()[RealDataGate::KEY][0]);
            }
        }
        $this->assertInstanceOf(User::class, RealDataGate::forServerCommand(fn () => User::factory()->create()));
        $this->assertTrue(RealDataGate::staffBlocked());

        $this->app['env'] = 'testing';
        $this->flushSession();
        $this->signIn();
        $this->documents();
        $this->confirm(SchoolApprovals::CONTRACT_SIGNED);
        $this->production();
        $this->assertFalse(RealDataGate::staffBlocked());
        $this->assertTrue(RealDataGate::childrenBlocked());
    }

    public function test_seiten_zu_bestehenden_lernenden_nehmen_nichts_an(): void
    {
        $this->signIn();
        $this->production();
        $this->post('/verwaltung/schullaufbahn', [])->assertSessionHasErrors(RealDataGate::KEY);
        $this->postJson('/verwaltung/schullaufbahn')->assertUnprocessable()->assertJsonValidationErrors(RealDataGate::KEY);
        $this->post('/eltern/angaben/bestaetigen')->assertSessionHasErrors(RealDataGate::KEY);
    }

    public function test_vertragsende_parteien_und_eingeschaltete_funktion_sperren_wieder(): void
    {
        $this->signIn();
        $this->documents();
        foreach (RealDataGate::REQUIRED as $subject) {
            $this->confirm($subject);
        }
        $this->production();
        $this->assertFalse(RealDataGate::childrenBlocked());

        // eingeschaltet, obwohl die Vorabkontrolle «aus» sagt
        config(['registry.parents.enabled' => true]);
        $this->travel(6)->seconds();
        $this->assertTrue(RealDataGate::childrenBlocked());
        $this->assertStringContainsString('Online-Zugang für Eltern', (string) SchoolApprovals::incomplete(SchoolApprovals::PRIOR_CHECK));
        config(['registry.parents.enabled' => false]);
        $this->assertFalse(RealDataGate::childrenBlocked());

        $contract = OperatingContractDocument::contract();
        $contract->fill(['ends_on' => '2027-01-04'])->save();
        $this->assertFalse(RealDataGate::childrenBlocked());
        $contract->fill(['ends_on' => '2027-01-03'])->save();
        $this->assertTrue(RealDataGate::childrenBlocked());
        $this->assertSame(SchoolApprovals::CONTRACT_ENDED, SchoolApprovals::incomplete(SchoolApprovals::CONTRACT_SIGNED));
        $contract->fill(['ends_on' => null, 'details' => ['firma' => 'Andere Firma'] + $contract->details])->save();
        $this->assertTrue(RealDataGate::childrenBlocked());
    }

    public function test_berichtigung_widerruf_und_erstes_konto_trotz_sperre(): void
    {
        $student = TransitionStudent::factory()->create();
        PriorCheck::query()->delete();
        $this->production();
        $guardian = RealDataGate::forCorrection(fn () => TransitionGuardian::query()->create(['transition_student_id' => $student->id, 'position' => 1, 'authority' => 'parental', 'relationship_type' => 'guardian', 'last_name' => 'Muster', 'first_name' => 'Kim']));
        $this->assertTrue($guardian->exists);
        $this->assertSame(0, PriorCheck::query()->count());
        RealDataGate::forServerCommand(fn () => User::factory()->create());
        $this->assertSame(1, PriorCheck::query()->count());

        // Freigabe erteilen ist gesperrt, aufheben nicht
        $this->put('/eltern/angaben/freigabe', ['share' => true])->assertSessionHasErrors(RealDataGate::KEY);
        $this->flushSession();
        $this->put('/eltern/angaben/freigabe', ['share' => false])->assertSessionDoesntHaveErrors(RealDataGate::KEY);
    }

    /** Neue Adresse, die etwas schreibt: gesperrt, als Ausnahme benannt oder hier als «ohne Angaben zu Lernenden und Eltern» eingetragen. */
    public function test_jede_schreibende_route_ist_zugeteilt(): void
    {
        $free = [
            'admin.*', 'demo.*', 'testmodus.*', 'eduksx.access.*', 'eduksx.events', 'storage.*', 'webhooks.deepsign', 'mail-preview',
            'logout', 'login.*', 'account.confirm.store', 'ident.*', 'password.setup.store', 'two-factor.confirm', 'step-up.verify', 'factor-link.store', 'emergency.check',
            'eltern.link', 'eltern.logout', 'eltern.address.confirm', 'eltern.code.*', 'eltern.invitation.verify', 'eltern.one-time-code.redeem', 'eltern.mail-preview',
            'primar.abschliessen', 'primar.klassen.*', 'primar.lehrpersonen.*', 'primar.schulhaeuser.*', 'primar.schulleitungen.*', 'primar.gemeinde.*', 'primar.listen.*',
            'uebertritt.logout', 'uebertritt.code.*', 'uebertritt.invitation', 'uebertritt.slots.*', 'uebertritt.class.choose', 'uebertritt.calendar-feed.update', 'uebertritt.schedule.subscribe', 'uebertritt.mail-preview',
            'verwaltung.runden.*', 'verwaltung.abschluss.transfer.confirm', 'verwaltung.lieferungen.*', 'verwaltung.schulhaus-regeln.*', 'verwaltung.leitungen.*', 'verwaltung.sek-klassen.*',
            'verwaltung.formulare.*', 'verwaltung.halt.kennung', 'verwaltung.einladungen.store', 'verwaltung.klassen.remind', 'verwaltung.klassen.deadline', 'verwaltung.klassen.beilage.*', 'verwaltung.lehrpersonen.email', 'verwaltung.rechte.freigabe.*',
            'verwaltung.rechtsgrundlagen.*', 'verwaltung.schulen.*', 'verwaltung.terminplan.abo', 'verwaltung.uebertritt-zugaenge.*', 'verwaltung.vorschlaege.*', 'verwaltung.second_talk_requests.done', 'verwaltung.second_talk_teachers.update', 'verwaltung.zugaenge.*',
        ];
        $missing = $names = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $names[] = $name;
            $method = array_values(array_intersect($route->methods(), ['POST', 'PUT', 'PATCH']))[0] ?? null;
            // Weiterleitungen nehmen jede Methode an und schreiben nichts
            if ($method === null || in_array('GET', $route->methods(), true) || RealDataLock::covers($method, $route) || Str::is([...RealDataLock::ALLOWED, ...$free], $name)) {
                continue;
            }
            $missing[] = $name ?: $route->uri();
        }
        $this->assertSame([], $missing, 'Schreibt Angaben zu Lernenden oder Eltern? Dann in RealDataLock::BLOCKED, sonst hier eintragen.');
        foreach ([...RealDataLock::BLOCKED, ...RealDataLock::ALLOWED, ...$free] as $pattern) {
            $this->assertNotEmpty(array_filter($names, fn (string $name): bool => Str::is($pattern, $name)), $pattern.' trifft keine Route');
        }
        foreach (['verwaltung.kinder.not-entering', 'verwaltung.kinder.ssn', 'eltern.details.report', 'verwaltung.parent_reports.accept', 'verwaltung.parent_reports.discard_submission', 'uebertritt.parents.discard-submission'] as $name) {
            $this->assertFalse(RealDataLock::covers('POST', Route::getRoutes()->getByName($name)), $name);
        }
        foreach (['verwaltung.parent_reports.accept_second', 'verwaltung.parent_reports.confirm_submission', 'uebertritt.parents.confirm-submission', 'eltern.details.second', 'uebertritt.student.update', 'primar.escola.load', 'verwaltung.escola.transfer'] as $name) {
            $this->assertTrue(RealDataLock::covers('POST', Route::getRoutes()->getByName($name)), $name);
        }
    }
}
