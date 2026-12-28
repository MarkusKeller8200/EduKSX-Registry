<?php

namespace Tests\Feature;

use App\Mail\DecisionPdfParentsMail;
use App\Mail\MailGroup;
use App\Models\EmailDispatch;
use App\Models\ParentMailRequest;
use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormPdf;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\ParentDecisionMail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * PDF des Zuteilungsentscheids auf Wunsch der Eltern per E-Mail (#205, Paket Z6 aus #189, Entscheid D6, Auflagen
 * 623–630): Einstellung, Vermerk, Empfänger:innen, verschlüsseltes PDF ohne Passwort in der Mail, nie die Rückseite,
 * Rechte (eigene Klasse, ZE2 nur mit Stufe 2), Protokoll. Nur erfundene Daten.
 */
final class ParentDecisionMailTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const MIGRATION = 'database/migrations/2026_12_13_060100_create_parent_mail_requests.php';

    private const DISPATCH_MIGRATION = 'database/migrations/2026_12_14_060100_add_decision_pdf_parents_to_email_dispatches.php';

    private const PARENT_ACCESS_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_030600_add_parent_access_to_email_dispatches.php';

    /** Erweiterung um Anfrage und Einladung zum Zweitgespräch (#229, #230) */
    private const ZWEITGESPRAECH_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_020200_add_second_talk_request_to_email_dispatches.php';

    private TransitionGuardian $mother;

    private TransitionGuardian $father;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Rückseite in der Einschulung und erforderlich: darf trotzdem nie mitgehen
        $this->requireSpecialNeeds($this->student);
        config(['registry.parent_mail.enabled' => true]);
        $this->mother = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        $this->father = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Elternteil', 'first_name' => 'Emil', 'email' => 'emil.elternteil@eltern.example']);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'special_needs_completed_at' => now()])
            ->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'disagreed', 'decided_on' => '2027-02-20']);
    }

    private function url(string $document = 'ze1', string $suffix = '', ?TransitionStudent $student = null): string
    {
        return '/uebertritt/kinder/'.($student ?? $this->student)->id.'/eltern-mail/'.DocumentPath::of($document).$suffix;
    }

    /** @param  list<string>|null  $recipients */
    private function send(string $document = 'ze1', ?array $recipients = null): TestResponse
    {
        return $this->postJson($this->url($document, '/senden'), ['recipients' => $recipients ?? [$this->mother->id, $this->father->id]]);
    }

    private static function bytes(DecisionPdfParentsMail $mail): string
    {
        $attachments = $mail->attachments();
        self::assertCount(1, $attachments);
        /** @var Attachment $attachment */
        $attachment = $attachments[0];

        return (string) $attachment->attachWith(fn (string $path): string => '', fn (callable $data): string => (string) $data());
    }

    public function test_einstellung_aus_kein_knopf_und_404(): void
    {
        config(['registry.parent_mail.enabled' => false]);
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('parent_mail', null));
        $this->post($this->url())->assertNotFound();
        $this->delete($this->url())->assertNotFound();
        $this->send()->assertNotFound();
        $this->assertSame(0, ParentMailRequest::query()->count());
        Mail::assertNotSent(DecisionPdfParentsMail::class);
        $this->assertFalse(ParentDecisionMail::enabled());
        // Vorgabe in der Konfiguration: aus
        $this->assertFalse((bool) env('REGISTRY_PARENT_DECISION_MAIL', false));
    }

    public function test_versand_nur_mit_vermerk(): void
    {
        $link = $this->signInTeacher();
        $this->send()->assertStatus(422)->assertJsonValidationErrors('parent_mail');
        Mail::assertNotSent(DecisionPdfParentsMail::class);

        $this->post($this->url())->assertRedirect()->assertSessionHasNoErrors();
        $request = ParentMailRequest::query()->sole();
        $this->assertSame('ze1', $request->document);
        $this->assertSame($link->transition_teacher_id, $request->transition_teacher_id);
        $this->assertNotNull($request->requested_at);
        // wiederholt: kein zweiter Vermerk
        $this->post($this->url())->assertRedirect();
        $this->assertSame(1, ParentMailRequest::query()->count());

        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parent_mail.documents.0.document', 'ze1')
            ->where('parent_mail.documents.0.requested', true)
            ->where('parent_mail.documents.0.requested_by', 'Klara Lehrperson')
            ->where('parent_mail.documents.0.decided', true)
            ->has('parent_mail.documents', 1)
            ->where('parent_mail.recipients.0.email', 'erika.elternteil@eltern.example'));

        // Vermerk löschen sperrt den Versand wieder
        $this->delete($this->url())->assertRedirect();
        $this->assertSame(0, ParentMailRequest::query()->count());
        $this->send()->assertStatus(422);
        Mail::assertNotSent(DecisionPdfParentsMail::class);
    }

    public function test_mail_mit_verschluesseltem_pdf_ohne_passwort_und_ohne_namen(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        $response = $this->send()->assertOk()->assertJson(['sent' => 2, 'failed' => 0]);
        $password = (string) $response->json('password');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{12}$/', $password);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $sent = [];
        Mail::assertSent(DecisionPdfParentsMail::class, function (DecisionPdfParentsMail $mail) use (&$sent, $password): bool {
            $this->assertCount(1, $mail->to);
            $sent[] = $mail->to[0]['address'];
            $this->assertSame([], $mail->cc);
            $this->assertSame([], $mail->bcc);
            $this->assertSame(MailGroup::Parents, $mail->mailGroup());
            $mail->assertHasSubject(DecisionPdfParentsMail::SUBJECT);
            foreach (['Zoë', 'Bärtschi', 'Elternteil', $password, 'Zuteilungsentscheid', 'Schulpflege', 'http'] as $value) {
                $this->assertStringNotContainsString($value, DecisionPdfParentsMail::SUBJECT);
                $mail->assertDontSeeInText($value);
            }
            $mail->assertSeeInText('Passwort');
            $pdf = self::bytes($mail);
            $this->assertStringStartsWith('%PDF-', $pdf);
            // AES-256 (Revision 6), Passwort nicht im PDF, Inhalt nicht im Klartext
            $this->assertMatchesRegularExpression('#/Encrypt\s+\d+ 0 R#', $pdf);
            $this->assertMatchesRegularExpression('#/R\s+6#', $pdf);
            $this->assertMatchesRegularExpression('#/CFM\s*/AESV3#', $pdf);
            $this->assertStringNotContainsString($password, $pdf);
            $this->assertStringNotContainsString('Zuteilungsentscheid', $pdf);
            // nur die zwei Seiten des Zuteilungsentscheids (V8), nie die Fördermassnahmen
            $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));

            return true;
        });
        sort($sent);
        $this->assertSame(['emil.elternteil@eltern.example', 'erika.elternteil@eltern.example'], $sent);
        $this->assertNotNull(ParentMailRequest::query()->sole()->last_sent_at);
    }

    public function test_nie_die_rueckseite(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        $pdf = $this->mock(FormPdf::class);
        $pdf->shouldReceive('placementDecisionBytes')->once()
            ->withArgs(fn (TransitionStudent $s, int $stage, bool $withOnsite, ?string $password): bool => $stage === 1 && $withOnsite === false && is_string($password) && $password !== '')
            ->andReturn('%PDF-verschluesselt');
        $pdf->shouldNotReceive('specialNeedsBytes');
        $pdf->shouldNotReceive('formBytes');
        $this->send()->assertOk();

        // keine Mail-Klasse kennt Formular oder Rückseite; nur die Elternmail hat einen Anhang
        foreach (glob(app_path('Mail/*.php')) ?: [] as $file) {
            $code = (string) file_get_contents($file);
            $this->assertStringNotContainsString('specialNeeds', $code, $file);
            $this->assertStringNotContainsString('FormPdf', $code, $file);
        }
        $service = (string) file_get_contents(app_path('Transition/Process/ParentDecisionMail.php'));
        $this->assertStringNotContainsString('specialNeeds', $service);
        $this->assertStringNotContainsString('formBytes', $service);
    }

    public function test_nur_erfasste_erziehungsberechtigte(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        // Erziehungsberechtigte eines anderen Kindes
        $foreign = TransitionGuardian::factory()->create(['transition_student_id' => $this->foreignStudent->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Fremd', 'first_name' => 'Frida', 'email' => 'frida.fremd@eltern.example']);
        $this->send('ze1', [$foreign->id])->assertStatus(422)->assertJsonValidationErrors('recipients');
        $this->send('ze1', [$this->mother->id, $foreign->id])->assertStatus(422);
        // freie Adresse ist keine ID
        $this->send('ze1', ['frei@eltern.example'])->assertStatus(422);
        $this->send('ze1', [])->assertStatus(422);
        // ohne gültige Adresse nicht wählbar
        $this->father->forceFill(['email' => null])->save();
        $this->send('ze1', [$this->father->id])->assertStatus(422);
        Mail::assertNotSent(DecisionPdfParentsMail::class);

        $this->send('ze1', [$this->mother->id])->assertOk()->assertJson(['sent' => 1]);
        Mail::assertSent(DecisionPdfParentsMail::class, 1);
        Mail::assertSent(DecisionPdfParentsMail::class, fn (DecisionPdfParentsMail $m): bool => $m->hasTo('erika.elternteil@eltern.example'));
    }

    public function test_entscheid_muss_erfasst_sein(): void
    {
        PlacementDecision::query()->where('stage', 1)->update(['decided_on' => null]);
        $this->signInTeacher();
        $this->post($this->url());
        $this->send()->assertStatus(422)->assertJsonValidationErrors('parent_mail');
        Mail::assertNotSent(DecisionPdfParentsMail::class);
    }

    public function test_rechte_eigene_klasse_und_ze2_nur_mit_stufe_2(): void
    {
        $this->signInTeacher();
        // andere Klasse: 404
        $this->post($this->url('ze1', '', $this->foreignStudent))->assertNotFound();
        $this->postJson($this->url('ze1', '/senden', $this->foreignStudent), ['recipients' => [$this->mother->id]])->assertNotFound();
        // unbekanntes Dokument (z. B. Rückseite): keine Route
        $this->post('/uebertritt/kinder/'.$this->student->id.'/eltern-mail/rueckseite')->assertNotFound();
        $this->post('/uebertritt/kinder/'.$this->student->id.'/eltern-mail/formular')->assertNotFound();
        // ZE2 ohne Stufe 2: 404, nicht in den Props
        $this->post($this->url('ze2'))->assertNotFound();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->has('parent_mail.documents', 1));
        $this->assertSame(0, ParentMailRequest::query()->count());

        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'parent_consent' => 'agreed', 'decided_on' => '2027-03-10']);
        $this->post($this->url('ze2'))->assertRedirect();
        $this->send('ze2')->assertOk()->assertJson(['sent' => 2]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('parent_mail.documents', 2)->where('parent_mail.documents.1.document', 'ze2'));

        // ohne Anmeldung: kein Zugang
        $this->post('/uebertritt/abmelden');
        $this->post($this->url())->assertRedirect();
        $this->assertSame(1, ParentMailRequest::query()->count());
    }

    public function test_protokoll_ohne_inhalt_passwort_und_kind(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        $password = (string) $this->send()->assertOk()->json('password');

        $dispatches = EmailDispatch::query()->where('message_type', ParentDecisionMail::MESSAGE_TYPE)->get();
        $this->assertCount(2, $dispatches);
        $this->assertEqualsCanonicalizing(['e…@eltern.example', 'e…@eltern.example'], $dispatches->pluck('recipient_email')->all());
        $this->assertSame(['sent'], $dispatches->pluck('status')->unique()->values()->all());
        $this->assertNull($dispatches->first()?->access_link_id);

        $events = DB::table('security_events')->where('action', 'like', 'parent_mail.%')->orderBy('id')->get();
        $this->assertSame(['parent_mail.requested', 'parent_mail.sent'], $events->pluck('action')->all());
        $details = $events->pluck('details')->implode("\n");
        $this->assertStringContainsString($this->student->id, $details);
        $sent = json_decode((string) $events->last()?->details, true);
        $this->assertIsArray($sent);
        $this->assertSame([1, 2], $sent['guardian_positions']);
        $this->assertSame(2, $sent['sent']);

        $history = DB::table('data_changes')->where('subject_type', 'parent_mail_requests')->pluck('changes')->implode("\n");
        $all = $details."\n".$history."\n".DB::table('email_dispatches')->get()->toJson();
        foreach ([$password, 'erika.elternteil', 'emil.elternteil', 'Bärtschi', 'Zoë', '%PDF'] as $value) {
            $this->assertStringNotContainsString($value, $all);
        }
        // Passwort nirgends in der Datenbank oder Sitzung
        foreach (['parent_mail_requests', 'email_dispatches', 'security_events', 'data_changes'] as $table) {
            $this->assertStringNotContainsString($password, DB::table($table)->get()->toJson(), $table);
        }
        $this->assertStringNotContainsString($password, (string) json_encode(session()->all()));
    }

    public function test_fehlgeschlagener_versand_ohne_passwort(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Mailserver nicht erreichbar'));
        $this->send()->assertStatus(502)->assertJson(['password' => null, 'sent' => 0, 'failed' => 2]);
        $this->assertSame(['failed'], EmailDispatch::query()->where('message_type', ParentDecisionMail::MESSAGE_TYPE)->pluck('status')->unique()->values()->all());
        $this->assertTrue(DB::table('security_events')->where('action', 'parent_mail.failed')->exists());
        $this->assertNull(ParentMailRequest::query()->sole()->last_sent_at);
    }

    public function test_fehlermeldung_ohne_elternadresse_im_log(): void
    {
        Exceptions::fake();
        $this->signInTeacher();
        $this->post($this->url());
        Mail::shouldReceive('to')->andThrow(new RuntimeException('550 Mailbox unbekannt <eltern.beispiel@example.org>'));
        $this->send()->assertStatus(502);
        Exceptions::assertReported(fn (RuntimeException $e): bool => ! str_contains($e->getMessage(), '@'));
        Exceptions::assertNotReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), '@'));
    }

    public function test_nicht_eintretend_loescht_vermerke(): void
    {
        $this->signInTeacher();
        $this->post($this->url());
        $this->assertSame(1, ParentMailRequest::query()->count());
        $result = app(NotEnteringService::class)->mark($this->student->fresh() ?? $this->student);
        $this->assertSame(1, $result['parent_mail_requests']);
        $this->assertSame(0, ParentMailRequest::query()->count());
    }

    public function test_passwort_und_adresse(): void
    {
        $passwords = array_map(fn (): string => ParentDecisionMail::password(), range(1, 50));
        $this->assertCount(50, array_unique($passwords));
        $this->assertSame('e…@eltern.example', ParentDecisionMail::maskedAddress('erika.elternteil@eltern.example'));
        $this->assertSame('…', ParentDecisionMail::maskedAddress('ohne-at'));
        // Mails an Eltern sind nur ausserhalb der Produktion einer eigenen Verbindung zuordenbar (#131)
        $this->assertTrue(MailGroup::Parents->routable());
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertFalse(MailGroup::Parents->routable());
        $this->assertSame('Mails an Eltern gehen bis auf Weiteres über die Standard-Verbindung.', MailGroup::Parents->lockedReason());
        $this->app->detectEnvironment(fn (): string => 'testing');
    }

    public function test_versandprotokoll_erlaubt_mailart_und_rueckbau(): void
    {
        $row = fn (string $type): array => [
            'id' => (string) str()->uuid7(), 'organization_id' => $this->round->organization_id, 'transition_round_id' => $this->round->id,
            'message_type' => $type, 'recipient_email' => 'e…@eltern.example', 'status' => 'sent',
        ];
        DB::table('email_dispatches')->insert($row(ParentDecisionMail::MESSAGE_TYPE));
        // spätere Erweiterung des CHECK (#224 Elternzugang) zuerst zurücknehmen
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
        /** @var Migration $migration */
        $migration = require base_path(self::DISPATCH_MIGRATION);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Einträge');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        DB::table('email_dispatches')->where('message_type', ParentDecisionMail::MESSAGE_TYPE)->delete();
        $migration->down();
        try {
            DB::transaction(fn () => DB::table('email_dispatches')->insert($row(ParentDecisionMail::MESSAGE_TYPE)));
            $this->fail('Nach dem Rückbau noch erlaubt');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        DB::table('email_dispatches')->insert($row('hearing_invitation'));
        $migration->up();
        DB::table('email_dispatches')->insert($row(ParentDecisionMail::MESSAGE_TYPE));
        $this->assertSame(2, DB::table('email_dispatches')->count());
        $zweitgespraech->up();
        $parentAccess->up();
    }

    public function test_migration_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        $request = new ParentMailRequest;
        $request->forceFill(['transition_student_id' => $this->student->id, 'document' => 'ze1', 'requested_at' => now()])->save();
        try {
            $migration->down();
            $this->fail('Rückbau trotz Vermerken');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $request->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('parent_mail_requests'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('parent_mail_requests'));
        // CHECK: nur ze1, ze2
        try {
            DB::transaction(fn () => DB::table('parent_mail_requests')->insert([
                'id' => (string) str()->uuid7(), 'organization_id' => $this->student->organization_id,
                'transition_student_id' => $this->student->id, 'document' => 'rueckseite', 'requested_at' => now(),
            ]));
            $this->fail('CHECK hat nicht gegriffen');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
