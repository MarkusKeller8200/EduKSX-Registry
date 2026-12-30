<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Jobs\SendBoardHearingInvitation;
use App\Mail\BoardHearingInvitationMail;
use App\Models\BoardHearing;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\NotEnteringService;
use App\Transition\RestoreHold;
use App\Transition\RoundStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Anhörung vor der Schulpflege (#203, Paket Z8, U45, Datenschutz-Auflagen 637–639): Rechte, Verschlüsselung, Locking,
 * Einladung ohne Link und ohne Nachname bzw. «Schulpflege»/«Rekurs», Versandprotokoll, Löschungen, Migrationen hin und
 * zurück, Protokoll ohne Werte. Nur erfundene Daten, .example-Adressen.
 */
final class BoardHearingTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const HEAD_EMAIL = 'schulleitung.beispiel@primar.example';

    private const TEACHER_EMAIL = 'sek.beispiel@example.org';

    private const PLACE = 'MERKWERT-ANHOERUNGSORT';

    private const TABLE_MIGRATION = 'database/migrations/2026_12_13_080100_create_board_hearings.php';

    private const DISPATCH_MIGRATION = 'database/migrations/2026_12_13_080200_add_hearing_invitation_to_email_dispatches.php';

    /** spätere Erweiterung des CHECK (#205, PDF an die Eltern) */
    private const LATER_DISPATCH_MIGRATION = 'database/migrations/2026_12_14_060100_add_decision_pdf_parents_to_email_dispatches.php';

    private const PARENT_ACCESS_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_030600_add_parent_access_to_email_dispatches.php';

    /** Erweiterung um Anfrage und Einladung zum Zweitgespräch (#229, #230) */
    private const ZWEITGESPRAECH_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_020200_add_second_talk_request_to_email_dispatches.php';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        // die Schulleitung ist immer jene der Primarschule des Kindes (#735)
        SendingMunicipality::query()->update(['domain' => 'primar.example']);
    }

    /** Abgeschlossenes Formular, ZE1 und ZE2 «nicht einverstanden», Stufe 3 an die Schulpflege überwiesen. */
    private function referred(?TransitionStudent $student = null, bool $decided = false): void
    {
        $student ??= $this->student;
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        foreach ([1, 2] as $stage) {
            PlacementDecision::factory()->create([
                'transition_student_id' => $student->id, 'stage' => $stage, 'status' => 'submitted', 'division' => 'B',
                'parent_consent' => ParentConsent::Disagreed->value,
            ]);
        }
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted',
            'referred_on' => now()->subDays(10)->toDateString(),
            'decided_on' => $decided ? now()->subDay()->toDateString() : null,
            'division' => $decided ? 'B' : null,
        ]);
    }

    private function url(?TransitionStudent $student = null, string $suffix = ''): string
    {
        return '/verwaltung/kinder/'.($student ?? $this->student)->id.'/anhoerung'.$suffix;
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/schulpflege';
    }

    /** @return array<string, mixed> */
    private function data(int $version = 0, array $overrides = []): array
    {
        return $overrides + [
            'lock_version' => $version,
            'date' => now()->addDays(14)->toDateString(),
            'time' => '17:15',
            'place' => self::PLACE,
            'school_head_name' => 'Erfundene Schulleitung',
            'school_head_email' => self::HEAD_EMAIL,
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => self::TEACHER_EMAIL,
        ];
    }

    private function hearing(): BoardHearing
    {
        return BoardHearing::query()->where('transition_student_id', $this->student->id)->firstOrFail();
    }

    // ── Rechte (Auflage 639) ─────────────────────────────────────────────────────────────────────────────────────

    public function test_nur_mit_board_write_und_read_sensitive(): void
    {
        $this->referred();
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->put($this->url(), $this->data())->assertForbidden();
            $this->post($this->url(suffix: '/einladung'))->assertForbidden();
            $this->delete($this->url().'?lock_version=1')->assertForbidden();
        }
        // admin ohne read_sensitive: Schreiben und Seite verboten
        $roles = (array) config('eduksx.access.roles.admin');
        config(['eduksx.access.roles.admin' => array_values(array_diff($roles, ['placement_decisions.read_sensitive']))]);
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertForbidden();
        $this->get($this->pageUrl())->assertForbidden();
        config(['eduksx.access.roles.admin' => $roles]);
        $this->assertSame(0, BoardHearing::query()->count());

        // Sekretariat sieht weder Schulpflege noch Anhörung
        $this->signIn('secretariat');
        $this->get($this->pageUrl())->assertForbidden();

        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('can_write', true)
                ->where('cases.0.id', $this->student->id)
                ->where('cases.0.hearing', null)
                ->where('cases.0.hearing_open', true));
        }
    }

    public function test_verlangt_frischen_zweiten_faktor(): void
    {
        $this->referred();
        $this->signIn('school_head');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        $this->put($this->url(), $this->data())->assertRedirect('/admin/bestaetigen');
        $this->assertSame(0, BoardHearing::query()->count());
    }

    // ── Erfassen, Verschlüsselung, Locking, Protokoll ────────────────────────────────────────────────────────────

    public function test_erfassen_verschluesselt_mit_locking_und_protokoll_ohne_werte(): void
    {
        // Feste Uhrzeit: sonst trifft die Suche nach «17:15» created_at, wenn der Test genau dann läuft.
        $this->travelTo(now()->setTime(9, 3));
        $this->referred();
        $this->signIn('school_head');

        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $hearing = $this->hearing();
        $this->assertSame(1, $hearing->lock_version);
        $this->assertSame('17:15', $hearing->scheduled_at->format('H:i'));
        $raw = (array) DB::table('board_hearings')->where('id', $hearing->id)->first();
        foreach (['school_head_email' => self::HEAD_EMAIL, 'secondary_teacher_email' => self::TEACHER_EMAIL] as $column => $email) {
            $this->assertNotSame($email, $raw[$column]);
            $this->assertSame($email, Crypt::decryptString((string) $raw[$column]));
        }

        // zweites Fenster mit veraltetem Stand
        $this->put($this->url(), $this->data(0, ['place' => 'Anderer Ort']))->assertSessionHasErrors('lock_version');
        $this->put($this->url(), $this->data(1, ['place' => 'Anderer Ort', 'secondary_teacher_name' => '', 'secondary_teacher_email' => '']))
            ->assertSessionHasNoErrors();
        $hearing = $this->hearing();
        $this->assertSame('Anderer Ort', $hearing->place);
        $this->assertNull($hearing->secondary_teacher_name);
        $this->assertNull($hearing->secondary_teacher_email);
        $this->assertSame(2, $hearing->lock_version);

        // Pflichtangaben und Paare
        $this->put($this->url(), $this->data(2, ['time' => '']))->assertSessionHasErrors('time');
        $this->put($this->url(), $this->data(2, ['school_head_email' => '']))->assertSessionHasErrors('school_head_email');
        $this->put($this->url(), $this->data(2, ['secondary_teacher_email' => '']))->assertSessionHasErrors('secondary_teacher_email');
        $this->put($this->url(), $this->data(2, ['place' => str_repeat('x', 201)]))->assertSessionHasErrors('place');
        // Adressen nur aus erlaubten Domains
        $this->put($this->url(), $this->data(2, ['school_head_email' => 'privat@freemail.example']))->assertSessionHasErrors('school_head_email');
        $this->put($this->url(), $this->data(2, ['secondary_teacher_email' => 'privat@freemail.example']))->assertSessionHasErrors('secondary_teacher_email');

        $events = DB::table('security_events')->where('action', 'like', 'board_hearing.%')->get();
        $this->assertCount(2, $events);
        $details = $events->pluck('details')->implode("\n");
        $this->assertStringContainsString($this->student->id, $details);
        // Historie und Protokoll ohne Werte
        $history = DB::table('data_changes')->where('subject_type', 'board_hearings')->pluck('changes')->implode("\n");
        foreach ([self::PLACE, 'Anderer Ort', self::HEAD_EMAIL, self::TEACHER_EMAIL, 'Erfundene Schulleitung', '17:15', 'Bärtschi'] as $value) {
            $this->assertStringNotContainsString($value, $details);
            $this->assertStringNotContainsString($value, $history);
        }

        // Seite zeigt Termin und Stand
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.hearing.place', 'Anderer Ort')
            ->where('cases.0.hearing.time', '17:15')
            ->where('cases.0.hearing.notified_at', null)
            ->where('cases.0.hearing_defaults', null));
    }

    public function test_nur_schulleitung_der_primarschule_ist_einladbar(): void
    {
        $this->signIn('admin');
        $this->referred();
        SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->student->transitionClass?->sending_school_id,
            'given_name' => 'Beliebig', 'family_name' => 'Muster', 'email' => 'schulleitung@primar.example']);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.hearing_defaults.school_head_name', 'Beliebig Muster')
            ->where('cases.0.hearing_defaults.school_head_email', 'schulleitung@primar.example'));
        $this->put($this->url(), $this->data(0, ['school_head_email' => 'schulleitung@primar.example']))->assertSessionHasNoErrors();
        // die Lehrperson der Sek nur mit einer Adresse der Sek; Schulleitung nie von der Sek oder einer fremden Schulgemeinde (#735)
        $this->put($this->url(), $this->data(1, ['school_head_email' => 'schulleitung@example.org']))->assertSessionHasErrors('school_head_email');
        $this->put($this->url(), $this->data(1, ['secondary_teacher_email' => 'person@primar.example']))->assertSessionHasErrors('secondary_teacher_email');
        $this->put($this->url(), $this->data(1, ['school_head_email' => 'person@andere-gemeinde.example']))->assertSessionHasErrors('school_head_email');
        $this->post($this->url().'/einladung')->assertSessionHas('status', 'Einladung an 2 Personen versendet.');
        Mail::assertSent(BoardHearingInvitationMail::class, fn (BoardHearingInvitationMail $mail): bool => $mail->hasTo('schulleitung@primar.example'));
    }

    /** #735: Termin von früher mit der Schulleitung Sek: niemand erhält eine Einladung, auch nicht aus einem wartenden Auftrag. */
    public function test_frueherer_termin_mit_schulleitung_sek_laedt_niemanden_ein(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $this->hearing()->forceFill(['school_head_email' => 'schulleitung@example.org'])->save();
        $hearing = $this->hearing();

        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.hearing_wrong_head', true));
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasErrors(['hearing' => BoardHearings::WRONG_HEAD]);
        foreach ([SendBoardHearingInvitation::SCHOOL_HEAD, SendBoardHearingInvitation::SECONDARY_TEACHER] as $recipient) {
            (new SendBoardHearingInvitation($hearing->id, $hearing->organization_id, $recipient, false, $hearing->lock_version))->handle();
        }
        Mail::assertNothingSent();
        $this->assertNull($this->hearing()->notified_at);

        $this->put($this->url(), $this->data($hearing->lock_version))->assertSessionHasNoErrors();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('cases.0.hearing_wrong_head', false));
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasNoErrors();
        Mail::assertSent(BoardHearingInvitationMail::class, 2);
    }

    /** #735: Eine Adresse der Sek aus dem ZE2 wird nicht vorgeschlagen. */
    public function test_vorschlag_nie_mit_adresse_der_sek(): void
    {
        $this->referred();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 2)->firstOrFail()
            ->forceFill(['school_head_name' => 'Erfundene SL Sek', 'school_head_email' => 'schulleitung@example.org'])->save();
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.hearing_defaults.school_head_name', '')
            ->where('cases.0.hearing_defaults.school_head_email', ''));
    }

    public function test_einladungsbrief_an_die_eltern(): void
    {
        $this->referred();
        $url = $this->url(suffix: '/einladung.pdf');
        $this->signIn('admin');
        // ohne Termin kein Brief
        $this->get($url)->assertSessionHasErrors('hearing');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();

        $response = $this->get($url)->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $event = DB::table('security_events')->where('action', 'board_hearing.letter')->sole();
        $this->assertStringNotContainsString(self::PLACE, (string) $event->details);

        // wie der Termin selbst nur mit den Rechten der Schulpflege (Auflage 639)
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get($url)->assertForbidden();
        }
    }

    public function test_nur_ueberwiesen_und_nicht_entschieden(): void
    {
        $this->signIn('admin');
        // ohne Stufe 3
        $this->put($this->url(), $this->data())->assertSessionHasErrors(['hearing' => BoardHearings::NOT_ELIGIBLE]);

        // entschieden: nicht mehr planen
        $this->referred($this->foreignStudent, decided: true);
        $this->put($this->url($this->foreignStudent), $this->data())->assertSessionHasErrors('hearing');
        $this->assertSame(0, BoardHearing::query()->count());

        // auch nach Abschluss der Einschulung (Entscheid im Mai/Juni)
        $this->referred();
        $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();

        // nach dem Entscheid: anzeigen, nicht ändern und nicht einladen, aber löschen
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->update([
            'decided_on' => now()->toDateString(),
        ]);
        $this->put($this->url(), $this->data(1))->assertSessionHasErrors('hearing');
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasErrors('hearing');
        Mail::assertNothingSent();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases', fn ($cases): bool => collect($cases)->contains(fn ($c): bool => $c['id'] === $this->student->id
                && $c['hearing'] !== null && $c['hearing_open'] === false)));
        $this->delete($this->url().'?lock_version=1')->assertSessionHasNoErrors();
        $this->assertSame(0, BoardHearing::query()->count());
    }

    public function test_vorschlag_aus_ze2_ohne_termin(): void
    {
        $this->referred();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 2)->firstOrFail()
            ->forceFill(['school_head_name' => 'Erfundene SL aus ZE2', 'school_head_email' => self::HEAD_EMAIL])->save();
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.hearing_defaults.school_head_name', 'Erfundene SL aus ZE2')
            ->where('cases.0.hearing_defaults.school_head_email', self::HEAD_EMAIL));
    }

    // ── Einladung (Auflage 638) ──────────────────────────────────────────────────────────────────────────────────

    public function test_einladung_ohne_link_ohne_nachname_und_ohne_verfahren(): void
    {
        $this->referred();
        $this->signIn('school_head');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, '2 Person'));

        Mail::assertSent(BoardHearingInvitationMail::class, 2);
        Mail::assertSent(BoardHearingInvitationMail::class, fn (BoardHearingInvitationMail $m): bool => $m->hasTo(self::HEAD_EMAIL));
        Mail::assertSent(BoardHearingInvitationMail::class, fn (BoardHearingInvitationMail $m): bool => $m->hasTo(self::TEACHER_EMAIL));
        Mail::assertSent(BoardHearingInvitationMail::class, function (BoardHearingInvitationMail $mail): bool {
            $subject = (string) $mail->envelope()->subject;
            $this->assertSame('Gesprächstermin Übertritt', $subject);
            $mail->assertSeeInText('Zoë B.');
            $mail->assertSeeInText('Klasse: 6a');
            $mail->assertSeeInText('17:15 Uhr');
            $mail->assertSeeInText(now()->addDays(14)->locale('de')->isoFormat('dddd, DD.MM.YYYY'));
            $mail->assertSeeInText(self::PLACE);
            $mail->assertSeeInText('Erfundene Schulleitung');
            $mail->assertSeeInText('Erfundene Sek-Lehrperson');
            $mail->assertSeeInText('mit den Eltern');
            $text = $mail->render();
            foreach (['Bärtschi', 'Schulpflege', 'Rekurs', 'Anhörung', 'http', 'www.', 'Abteilung', 'einverstanden', self::HEAD_EMAIL, self::TEACHER_EMAIL] as $forbidden) {
                $this->assertStringNotContainsStringIgnoringCase($forbidden, $subject);
                $this->assertStringNotContainsStringIgnoringCase($forbidden, $text);
            }

            return true;
        });
        // kein Versand an die Eltern
        Mail::assertNotSent(BoardHearingInvitationMail::class, fn (BoardHearingInvitationMail $m): bool => ! $m->hasTo(self::HEAD_EMAIL) && ! $m->hasTo(self::TEACHER_EMAIL));

        $hearing = $this->hearing();
        $this->assertNotNull($hearing->notified_at);
        $this->assertFalse($hearing->changedSinceNotice());
        $event = DB::table('security_events')->where('action', 'board_hearing.invited')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"recipients":2', (string) $event->details);
        foreach ([self::HEAD_EMAIL, self::TEACHER_EMAIL, self::PLACE] as $value) {
            $this->assertStringNotContainsString($value, (string) $event->details);
        }

        // Versandprotokoll ohne Bezug zum Kind
        $rows = DB::table('email_dispatches')->where('message_type', 'hearing_invitation')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['sent', 'sent'], $rows->pluck('status')->all());
        $dump = (string) json_encode($rows, JSON_UNESCAPED_UNICODE);
        foreach ([$this->student->id, $hearing->id, 'Zoë', 'Bärtschi'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $dump);
        }
        // Mail-Protokoll (#315) zeigt die Art neutral
        $this->signIn('admin');
        $this->get('/admin/mail/protokoll')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mails', fn ($mails): bool => collect($mails)->contains('type', 'Gesprächstermin Übertritt')));
    }

    /** #864: Die Vorschau zeigt Betreff und Text genau so, wie die Einladung hinausgeht, auch nach einer Änderung. */
    public function test_vorschau_gleicht_der_versendeten_einladung(): void
    {
        $this->referred();
        $this->signIn('school_head');
        $invite = function (string $intro, string $participants): void {
            $values = [];
            $this->get($this->pageUrl())->assertOk()->assertInertia(function (AssertableInertia $page) use (&$values): void {
                $values = $page->toArray()['props']['cases'][0]['hearing']['mail_values'];
            });
            $this->assertStringContainsString($intro, $values['einleitung']);
            $this->assertStringContainsString(now()->addDays(14)->locale('de')->isoFormat('dddd, DD.MM.YYYY'), $values['termin']);
            $this->assertSame($participants, $values['teilnehmende']);
            $preview = $this->postJson('/vorschau/mail/gespraechstermin', ['values' => $values])->assertOk()->json();

            Mail::fake();
            $this->post($this->url(suffix: '/einladung'))->assertSessionHasNoErrors();
            $mails = Mail::sent(BoardHearingInvitationMail::class);
            $this->assertNotEmpty($mails);
            foreach ($mails as $mail) {
                $this->assertSame($values, $mail->previewValues());
                $this->assertSame($mail->envelope()->subject, $preview['subject']);
                $this->assertEquals($mail->content()->with['blocks'], $preview['blocks']);
            }
        };
        $both = 'Erfundene Schulleitung (Schulleitung Primarschule), Erfundene Sek-Lehrperson (Lehrperson Sekundarschule)';

        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $invite('Sie sind zu folgendem Gespräch', $both);
        // nochmals ohne Änderung: kein «geändert»
        $invite('Sie sind zu folgendem Gespräch', $both);
        // geändert, ohne Ort und ohne Lehrperson der Sek
        $this->put($this->url(), $this->data($this->hearing()->lock_version, ['place' => '', 'secondary_teacher_name' => '', 'secondary_teacher_email' => '']))->assertSessionHasNoErrors();
        $invite('haben sich geändert', 'Erfundene Schulleitung (Schulleitung Primarschule)');
    }

    public function test_geaendert_seit_einladung_und_veralteter_auftrag(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data(0, ['secondary_teacher_name' => '', 'secondary_teacher_email' => '']))->assertSessionHasNoErrors();
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasNoErrors();
        Mail::assertSent(BoardHearingInvitationMail::class, 1);
        $version = $this->hearing()->lock_version;

        $this->put($this->url(), $this->data($version, ['time' => '18:00', 'secondary_teacher_name' => '', 'secondary_teacher_email' => '']))->assertSessionHasNoErrors();
        $this->assertTrue($this->hearing()->changedSinceNotice());
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cases.0.hearing.changed_since_notice', true)
            ->whereNot('cases.0.hearing.notified_at', null));

        // ein Auftrag mit älterem Stand sendet nicht
        $hearing = $this->hearing();
        (new SendBoardHearingInvitation($hearing->id, $hearing->organization_id, SendBoardHearingInvitation::SCHOOL_HEAD, false, $version))->handle();
        Mail::assertSent(BoardHearingInvitationMail::class, 1);
        $this->assertTrue(DB::table('security_events')->where('action', 'board_hearing.invitation_skipped')->exists());

        // ein Auftrag aus einer zurückgespielten Sicherung auch nicht (Auflage 1534)
        RestoreHold::hold();
        (new SendBoardHearingInvitation($hearing->id, $hearing->organization_id, SendBoardHearingInvitation::SCHOOL_HEAD, false, $hearing->lock_version))->handle();
        Mail::assertSent(BoardHearingInvitationMail::class, 1);
        RestoreHold::confirm($this->round->refresh());

        $this->post($this->url(suffix: '/einladung'))->assertSessionHasNoErrors();
        Mail::assertSent(BoardHearingInvitationMail::class, 2);
        Mail::assertSent(BoardHearingInvitationMail::class, fn (BoardHearingInvitationMail $m): bool => $m->changed);
        $this->assertFalse($this->hearing()->changedSinceNotice());
    }

    public function test_ohne_erlaubte_adresse_keine_einladung(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        SendingMunicipality::query()->update(['domain' => 'andere-schule.example']);
        $this->post($this->url(suffix: '/einladung'))->assertSessionHasErrors('hearing');
        Mail::assertNothingSent();
        $this->assertNull($this->hearing()->notified_at);
    }

    public function test_termin_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $hearing = $this->hearing();
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);

        $this->put($this->url(), $this->data($hearing->lock_version, ['place' => 'Fremd']))->assertNotFound();
        $this->post($this->url(suffix: '/einladung'))->assertNotFound();
        $this->delete($this->url().'?lock_version='.$hearing->lock_version)->assertNotFound();

        config(['registry.organization_id' => $hearing->organization_id]);
        $this->assertSame(self::PLACE, $this->hearing()->place);
        Mail::assertNothingSent();
    }

    // ── Löschen ──────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_loeschen_mit_locking_und_bei_nicht_eintretend(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $this->delete($this->url().'?lock_version=5')->assertSessionHasErrors('lock_version');
        $this->assertSame(1, BoardHearing::query()->count());

        $details = app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(1, $details['board_hearings']);
        $this->assertSame(0, BoardHearing::query()->count());
        // nicht eintretend: kein neuer Termin
        $this->put($this->url(), $this->data())->assertSessionHasErrors('hearing');
    }

    public function test_geloescht_sobald_der_entscheid_erfasst_ist(): void
    {
        $this->referred();
        $this->signIn('admin');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $hearingId = $this->hearing()->id;
        $board = PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->firstOrFail();
        $service = app(BoardDecisionService::class);
        $base = [
            'referred_on' => $board->referred_on?->toDateString(), 'decided_on' => null, 'division' => null,
            'levels' => [], 'decision_reference' => null, 'notified_on' => null,
        ];

        // nur Überweisung geändert: Termin bleibt
        $board = $service->recordBoard($this->student, $base, $board->lock_version);
        $this->assertSame(1, BoardHearing::query()->count());

        // Entscheid erfasst: Termin gelöscht, Protokoll nur mit IDs und Grund
        $service->recordBoard($this->student, ['decided_on' => now()->toDateString(), 'division' => 'B', 'hearing_absence' => 'not_attended'] + $base, $board->lock_version);
        $this->assertSame(0, BoardHearing::query()->count());
        $event = DB::table('security_events')->where('action', 'board_hearing.deleted')->sole();
        $details = (array) json_decode((string) $event->details, true);
        $this->assertSame($hearingId, $details['hearing_id']);
        $this->assertSame($this->student->id, $details['student_id']);
        $this->assertSame('decided', $details['reason']);
        foreach ([self::PLACE, self::HEAD_EMAIL, self::TEACHER_EMAIL, 'Erfundene Schulleitung'] as $value) {
            $this->assertStringNotContainsString($value, (string) $event->details);
        }
        // kein neuer Termin nach dem Entscheid
        $this->put($this->url(), $this->data())->assertSessionHasErrors('hearing');
    }

    public function test_geloescht_mit_kind_und_einschulung(): void
    {
        $this->referred();
        $this->referred($this->foreignStudent);
        BoardHearing::factory()->create(['transition_student_id' => $this->student->id]);
        BoardHearing::factory()->create(['transition_student_id' => $this->foreignStudent->id]);
        // Kind einer anderen Einschulung bleibt
        $otherRound = TransitionRound::factory()->create(['school_year_start' => (int) now()->year + 3]);
        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $otherRound->id]);
        $otherStudent = TransitionStudent::factory()->create(['transition_class_id' => $otherClass->id]);
        $other = BoardHearing::factory()->create(['transition_student_id' => $otherStudent->id]);

        $this->student->forceDelete();
        $this->assertSame(2, BoardHearing::query()->withoutGlobalScopes()->count());

        /** @var TransitionRound $round */
        $round = $this->round;
        $round->forceDelete();
        $this->assertSame(1, BoardHearing::query()->withoutGlobalScopes()->count());
        $this->assertTrue(BoardHearing::query()->withoutGlobalScopes()->whereKey($other->id)->exists());
    }

    // ── Migrationen ──────────────────────────────────────────────────────────────────────────────────────────────

    public function test_tabelle_checks_und_migration_hin_und_zurueck(): void
    {
        $hearing = BoardHearing::factory()->create();
        // Lehrperson nur mit Adresse (Paar)
        try {
            DB::transaction(fn () => DB::table('board_hearings')->where('id', $hearing->id)->update(['secondary_teacher_email' => null]));
            $this->fail('CHECK Paar Lehrperson hat nicht gegriffen');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        try {
            DB::transaction(fn () => DB::table('board_hearings')->where('id', $hearing->id)->update(['place' => '']));
            $this->fail('CHECK Ort hat nicht gegriffen');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // eine Zeile je Kind
        try {
            DB::transaction(fn () => BoardHearing::factory()->create(['transition_student_id' => $hearing->transition_student_id]));
            $this->fail('Zweiter Termin je Kind');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        /** @var Migration $migration */
        $migration = require base_path(self::TABLE_MIGRATION);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Zeilen');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $hearing->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('board_hearings'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('board_hearings'));
    }

    public function test_versandprotokoll_erlaubt_einladung_und_rueckbau(): void
    {
        $round = TransitionRound::factory()->create();
        $row = fn (string $type): array => [
            'id' => (string) Str::uuid7(), 'organization_id' => $round->organization_id, 'transition_round_id' => $round->id,
            'message_type' => $type, 'recipient_email' => 'sl.beispiel@example.org', 'status' => 'sent',
        ];
        DB::table('email_dispatches')->insert($row('hearing_invitation'));
        DB::table('email_dispatches')->insert($row('second_talk_notice'));

        // spätere Erweiterungen des CHECK (#224 Elternzugang, #205) zuerst zurücknehmen
        /** @var Migration $parentAccess */
        $parentAccess = require base_path(self::PARENT_ACCESS_DISPATCH_MIGRATION);
        // Terminbestätigung (#292) baut auf dem CHECK des Elternzugangs auf: zuerst zurück
        // Erinnerung Unterschriften (#326) baut auf der Terminbestätigung auf: zuerst zurück
        // Einmalcode des Elternzugangs (#322) baut auf der Erinnerung auf: zuerst zurück
        // Hinweis auf neue Elternadressen (#723) baut darauf auf: zuerst zurück
        // Einladung einer zweiten Person (#846) baut darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_101200_add_person_invitations_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_100500_add_parent_new_address_to_email_dispatches.php'))->down();
        // Mails zum Standortgespräch (#744) bauen darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_100100_add_talk_date_mails.php'))->down();
        (require base_path('database/migrations/2026_12_28_090200_add_access_code_to_email_dispatches.php'))->down();
        // Klassenzuteilung im Elternzugang (#739) baut auf den Erinnerungen auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_000300_add_class_announcement_for_parents.php'))->down();
        (require base_path('database/migrations/2026_12_27_016000_add_task_reminder_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_21_010200_add_one_time_code_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_20_010600_add_signature_reminder_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_18_020400_add_parent_appointment_to_email_dispatches.php'))->down();
        $parentAccess->down();
        /** @var Migration $zweitgespraech */
        $zweitgespraech = require base_path(self::ZWEITGESPRAECH_DISPATCH_MIGRATION);
        $zweitgespraech->down();
        /** @var Migration $later */
        $later = require base_path(self::LATER_DISPATCH_MIGRATION);
        $later->down();

        /** @var Migration $migration */
        $migration = require base_path(self::DISPATCH_MIGRATION);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Einträge');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        DB::table('email_dispatches')->where('message_type', 'hearing_invitation')->delete();
        $migration->down();
        try {
            DB::transaction(fn () => DB::table('email_dispatches')->insert($row('hearing_invitation')));
            $this->fail('Nach dem Rückbau noch erlaubt');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        // ältere Art bleibt erlaubt
        DB::table('email_dispatches')->insert($row('second_talk_notice'));
        $migration->up();
        DB::table('email_dispatches')->insert($row('hearing_invitation'));
        $this->assertSame(3, DB::table('email_dispatches')->count());
        $later->up();
        $zweitgespraech->up();
        $parentAccess->up();
    }

    /** #1012, Auflage 2523 */
    public function test_einladungsbrief_bei_geschuetzten_kontaktangaben_nur_fuer_die_administration(): void
    {
        $this->referred();
        $url = $this->url(suffix: '/einladung.pdf');
        $this->signIn('school_head');
        $this->put($this->url(), $this->data())->assertSessionHasNoErrors();
        $this->get($url)->assertOk();
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $this->get($url)->assertForbidden();
        $this->assertStringContainsString('hearing_letter', (string) DB::table('security_events')->where('action', 'protected_contacts.refused')->sole()->details);
        $this->signIn('admin');
        $this->get($url)->assertOk();
    }
}
