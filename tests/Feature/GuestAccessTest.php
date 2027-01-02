<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\AccessController as ParentLoginController;
use App\Jobs\SendParentMail;
use App\Jobs\SendTeacherCode;
use App\Mail\OneTimeCodeMail;
use App\Mail\ParentAccessMail;
use App\Mail\ParentOneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\User;
use App\Retention\Categories\AccessLinkCategory;
use App\Retention\RetentionCount;
use App\Support\Organization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use App\Transition\Calendar\TeacherSubscriptions;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Process\NotEnteringService;
use App\Transition\RestoreHold;
use App\Transition\RoundClosing;
use App\Transition\RoundStatus;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\GuestAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\GuestSessions;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Zugang ohne Konto über eduksx/core (#440): Auflagen der Datenschutzprüfung für Klassenlehrpersonen und Eltern. Die Regeln der Registry
 * gelten vor jedem Schritt im Core. Nur erfundene Daten.
 */
final class GuestAccessTest extends TestCase
{
    use GuestSessions, ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const INVALID_LINK = 'Dieser Link ist nicht mehr gültig. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.';

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000d4';

    private const MIGRATION = 'migrations/2027_01_02_210000_link_accesses_to_guest_access.php';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
    }

    private function access(?TransitionGuardian $guardian = null): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', ($guardian ?? $this->mother)->id)->sole();
    }

    private function link(): AccessLink
    {
        return AccessLink::query()->where('transition_class_id', $this->class->id)->whereNull('revoked_at')->sole();
    }

    private function lastLinkToken(): string
    {
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);

        return self::fragmentToken($mail->link);
    }

    /** Gilt die Sitzung des Core noch? */
    private function running(string $sessionId): bool
    {
        return GuestAccess::session($sessionId, Organization::id()) !== null;
    }

    private function forgetUser(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }

    private function assertForgotten(string $guestId, string $message = ''): void
    {
        $this->assertSame(0, DB::table('guest_accesses')->where('id', $guestId)->count(), $message);
        foreach (['guest_access_codes', 'guest_access_sessions', 'guest_access_steps'] as $table) {
            $this->assertSame(0, DB::table($table)->where('guest_access_id', $guestId)->count(), trim($message.' '.$table));
        }
    }

    // ── 1 Regeln der Registry vor jedem Schritt: Eltern ──────────────────────────────────────────────────────────────

    /** @return array<string, array{string}> */
    public static function parentBlocks(): array
    {
        return array_map(fn (string $reason): array => [$reason], [
            'kein Elternzugang' => 'no_access', 'widerrufen' => 'revoked', 'gesperrt' => 'locked', 'nicht berechtigt' => 'authority',
            'keine Zustellung' => 'no_delivery', 'neue Adresse' => 'email', 'nicht eintretend' => 'not_entering',
            'Einschulung abgeschlossen' => 'closed', 'Einschulung gehalten' => 'held',
        ]);
    }

    /** Nur der Stand der Registry ändert sich, der Core weiss nichts davon. */
    private function blockParent(string $reason): void
    {
        match ($reason) {
            'no_access' => $this->access()->forceFill(['no_access_at' => now()])->save(),
            'revoked' => $this->access()->forceFill(['revoked_at' => now()])->save(),
            'locked' => $this->access()->forceFill(['locked_at' => now()])->save(),
            'authority' => $this->mother->forceFill(['authority' => GuardianAuthority::None])->save(),
            'no_delivery' => $this->mother->forceFill(['no_delivery_at' => now()])->save(),
            'email' => $this->mother->forceFill(['email' => 'erika.neu@eltern.example'])->save(),
            'not_entering' => $this->student->forceFill(['not_entering_at' => now()])->save(),
            'closed' => $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save(),
            'held' => $this->assertSame(1, RestoreHold::hold()),
            default => $this->fail($reason),
        };
        $core = DB::table('guest_accesses')->where('id', $this->access()->guest_access_id)->first(['revoked_at', 'locked_at']);
        $this->assertSame([null, null], [$core?->revoked_at, $core?->locked_at], 'der Core kennt den Grund nicht');
    }

    #[DataProvider('parentBlocks')]
    public function test_eltern_schritt_1_gleiche_meldung_wie_falscher_code_und_keine_mail(string $reason): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => self::paperCode()])->assertSessionHasErrors('code');
        $wrong = session('errors')->first('code');
        $this->assertSame(ParentLoginController::FAILED, $wrong);

        $this->blockParent($reason);
        $this->flushSession();
        $this->post('/eltern', ['token' => $token])->assertRedirect('/eltern/code');
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors(['code' => $wrong]);
        $this->assertNull(session(ParentSession::CHALLENGE));
        $this->assertNull($this->openOneTimeCode($this->access()->guest_access_id));
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
        $this->assertFalse(EmailDispatch::query()->where('message_type', SendParentMail::ONE_TIME_CODE)->exists());
    }

    #[DataProvider('parentBlocks')]
    public function test_eltern_eingereihter_auftrag_sendet_nichts_mehr(string $reason): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        Queue::fake();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $code])->assertRedirect('/eltern/einmalcode');
        /** @var SendParentMail $job */
        $job = Queue::pushed(SendParentMail::class)->sole();

        $this->blockParent($reason);
        $job->handle();
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
        $dispatch = EmailDispatch::query()->findOrFail($job->dispatchId);
        $this->assertSame('failed', $dispatch->status);
        $this->assertStringStartsWith('skipped_', (string) $dispatch->error_code);
    }

    #[DataProvider('parentBlocks')]
    public function test_eltern_gesendeter_einmalcode_oeffnet_keine_sitzung(string $reason): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $code])->assertRedirect('/eltern/einmalcode');
        $mailed = $this->lastOneTimeCode();

        $this->blockParent($reason);
        $this->post('/eltern/einmalcode', ['code' => $mailed])->assertSessionHasErrors(['code' => ParentLoginController::ONE_TIME_FAILED]);
        $this->assertSame(0, DB::table('guest_access_sessions')->count());
        $this->assertNull(session(ParentSession::KEY));
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    #[DataProvider('parentBlocks')]
    public function test_eltern_laufende_sitzung_endet_bei_der_naechsten_anfrage(string $reason): void
    {
        $this->signInParent();
        $this->get('/eltern/uebersicht')->assertOk();
        $guest = session(ParentSession::KEY)['guest'];
        $this->assertTrue($this->running($guest));

        $this->blockParent($reason);
        if ($reason === 'no_delivery') {
            // der Vermerk beendet keine laufende Sitzung (Auflage 1246); anmelden geht danach nicht mehr
            $this->get('/eltern/uebersicht')->assertOk();

            return;
        }
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->assertNull(session(ParentSession::KEY));
        $this->assertFalse($this->running($guest));
    }

    // ── 1 Regeln der Registry vor jedem Schritt: Lehrperson ──────────────────────────────────────────────────────────

    /** @return array<string, array{string}> */
    public static function teacherBlocks(): array
    {
        return array_map(fn (string $reason): array => [$reason], [
            'widerrufen' => 'revoked', 'gesperrt' => 'locked', 'abgelaufen' => 'expired', 'nicht mehr zugeteilt' => 'detached',
            'Einschulung abgeschlossen' => 'closed', 'Einschulung gehalten' => 'held',
        ]);
    }

    private function blockTeacher(string $reason): void
    {
        match ($reason) {
            // am Modell vorbei: sonst widerriefe das Ereignis auch den Zugang im Core
            'revoked' => AccessLink::query()->toBase()->update(['revoked_at' => now()]),
            'locked' => $this->link()->forceFill(['locked_at' => now()])->save(),
            'expired' => $this->link()->forceFill(['expires_at' => now()->subMinute()])->save(),
            'detached' => TransitionClassTeacher::query()->where('transition_class_id', $this->class->id)->where('transition_teacher_id', $this->teacher->id)->sole()->delete(),
            'closed' => $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save(),
            'held' => $this->assertSame(1, RestoreHold::hold()),
            default => $this->fail($reason),
        };
    }

    #[DataProvider('teacherBlocks')]
    public function test_lehrperson_link_gleiche_meldung_wie_unbekannter_link_und_keine_mail(string $reason): void
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => GuestAccess::TOKEN_PREFIX.str_repeat('x', 43)])->assertSessionHasErrors(['token' => self::INVALID_LINK]);
        // schon geöffnet, Code noch nicht angefordert
        $this->post('/uebertritt/einladung', ['token' => $token])->assertRedirect('/uebertritt/code');

        $this->blockTeacher($reason);
        $this->post('/uebertritt/code/senden')->assertRedirect('/uebertritt')->assertSessionHas('status', self::INVALID_LINK);
        $this->flushSession();
        $this->post('/uebertritt/einladung', ['token' => $token])->assertSessionHasErrors(['token' => self::INVALID_LINK]);
        $this->assertNull(session(TransitionSession::PENDING));
        $this->assertSame(0, DB::table('guest_access_codes')->count());
        Mail::assertNotSent(OneTimeCodeMail::class);
    }

    #[DataProvider('teacherBlocks')]
    public function test_lehrperson_eingereihter_auftrag_sendet_nichts_mehr(string $reason): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        Queue::fake();
        $this->post('/uebertritt/code/senden')->assertSessionHasNoErrors();
        /** @var SendTeacherCode $job */
        $job = Queue::pushed(SendTeacherCode::class)->sole();

        $this->blockTeacher($reason);
        $job->handle();
        Mail::assertNotSent(OneTimeCodeMail::class);
        $this->assertSame('failed', EmailDispatch::query()->findOrFail($job->dispatchId)->status);
    }

    #[DataProvider('teacherBlocks')]
    public function test_lehrperson_gesendeter_code_oeffnet_keine_sitzung(string $reason): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        $code = $this->requestCode();

        $this->blockTeacher($reason);
        $this->post('/uebertritt/code', ['code' => $code])->assertRedirect('/uebertritt');
        $this->assertSame(0, DB::table('guest_access_sessions')->count());
        $this->assertNull(session(TransitionSession::KEY));
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    #[DataProvider('teacherBlocks')]
    public function test_lehrperson_laufende_sitzung_endet_bei_der_naechsten_anfrage(string $reason): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk();
        $guest = session(TransitionSession::KEY)['guest'];
        $this->assertTrue($this->running($guest));

        $this->blockTeacher($reason);
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertNull(session(TransitionSession::KEY));
        $this->assertFalse($this->running($guest));
    }

    // ── 2, 3 Sitzung nur mit eigenem Zugang ──────────────────────────────────────────────────────────────────────────

    public function test_eltern_sitzung_nur_mit_eigenem_zugang_und_zweck(): void
    {
        $this->signInParent();
        $own = session(ParentSession::KEY);
        $this->prepareAccess($this->father);
        $this->inviteTeacher();
        $father = $this->guestSession($this->access($this->father));
        $teacher = $this->guestSession($this->link());
        $open = fn (array $data) => $this->withSession([ParentSession::KEY => $data])->get('/eltern/uebersicht');

        foreach (['andere Person' => $father, 'Lehrperson' => $teacher, 'unbekannt' => (string) Str::uuid7()] as $case => $guest) {
            $open(['guest' => $guest] + $own)->assertRedirect('/eltern/abgemeldet');
            $this->assertNull(session(ParentSession::KEY), $case);
        }
        // alte Sitzung von vor #440, ohne Sitzung des Core
        $open(array_diff_key($own, ['guest' => 1]))->assertRedirect('/eltern/abgemeldet');
        $open($own)->assertOk();
        // eigener Zugang, aber anderer Zweck
        DB::table('guest_accesses')->where('id', $this->access()->guest_access_id)->update(['purpose' => GuestAccesses::TEACHER]);
        $this->assertTrue($this->running($own['guest']));
        $open($own)->assertRedirect('/eltern/abgemeldet');
    }

    public function test_lehrperson_sitzung_nur_mit_eigenem_zugang_und_zweck(): void
    {
        $link = $this->signInTeacher();
        $own = session(TransitionSession::KEY);
        $this->prepareAccess();
        $other = AccessLink::factory()->create(['transition_class_id' => $this->foreignStudent->transition_class_id, 'transition_teacher_id' => $this->teacher->id, 'expires_at' => now()->addDays(30)]);
        $open = fn (array $data) => $this->withSession([TransitionSession::KEY => $data])->get('/uebertritt/uebersicht');

        foreach (['andere Klasse' => $this->guestSession($other), 'Eltern' => $this->guestSession($this->access()), 'unbekannt' => (string) Str::uuid7()] as $case => $guest) {
            $open(['guest' => $guest] + $own)->assertRedirect('/uebertritt');
            $this->assertNull(session(TransitionSession::KEY), $case);
        }
        $open(array_diff_key($own, ['guest' => 1]))->assertRedirect('/uebertritt');
        $open($own)->assertOk();
        DB::table('guest_accesses')->where('id', $link->guest_access_id)->update(['purpose' => GuestAccesses::PARENT]);
        $this->assertTrue($this->running($own['guest']));
        $open($own)->assertRedirect('/uebertritt');
    }

    public function test_neuer_link_an_eltern_beendet_link_und_sitzung_der_brief_bleibt(): void
    {
        ['token' => $old, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($old, $code);
        $guestId = $this->access()->guest_access_id;
        $session = session(ParentSession::KEY)['guest'];

        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $this->assertFalse($this->running($session));
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $new = $this->lastLinkToken();
        $this->assertNotSame($old, $new);

        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $old]);
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        $this->assertNull(GuestAccess::verifyAccessCode($old, $code, GuestAccess::MAIL), 'auch der Core kennt den alten Link nicht mehr');
        // derselbe Brief mit dem neuen Link
        $this->assertSame($guestId, $this->access()->guest_access_id);
        $this->loginParent($new, $code);
    }

    public function test_neuer_link_ohne_geltenden_brief_ersetzt_den_zugang_im_core(): void
    {
        $this->confirmAddress($this->mother);
        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $first = (string) $this->access()->guest_access_id;
        $old = $this->lastLinkToken();
        $session = $this->guestSession($this->access());
        $this->assertTrue($this->running($session));

        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $this->assertNotSame($first, $this->access()->guest_access_id);
        $core = DB::table('guest_accesses')->where('id', $first)->sole();
        $this->assertNotNull($core->revoked_at);
        $this->assertSame([null, null, null], [$core->function_role, $core->scopes, $core->basis]);
        $this->assertFalse($this->running($session));
        $this->assertFalse(ParentAccess::query()->where('link_token_hash', GuestAccesses::hash($old))->exists());
    }

    public function test_neuer_link_an_die_lehrperson_beendet_link_und_sitzung(): void
    {
        $old = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $old]);
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');
        $link = $this->link();
        $session = session(TransitionSession::KEY)['guest'];
        $new = $this->inviteTeacher();
        $this->assertFalse($this->running($session));
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertNotNull($link->refresh()->revoked_at);
        $core = DB::table('guest_accesses')->where('id', $link->guest_access_id)->sole();
        $this->assertNotNull($core->revoked_at);
        $this->assertNull($core->scopes);
        $this->assertNotSame($link->guest_access_id, $this->link()->guest_access_id);
        $this->post('/uebertritt/einladung', ['token' => $old])->assertSessionHasErrors(['token' => self::INVALID_LINK]);
        $this->assertNull(GuestAccess::requestCode($old, GuestAccess::MAIL));

        $this->post('/uebertritt/einladung', ['token' => $new])->assertRedirect('/uebertritt/code');
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');
    }

    // ── 4 Migration ──────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_migration_beendet_alte_links_und_codes_und_laesst_entscheide_stehen(): void
    {
        $this->inviteTeacher();
        $link = $this->link();
        TeacherSubscriptions::create($link);
        $earlier = AccessLink::factory()->create(['transition_class_id' => $this->foreignStudent->transition_class_id, 'transition_teacher_id' => $this->teacher->id]);
        $earlier->forceFill(['revoked_at' => '2026-11-01 08:00:00'])->save();
        $this->prepareAccess();
        $this->confirmAddress($this->father);
        $service = app(ParentAccessService::class);
        $foreign = $service->accessFor($this->foreignGuardian);
        $migration = require database_path(self::MIGRATION);

        // zurück auf den Stand vor #440
        foreach (['access_links', 'parent_accesses'] as $table) {
            DB::table($table)->update(['guest_access_id' => null]);
        }
        $migration->down();
        $this->assertFalse(Schema::hasColumn('access_links', 'guest_access_id'));
        $this->assertFalse(Schema::hasColumn('parent_accesses', 'code_expires_at'));
        $at = '2026-12-01 10:00:00';
        $old = fn (string $character): array => ['link_token_hash' => str_repeat($character, 64), 'link_expires_at' => '2027-12-01 10:00:00', 'session_version' => 4];
        $code = ['code_hash' => str_repeat('c', 64), 'code_issued_at' => $at, 'code_issued_by_office_at' => $at,
            'otp_hash' => str_repeat('d', 64), 'otp_challenge_hash' => str_repeat('e', 64), 'otp_expires_at' => '2027-12-01 10:00:00', 'otp_attempts' => 2];
        $mother = $this->access()->id;
        $father = $this->access($this->father)->id;
        DB::table('parent_accesses')->where('id', $mother)->update($old('a') + $code + ['locked_at' => $at, 'revoked_at' => $at, 'no_access_at' => $at]);
        DB::table('parent_accesses')->where('id', $father)->update($old('b') + ['login_mode' => 'mail', 'login_mode_confirmed_at' => $at]);
        DB::table('parent_accesses')->where('id', $foreign->id)->update(['link_token_hash' => null, 'session_version' => 7]);
        DB::table('one_time_codes')->insert(['id' => (string) Str::uuid7(), 'organization_id' => $link->organization_id, 'access_link_id' => $link->id,
            'code_hash' => str_repeat('f', 64), 'expires_at' => '2027-12-01 10:00:00', 'created_at' => $at, 'updated_at' => $at]);

        $migration->up();

        $this->assertNotNull(DB::table('access_links')->where('id', $link->id)->value('revoked_at'));
        $this->assertStringStartsWith('2026-11-01 08:00:00', (string) DB::table('access_links')->where('id', $earlier->id)->value('revoked_at'), 'schon widerrufen: unverändert');
        $this->assertSame(0, DB::table('teacher_calendar_subscriptions')->count());
        $this->assertSame(0, DB::table('one_time_codes')->count());
        foreach ([$mother, $father] as $id) {
            $row = (array) DB::table('parent_accesses')->where('id', $id)->sole();
            foreach (['link_token_hash', 'link_expires_at', 'code_hash', 'code_issued_at', 'code_issued_by_office_at', 'otp_hash', 'otp_challenge_hash', 'otp_expires_at', 'guest_access_id', 'code_expires_at'] as $column) {
                $this->assertNull($row[$column], $column);
            }
            $this->assertSame([0, 5], [(int) $row['otp_attempts'], (int) $row['session_version']]);
        }
        $row = DB::table('parent_accesses')->where('id', $mother)->sole();
        foreach (['revoked_at', 'locked_at', 'no_access_at'] as $column) {
            $this->assertStringStartsWith($at, (string) $row->{$column}, $column);
        }
        $row = DB::table('parent_accesses')->where('id', $father)->sole();
        $this->assertSame('mail', $row->login_mode);
        $this->assertStringStartsWith($at, (string) $row->login_mode_confirmed_at);
        $this->assertSame(7, (int) DB::table('parent_accesses')->where('id', $foreign->id)->value('session_version'), 'ohne Link und Code unberührt');
        // nur Anzahlen, keine Kennungen
        $event = DB::table('security_events')->where('action', 'access.links_replaced')->sole();
        $this->assertEqualsCanonicalizing(['teacher_links' => 1, 'parent_accesses' => 2], json_decode((string) $event->details, true));
        $this->assertSame(['parent_accesses', 'teacher_links'], collect(json_decode((string) $event->details, true))->keys()->sort()->values()->all());
    }

    public function test_migration_rueckbau_bricht_ab_solange_zugaenge_bestehen(): void
    {
        $migration = require database_path(self::MIGRATION);
        $this->inviteTeacher();
        $this->prepareAccess();
        foreach (['access_links', 'parent_accesses'] as $table) {
            // jede der beiden Tabellen allein genügt für den Abbruch
            $ids = DB::table($table)->pluck('guest_access_id', 'id');
            DB::table($table)->update(['guest_access_id' => null]);
            try {
                $migration->down();
                $this->fail('Rückbau trotz Zugängen: '.$table.' leer');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('abgebrochen', $e->getMessage());
            }
            $ids->each(fn (?string $guest, string $id) => DB::table($table)->where('id', $id)->update(['guest_access_id' => $guest]));
        }
        $this->assertTrue(Schema::hasColumn('access_links', 'guest_access_id'));
        $this->assertTrue(Schema::hasColumn('parent_accesses', 'code_expires_at'));
    }

    // ── 5 Löschen ────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array<string, array{string}> */
    public static function parentDeletions(): array
    {
        return ['nicht eintretend' => ['not_entering'], 'Abschluss' => ['close'], 'Kind gelöscht' => ['student'], 'Person gelöscht' => ['guardian'], 'Einschulung gelöscht' => ['round']];
    }

    #[DataProvider('parentDeletions')]
    public function test_core_zugang_der_eltern_verschwindet_mit_dem_eintrag(string $way): void
    {
        $this->signInParent();
        $guestId = (string) $this->access()->guest_access_id;
        $this->assertGreaterThan(0, DB::table('guest_access_codes')->where('guest_access_id', $guestId)->count());
        $this->assertSame(1, DB::table('guest_access_sessions')->where('guest_access_id', $guestId)->count());
        $this->prepareAccess($this->foreignGuardian);
        $other = $this->access($this->foreignGuardian)->guest_access_id;

        match ($way) {
            'not_entering' => app(NotEnteringService::class)->mark($this->student->refresh()),
            'close' => app(RoundClosing::class)->close($this->round->refresh()),
            'student' => $this->student->refresh()->delete(),
            'guardian' => $this->mother->refresh()->delete(),
            'round' => $this->round->refresh()->delete(),
            default => $this->fail($way),
        };
        // eine gelöschte Einschulung ist zuerst nur ausgeblendet (SoftDeletes), ihre Einträge folgen mit der Löschfrist
        $this->assertSame($way === 'round', ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->exists());
        $this->assertForgotten($guestId);
        $this->assertSame(in_array($way, ['close', 'round'], true) ? 0 : 1, DB::table('guest_accesses')->where('id', $other)->count(), 'andere Kinder nur mit der Einschulung');
        if ($way !== 'round') {
            $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        }
    }

    public function test_core_zugang_der_lehrperson_verschwindet_mit_der_aufbewahrungsfrist(): void
    {
        $link = $this->signInTeacher();
        $guestId = (string) $link->guest_access_id;
        app(InvitationService::class)->revoke($link);
        $category = new AccessLinkCategory;
        $run = fn (): RetentionCount => $category->process($this->round->refresh(), CarbonImmutable::now(), true);

        $this->travel(29)->days();
        EmailDispatch::query()->delete();
        $run();
        $this->assertNotNull(AccessLink::query()->find($link->id));
        $this->assertSame(1, DB::table('guest_accesses')->where('id', $guestId)->count());
        $this->travel(2)->days();
        $run();
        $this->assertNull(AccessLink::query()->find($link->id));
        $this->assertForgotten($guestId);
    }

    /** @return array<string, array{string}> */
    public static function teacherDeletions(): array
    {
        return ['Klasse' => ['class'], 'Lehrperson' => ['teacher'], 'Einschulung' => ['round']];
    }

    #[DataProvider('teacherDeletions')]
    public function test_core_zugang_der_lehrperson_verschwindet_mit_klasse_person_und_einschulung(string $way): void
    {
        $link = $this->signInTeacher();
        $this->{$way}->refresh()->delete();
        $this->assertSame($way === 'round', AccessLink::query()->whereKey($link->id)->exists());
        $this->assertForgotten((string) $link->guest_access_id);
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    public function test_abgleich_loescht_nur_alte_verwaiste_der_eigenen_schule_und_zwecke(): void
    {
        $this->inviteTeacher();
        $this->prepareAccess();
        $issue = function (string $purpose, string $role, int $minutes, ?string $organization = null): string {
            $scope = $role === 'parent.guardian' ? 'pupil' : 'transition_class';
            ['id' => $id] = GuestAccess::issue($organization ?? Organization::id(), $purpose, $role, [$scope => (string) Str::uuid7()], now()->addDays(10), 'uebertritt:erfunden', GuestAccess::MAIL);
            DB::table('guest_accesses')->where('id', $id)->update(['created_at' => now('UTC')->subMinutes($minutes)->format('Y-m-d H:i:s')]);

            return $id;
        };
        $gone = [$issue(GuestAccesses::TEACHER, 'transition.teacher', 61), $issue(GuestAccesses::PARENT, 'parent.guardian', 61)];
        $kept = [
            'jünger als eine Stunde' => $issue(GuestAccesses::PARENT, 'parent.guardian', 59),
            'andere Schule' => $issue(GuestAccesses::PARENT, 'parent.guardian', 300, self::OTHER_ORGANIZATION),
            'anderer Zweck' => $issue('anderes.beispiel', 'transition.teacher', 300),
            'mit Eintrag, Lehrperson' => (string) $this->link()->guest_access_id,
            'mit Eintrag, Eltern' => (string) $this->access()->guest_access_id,
        ];
        DB::table('guest_accesses')->whereIn('id', array_slice($kept, 3))->update(['created_at' => now('UTC')->subDays(3)->format('Y-m-d H:i:s')]);

        $this->assertSame(0, Artisan::call('registry:elternzugaenge-aufraeumen'));
        $this->assertStringContainsString('Zugänge ohne Eintrag gelöscht: 2', Artisan::output());
        array_map($this->assertForgotten(...), $gone);
        foreach ($kept as $case => $id) {
            $this->assertSame(1, DB::table('guest_accesses')->where('id', $id)->count(), $case);
        }
        $event = DB::table('security_events')->where('action', 'access.orphans_deleted')->sole();
        $this->assertSame(['count' => 2], json_decode((string) $event->details, true));
        // nichts mehr zu tun: kein weiterer Eintrag
        $this->assertSame(0, GuestAccesses::sweep());
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.orphans_deleted')->count());
    }

    // ── 6 Link und Codes nie im Klartext ─────────────────────────────────────────────────────────────────────────────

    /** @param  list<string>  $secrets */
    private function assertNowhereStored(array $secrets): void
    {
        $dump = ['Sitzung' => (string) json_encode(session()->all(), JSON_PARTIAL_OUTPUT_ON_ERROR)];
        foreach (Schema::getTableListing() as $table) {
            $dump[$table] = (string) json_encode(DB::table($table)->get(), JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        $this->assertGreaterThan(20, count($dump));
        foreach ($dump as $place => $content) {
            foreach ($secrets as $secret) {
                $this->assertFalse(str_contains($content, $secret), 'Klartext in '.$place);
            }
        }
    }

    public function test_link_und_codes_der_eltern_stehen_nirgends_im_klartext(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $secrets = [substr($token, strlen(GuestAccess::TOKEN_PREFIX)), $code, GuestAccess::normalize($code)];
        $this->post('/eltern', ['token' => $token]);
        $this->assertNotNull(session(ParentSession::TOKEN));
        $this->assertNowhereStored($secrets);
        $this->post('/eltern/code', ['code' => $code])->assertRedirect('/eltern/einmalcode');
        $mailed = $this->lastOneTimeCode();
        $secrets = [...$secrets, $mailed, GuestAccess::normalize($mailed)];
        $this->assertNowhereStored($secrets);
        $this->post('/eltern/einmalcode', ['code' => $mailed])->assertRedirect('/eltern/uebersicht');
        $this->assertNull(session(ParentSession::TOKEN), 'nach dem Einlösen auch nicht verschlüsselt');
        $this->assertNowhereStored($secrets);
    }

    public function test_link_und_code_der_lehrperson_stehen_nirgends_im_klartext(): void
    {
        $token = $this->inviteTeacher();
        $secrets = [substr($token, strlen(GuestAccess::TOKEN_PREFIX))];
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $this->assertNotNull(session('transition.pending_token'));
        $this->assertNowhereStored($secrets);
        $mailed = $this->requestCode();
        $secrets = [...$secrets, $mailed, GuestAccess::normalize($mailed)];
        $this->assertNowhereStored($secrets);
        $this->post('/uebertritt/code', ['code' => $mailed])->assertRedirect('/uebertritt/uebersicht');
        $this->assertNull(session('transition.pending_token'));
        $this->assertNowhereStored($secrets);
    }

    public function test_link_der_eltern_ist_nach_15_minuten_ohne_schritt_weg(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->post('/eltern', ['token' => $token]);
        $this->travel(14)->minutes();
        $this->get('/eltern/code')->assertInertia(fn (AssertableInertia $page) => $page->where('pending', true));
        $this->travel(2)->minutes();
        $this->get('/eltern/code')->assertInertia(fn (AssertableInertia $page) => $page->where('pending', false));
        $this->assertNull(session(ParentSession::TOKEN));
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors('code');
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
    }

    public function test_link_der_lehrperson_gilt_nach_15_minuten_ohne_schritt_nicht_mehr(): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        $this->travel(14)->minutes();
        $this->get('/uebertritt/code')->assertOk();
        $this->travel(2)->minutes();
        $this->get('/uebertritt/code')->assertRedirect('/uebertritt');
        $this->post('/uebertritt/code/senden')->assertRedirect('/uebertritt');
        Mail::assertNotSent(OneTimeCodeMail::class);
    }

    public function test_link_der_lehrperson_ist_nach_15_minuten_auch_verschluesselt_weg(): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        $this->travel(16)->minutes();
        $this->get('/uebertritt/code')->assertRedirect('/uebertritt');
        $this->assertNull(session('transition.pending_token'));
    }

    // ── 7 Sperre ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array<string, array{bool, bool}> */
    public static function locks(): array
    {
        return ['beide' => [true, true], 'nur Registry' => [true, false], 'nur Core' => [false, true]];
    }

    private function lock(ParentAccess|AccessLink $access, bool $registry, bool $core): void
    {
        if ($registry) {
            $access->forceFill(['locked_at' => now()])->save();
        }
        if ($core) {
            $this->assertTrue(GuestAccess::lock(Organization::id(), (string) $access->guest_access_id));
        }
    }

    private function assertUnlocked(ParentAccess|AccessLink $access): void
    {
        $this->assertNull($access->refresh()->locked_at);
        $core = DB::table('guest_accesses')->where('id', $access->guest_access_id)->sole();
        $this->assertNull($core->locked_at);
        $this->assertSame(0, (int) $core->failed_attempts);
    }

    #[DataProvider('locks')]
    public function test_eltern_jede_sperre_schliesst_und_die_verwaltung_hebt_beide_auf(bool $registry, bool $core): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $this->lock($this->access(), $registry, $core);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token]);
        $mails = Mail::sent(ParentOneTimeCodeMail::class)->count();
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors();
        $this->assertSame($mails, Mail::sent(ParentOneTimeCodeMail::class)->count());
        $this->assertNull(session(ParentSession::CHALLENGE));

        $this->forgetUser();
        $this->signIn('secretariat');
        $this->post('/verwaltung/elternzugaenge/'.$this->access()->id.'/entsperren')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertUnlocked($this->access());
        $this->forgetUser();
        $this->travel(61)->seconds();
        $this->loginParent($token, $code);
    }

    /** Sonst heisst es «Code eben gesendet», obwohl keiner hinausging, und die Verwaltung sieht die Sperre nicht. */
    public function test_eltern_sperre_nur_im_core_allgemeine_meldung_und_sichtbar_fuer_die_verwaltung(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->lock($this->access(), false, true);
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        $this->assertNotNull($this->access()->locked_at);
    }

    #[DataProvider('locks')]
    public function test_lehrperson_jede_sperre_schliesst_und_die_verwaltung_hebt_beide_auf(bool $registry, bool $core): void
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');
        $link = $this->link();
        $this->lock($link, $registry, $core);
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->clearOneTimeCodeLimits();
        $mails = Mail::sent(OneTimeCodeMail::class)->count();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $this->post('/uebertritt/code/senden');
        $this->post('/uebertritt/code', ['code' => 'ZZZZZZZZ']);
        $this->assertSame($mails, Mail::sent(OneTimeCodeMail::class)->count());
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');

        $this->forgetUser();
        $this->signIn('editor');
        $this->post('/verwaltung/zugaenge/'.$link->id.'/entsperren')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertUnlocked($link);
        $this->forgetUser();
        $this->post('/uebertritt/einladung', ['token' => $token])->assertRedirect('/uebertritt/code');
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');
    }

    // ── 8 Brief höchstens 90 Tage ────────────────────────────────────────────────────────────────────────────────────

    public function test_brief_gilt_hoechstens_90_tage(): void
    {
        ['code' => $code] = $this->prepareAccess();
        $this->travel(80)->days();
        // neuer Link zum alten Brief: er endet spätestens mit dem Zugang im Core
        app(ParentAccessService::class)->sendLink($this->mother);
        $token = $this->lastLinkToken();
        $access = $this->access();
        $this->assertTrue($access->link_expires_at?->lessThanOrEqualTo($access->code_expires_at));
        $this->travel(9)->days();
        $this->assertTrue(ParentAccessService::status($this->access(), $this->mother->refresh())['has_code']);
        $this->loginParent($token, $code);

        $this->forgetUser();
        $this->travel(2)->days();
        // auch mit einem Link, der laut Registry noch gälte
        $this->access()->forceFill(['link_expires_at' => now()->addWeek()])->save();
        $this->assertFalse(ParentAccessService::status($this->access(), $this->mother->refresh())['has_code']);
        $mails = Mail::sent(ParentOneTimeCodeMail::class)->count();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        $this->assertSame($mails, Mail::sent(ParentOneTimeCodeMail::class)->count());

        $this->forgetUser();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.guardians.0.has_code', false));
    }

    // ── 9 Rückseite ──────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_rueckseite_verlangt_nach_15_minuten_einen_neuen_code_in_der_sitzung(): void
    {
        $this->useLegacyForms();
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id.'/rueckseite';
        $this->get($url)->assertOk();
        $guest = session(TransitionSession::KEY)['guest'];

        foreach ([1, 2] as $steps) {
            $this->travel(16)->minutes();
            $this->get($url)->assertRedirect('/uebertritt/code');
            $code = $this->requestCode();
            $this->assertSame($steps, DB::table('guest_access_steps')->count());
            $this->post('/uebertritt/code', ['code' => $code === 'AAAAAAAA' ? 'BBBBBBBB' : 'AAAAAAAA'])->assertSessionHasErrors('code');
            $this->get($url)->assertRedirect('/uebertritt/code');
            $this->post('/uebertritt/code', ['code' => $code])->assertRedirect($url);
            $this->get($url)->assertOk();
            // dieselbe Sitzung, derselbe Code nur einmal
            $this->assertSame($guest, session(TransitionSession::KEY)['guest']);
            $this->post('/uebertritt/code', ['code' => $code])->assertSessionHasErrors('code');
        }
        $this->assertSame(1, DB::table('guest_access_sessions')->count());
    }

    public function test_rueckseite_code_einer_anderen_sitzung_gilt_nicht(): void
    {
        $this->useLegacyForms();
        $this->requireSpecialNeeds($this->student, true);
        $link = $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id.'/rueckseite';
        $this->travel(16)->minutes();
        $this->get($url)->assertRedirect('/uebertritt/code');
        $own = session(TransitionSession::KEY);
        $code = $this->requestCode();

        // zweites Gerät mit demselben Zugang
        $this->withSession([TransitionSession::KEY => ['guest' => $this->guestSession($link)] + $own]);
        $this->post('/uebertritt/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->get($url)->assertRedirect('/uebertritt/code');

        $this->withSession([TransitionSession::KEY => $own]);
        $this->post('/uebertritt/code', ['code' => $code])->assertRedirect($url);
        $this->get($url)->assertOk();
    }

    // ── 10 Alle Sitzungen beenden ────────────────────────────────────────────────────────────────────────────────────

    public function test_alle_sitzungen_beenden_trifft_den_core_der_brief_bleibt_gueltig(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $parent = session(ParentSession::KEY);
        $this->flushSession();
        $this->signInTeacher();
        $teacher = session(TransitionSession::KEY);
        // offener Einmalcode in einer begonnenen Anmeldung
        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $code])->assertRedirect('/eltern/einmalcode');
        $open = $this->lastOneTimeCode();

        config(['session.driver' => 'database']);
        $this->assertSame(0, Artisan::call('registry:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Vorfall 2027-01']));
        config(['session.driver' => 'array']);

        $this->assertSame(0, DB::table('guest_access_sessions')->whereNull('ended_at')->count());
        $this->post('/eltern/einmalcode', ['code' => $open])->assertSessionHasErrors(['code' => ParentLoginController::ONE_TIME_FAILED]);
        // selbst eine erhaltene Sitzung des Browsers öffnet nichts mehr
        $this->withSession([ParentSession::KEY => $parent])->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->withSession([TransitionSession::KEY => $teacher])->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertNotNull(self::letterHash($this->mother));
        $this->travel(61)->seconds();
        $this->loginParent($token, $code);
    }

    // ── 11 Befunde der Prüfung ───────────────────────────────────────────────────────────────────────────────────────

    public function test_zeiten_des_core_stehen_in_der_zeitzone_der_registry(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-03 23:30:00', 'Europe/Zurich'));
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $access = $this->access();
        $core = CarbonImmutable::parse((string) DB::table('guest_accesses')->where('id', $access->guest_access_id)->value('expires_at'), 'UTC');
        $this->assertSame($core->getTimestamp(), $access->code_expires_at?->getTimestamp());
        $this->assertSame(now()->getTimestamp(), $access->last_used_at?->getTimestamp());
    }

    public function test_wiederholter_auftrag_sendet_der_lehrperson_keinen_zweiten_code(): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        Queue::fake();
        $this->post('/uebertritt/code/senden')->assertSessionHasNoErrors();
        /** @var SendTeacherCode $job */
        $job = Queue::pushed(SendTeacherCode::class)->sole();
        $job->handle();
        $this->travel(2)->minutes();
        $job->handle();
        Mail::assertSent(OneTimeCodeMail::class, 1);
        $this->post('/uebertritt/code', ['code' => Mail::sent(OneTimeCodeMail::class)->sole()->code])->assertRedirect('/uebertritt/uebersicht');
    }

    public function test_beendete_sitzung_im_core_fuehrt_auf_der_codeseite_zur_neuen_anmeldung(): void
    {
        $this->signInTeacher();
        DB::table('guest_access_sessions')->update(['ended_at' => now('UTC')->format('Y-m-d H:i:s')]);
        $this->get('/uebertritt/code')->assertRedirect('/uebertritt');
        $this->assertNull(session(TransitionSession::KEY));
    }

    public function test_adresse_aendern_nach_ende_der_zugaenge_sendet_keinen_link(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['links_valid_until_on' => now()->subDay()->toDateString()])->save();
        $service = app(InvitationService::class);
        $this->assertSame(0, $service->changeEmail($this->teacher->refresh(), 'neu@beispielhausen.example'));
        $this->assertSame('neu@beispielhausen.example', $this->teacher->refresh()->email);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('«Zugänge gültig bis» ist vorbei');
        $service->issue($this->class->refresh(), $this->teacher);
    }

    public function test_neuer_brief_bei_gesperrtem_zugang_behaelt_zugang_und_sperre(): void
    {
        $this->prepareAccess();
        $guest = (string) $this->access()->guest_access_id;
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table('guest_accesses')->where('id', $guest)->update(['locked_at' => $now]);
        $this->access()->forceFill(['locked_at' => now()])->save();
        app(ParentAccessService::class)->issueCode($this->mother->refresh(), replace: true);
        $this->assertSame($guest, $this->access()->guest_access_id);
        $this->assertTrue(GuestAccesses::locked($guest));
    }

    public function test_auskunft_nennt_anmeldungen_des_geltenden_zugangs_und_fristen(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $text = (string) json_encode(SubjectAccessReport::forGuardian(User::factory()->role('admin')->create(), $this->student->refresh(), $this->mother->refresh(), 'TEST-1'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ([
            'Anmeldungen mit dem geltenden Zugang (höchstens 30 Tage, ohne frühere Zugänge)' => now()->format('d.m.Y'),
            'Link gilt bis' => $this->access()->link_expires_at?->format('d.m.Y'),
            'Brief mit Code gilt bis' => $this->access()->code_expires_at?->format('d.m.Y'),
        ] as $label => $date) {
            $this->assertStringContainsString('"label":"'.$label.'","value":"'.$date, $text);
        }
    }

    public function test_link_und_brief_pruefen_die_person_nach_der_sperre_neu(): void
    {
        $this->prepareAccess();
        $guest = (string) $this->access()->guest_access_id;
        $hash = $this->access()->link_token_hash;
        $mails = Mail::sent(ParentAccessMail::class)->count();
        $this->travel(2)->minutes();
        foreach ([fn (TransitionGuardian $g) => app(ParentAccessService::class)->sendLink($g), fn (TransitionGuardian $g) => app(ParentAccessService::class)->issueCode($g, replace: true)] as $send) {
            // noch mit der alten Adresse geladen, inzwischen hat sie gewechselt
            $stale = TransitionGuardian::query()->findOrFail($this->mother->id);
            DB::table('transition_guardians')->where('id', $stale->id)->update(['email' => TransitionGuardian::query()->make()->forceFill(['email' => 'andere@example.org'])->getAttributes()['email']]);
            try {
                $send($stale);
                $this->fail('mit veralteter Person ausgestellt');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('parent_access', $e->errors());
            }
            DB::table('transition_guardians')->where('id', $stale->id)->update(['email' => $this->mother->getRawOriginal('email')]);
        }
        $this->assertSame([$guest, $hash], [$this->access()->guest_access_id, $this->access()->link_token_hash]);
        $this->assertSame($mails, Mail::sent(ParentAccessMail::class)->count());
    }

    public function test_sperre_nur_im_core_verhindert_einen_neuen_link(): void
    {
        $this->confirmAddress($this->mother);
        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $guest = (string) $this->access()->guest_access_id;
        DB::table('guest_accesses')->where('id', $guest)->update(['locked_at' => now('UTC')->format('Y-m-d H:i:s')]);
        $this->travel(2)->minutes();
        try {
            app(ParentAccessService::class)->sendLink($this->mother->refresh());
            $this->fail('trotz Sperre gesendet');
        } catch (ValidationException) {
            $this->assertSame($guest, $this->access()->guest_access_id);
        }
    }
}
