<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Access\MailSettingsNotice;
use App\Mail\AccessReviewMail;
use App\Mail\MailSettingsChangedMail;
use App\Mail\Templates\MailTemplates;
use App\Models\EmailDispatch;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\User;
use App\Standards\Standards;
use App\Standards\StandardSettings;
use App\Support\Organization;
use App\Support\RegistrySettings;
use DateTimeImmutable;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AssignmentReviewOverdue;
use EduKSX\Core\Access\AssignmentReviewsDue;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Security\SecurityHoldOverdue;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Ausgaben, Technik-Sicht und Mitteilungen im neuen Rollenmodell (#322 Auflagen 1330, 1354, 1357, 1359; #425). Erfundene Daten. */
final class RoleModelOutputTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        app(Settings::class)->set([RegistrySettings::SCHOOL_HEAD_EMAIL => 'schulleitung@schule.example'], null);
    }

    protected function tearDown(): void
    {
        AccessAudit::using(null);
        parent::tearDown();
    }

    /** Kind mit abgeschlossenem Formular, ZE1, signiertem und eingescanntem Formular. */
    private function documents(): void
    {
        $this->createClassWithStudents();
        $this->student->forceFill(['nationality_code' => 'CH', 'first_language_code' => 'de'])->save();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => 'agreed', 'submitted_at' => now()]);
        $pdf = "%PDF-1.4\n% erfunden\n%%EOF\n";
        $request = new SignatureRequest;
        $request->forceFill(['transition_student_id' => $this->student->id, 'document_kind' => SignatureRequest::KIND_FORM, 'status' => 'stored', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(), 'signed_sha256' => hash('sha256', $pdf), 'includes_second_stage' => false])->save();
        $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
        $document->setPdf($pdf, SignedDocument::keyRefFor(SignatureRequest::KIND_FORM));
        $document->save();
        $scan = new PaperScan(['transition_student_id' => $this->student->id, 'document' => 'formular', 'pages' => 1, 'delete_after' => now()->addYear()]);
        $scan->setPdf($pdf);
        $scan->save();
    }

    /** Nur der Eintrag zu Nationalität und Erstsprache lässt sich nicht schreiben. */
    private function brokenAudit(): void
    {
        AccessAudit::using(function (array $entry): void {
            if (str_contains((string) json_encode($entry), 'read_protected')) {
                throw new \RuntimeException('nicht schreibbar');
            }
        });
    }

    /** @return array<string, array{string}> */
    public static function downloads(): array
    {
        return [
            'Formular' => ['formular.pdf'],
            'signiertes Formular' => ['unterschrift/signiert-formular.pdf'],
            'Scan des Formulars' => ['scan/formular.pdf'],
        ];
    }

    #[DataProvider('downloads')]
    public function test_ausgabe_steht_mit_dem_kind_im_protokoll_und_unterbleibt_ohne_protokoll(string $file): void
    {
        $this->documents();
        $this->useLegacyForms();
        $this->switchOn();
        $this->login($this->account('pedagogy.principal'));
        $url = '/verwaltung/kinder/'.$this->student->id.'/'.$file;
        $this->get($url)->assertOk();
        $protected = array_values(array_filter($this->entries(), fn (array $e): bool => ($e['ability'] ?? null) === 'transition_students.read_protected'));
        $this->assertCount(1, $protected, (string) json_encode($this->entries()));
        $this->assertStringContainsString($this->student->id, (string) json_encode($protected));

        $this->brokenAudit();
        $response = $this->get($url)->assertStatus(503)->assertSee(AccountRights::NOT_LOGGED);
        $this->assertStringNotContainsString('%PDF', (string) $response->getContent());
    }

    /** Das Formular zeigt Nationalität und Erstsprache: ohne deren Recht weder signiert noch als Scan. */
    public function test_formular_nur_mit_recht_auf_nationalitaet_und_erstsprache(): void
    {
        $this->documents();
        $user = $this->signIn('school_head');
        $base = '/verwaltung/kinder/'.$this->student->id;
        $this->get($base.'/unterschrift/signiert-formular.pdf')->assertOk();
        $this->get($base.'/scan/formular.pdf')->assertOk();

        /** @var array<string, list<string>> $roles */
        $roles = config('eduksx.access.roles');
        config(['eduksx.access.roles' => array_map(fn (array $rights): array => array_values(array_diff($rights, ['transition_students.read_protected'])), $roles)]);
        $this->assertFalse(AccountRights::has($user, 'transition_students.read_protected'));
        $this->get($base.'/unterschrift/signiert-formular.pdf')->assertForbidden();
        $this->get($base.'/scan/formular.pdf')->assertForbidden();
    }

    public function test_technik_sieht_keine_zahlen_zu_kindern_und_keine_empfaenger(): void
    {
        $this->createClassWithStudents();
        EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'recipient_email' => 'eltern@example.org', 'message_type' => 'second_talk_invite', 'sent_at' => now()]);
        $this->switchOn();

        $this->login($this->account('ict.system_admin'));
        $response = $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rounds_visible', false)->where('round', null)->has('system.checks'));
        $this->assertStringNotContainsString($this->round->name, (string) $response->getContent());
        $this->get('/admin/system')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('retentionVisible', false)->missing('retention')->missing('deferredProps.retention'));
        // weder Empfänger noch Art und Uhrzeit: Sonst liessen sich Zweitgespräche und Anhörungen zählen
        $this->get('/admin/mail/protokoll')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('mails', 1)
            ->where('mails.0.recipient', null)->where('mails.0.type', null)->where('mails.0.at', now()->setTimezone('Europe/Zurich')->toDateString()));

        $this->login($this->account('ict.system_admin', 'administration.pupils_head'));
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('rounds_visible', true)->where('round.name', $this->round->name));
        $this->get('/admin/system')->assertInertia(fn (AssertableInertia $page) => $page->where('retentionVisible', true));
        $this->assertStringContainsString('eltern@example.org', (string) $this->get('/admin/mail/protokoll')->getContent());
    }

    public function test_aenderung_am_mailversand_geht_an_die_schulleitung(): void
    {
        $save = fn (string $name) => $this->put('/admin/mail/absender', ['values' => ['mail.from_name' => $name]])->assertSessionHasNoErrors();
        $this->signIn('admin');
        $save('Vorher');
        Mail::assertNotQueued(MailSettingsChangedMail::class);

        $this->switchOn();
        $this->login($this->account('ict.system_admin'));
        $save('Nachher');
        Mail::assertQueued(MailSettingsChangedMail::class, 1);
        Mail::assertQueued(MailSettingsChangedMail::class, fn (MailSettingsChangedMail $mail): bool => $mail->hasTo('schulleitung@schule.example')
            && ! str_contains($mail->render(), 'Nachher'));
        $save('Nachher');
        Mail::assertQueued(MailSettingsChangedMail::class, 1);   // unverändert: keine Mitteilung

        $this->postJson('/admin/einstellungen/e-mail-verbindungen', ['name' => 'Nur Protokoll', 'provider' => 'log', 'from_address' => 'versand@schule.example'])->assertSuccessful();
        Mail::assertQueued(MailSettingsChangedMail::class, 2);

        $this->put('/admin/mail/signatur', ['signature' => 'Erfundene Signatur'])->assertSessionHasNoErrors();
        Mail::assertQueued(MailSettingsChangedMail::class, 3);
        // der Text der Mitteilung selbst ist fest
        $this->put('/admin/mail/vorlagen/'.MailSettingsChangedMail::TEMPLATE.'/standard', ['subject' => 'x', 'body' => '{signatur}'])->assertSessionHasErrors('body');
        Mail::assertQueued(MailSettingsChangedMail::class, 3);
        // Zurückstellen auf den Standard (#960): eine Signatur zählt, ein Termin nicht
        app(StandardSettings::class)->set(['rounds.info_event' => '01-30', MailTemplates::SIGNATURE_SECONDARY => '{schule}']);
        app(Standards::class)->reset(['rounds.info_event'], null);
        Mail::assertQueued(MailSettingsChangedMail::class, 3);
        app(Standards::class)->reset([MailTemplates::SIGNATURE_SECONDARY], null);
        Mail::assertQueued(MailSettingsChangedMail::class, 4);
    }

    /** Die Technik kann die Mitteilung nicht umgehen, indem sie zuerst die Adresse ändert oder leert. */
    public function test_neue_adresse_der_schulleitung_geht_auch_an_die_bisherige(): void
    {
        $this->switchOn();
        $this->login($this->account('ict.system_admin'));
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::SCHOOL_HEAD_EMAIL => '']])->assertSessionHasErrors(RegistrySettings::SCHOOL_HEAD_EMAIL);
        Mail::assertNotQueued(MailSettingsChangedMail::class);
        $this->put('/admin/einstellungen', ['values' => [RegistrySettings::SCHOOL_HEAD_EMAIL => 'neu@schule.example']])->assertSessionHasNoErrors();
        foreach (['schulleitung@schule.example', 'neu@schule.example'] as $address) {
            Mail::assertQueued(MailSettingsChangedMail::class, fn (MailSettingsChangedMail $mail): bool => $mail->hasTo($address));
        }
    }

    /** Auflage 1362: zweiter Weg neben der Mail, nur für die zweite Stelle. */
    public function test_hinweis_zum_mailversand_ohne_mail(): void
    {
        $this->switchOn();
        $technician = $this->account('ict.system_admin');
        $accounts = ['pedagogy.principal' => true, 'administration.pupils' => false];
        $notice = function (User $user): ?string {
            $this->login($user);

            return $this->get('/verwaltung/einschulungen')->assertOk()->inertiaProps('mailNotice');
        };
        $this->assertNull($notice($this->account('pedagogy.principal')));
        app(Settings::class)->set([RegistrySettings::SCHOOL_HEAD_EMAIL => ''], null);   // die Mail erreicht niemanden
        $this->login($technician);
        $this->put('/admin/mail/absender', ['values' => ['mail.from_name' => 'Nachher']])->assertSessionHasNoErrors();
        foreach ($accounts as $function => $visible) {
            $text = $notice($this->account($function));
            $this->assertSame($visible, $text !== null, $function);
        }
        $this->login($this->account('board.president'));
        $this->get('/verwaltung/rechte/zuweisungen')->assertOk()->assertSee('hat die Technik den E-Mail-Versand geändert');
        $this->travel(31)->days();
        $this->assertNull(MailSettingsNotice::for($this->account('pedagogy.principal')));
    }

    /** Auflage 1360: Was der Core nur einmal meldet, holt die Registry nach. */
    public function test_nicht_verschickte_mitteilung_wird_nachgeholt(): void
    {
        $settings = app(Settings::class);
        $settings->set([RegistrySettings::SCHOOL_HEAD_EMAIL => ''], null);
        AssignmentReviewOverdue::dispatch(Organization::id(), 'GEHEIME-KENNUNG', true);
        LastOrgAdminSuspended::dispatch(Organization::id(), 'GEHEIME-KENNUNG');
        $this->assertDatabaseMissing('settings', ['value' => 'GEHEIME-KENNUNG']);
        $this->artisan('registry:mitteilungen-nachholen')->assertFailed();
        Mail::assertNotQueued(AccessReviewMail::class);

        $settings->set([RegistrySettings::SCHOOL_HEAD_EMAIL => 'schulleitung@schule.example'], null);
        $this->account('org_admin');   // die Verwaltung ist wieder besetzt: diese Meldung entfällt
        $this->artisan('registry:mitteilungen-nachholen')->assertSuccessful();
        $this->artisan('registry:mitteilungen-nachholen')->assertSuccessful();
        Mail::assertQueued(AccessReviewMail::class, 1);
        Mail::assertQueued(AccessReviewMail::class, fn (AccessReviewMail $mail): bool => $mail->kind === 'review_escalated');
    }

    public function test_jeder_ueberfaellige_halt_wird_gemeldet_und_ohne_adresse_wiederholt(): void
    {
        foreach (['halt-eins', 'halt-zwei'] as $hold) {
            SecurityHoldOverdue::dispatch(Organization::id(), $hold, '2027-02-01');
        }
        Mail::assertQueued(AccessReviewMail::class, 2);

        app(Settings::class)->set([RegistrySettings::SCHOOL_HEAD_EMAIL => ''], null);
        LastOrgAdminSuspended::dispatch(Organization::id(), 'zuweisung');   // hält die Sperre nicht auf
        $this->expectException(\RuntimeException::class);   // der Core wiederholt den Halt mit dem nächsten Lauf
        SecurityHoldOverdue::dispatch(Organization::id(), 'halt-drei', '2027-02-01');
    }

    public function test_faellige_ueberpruefung_geht_einmal_je_woche_an_die_zustaendigen(): void
    {
        $admin = $this->account('org_admin');
        $disabled = $this->account('org_admin');
        $disabled->forceFill(['disabled_at' => now()])->save();
        $organization = Organization::id();
        $due = fn () => AssignmentReviewsDue::dispatch($organization, 3, new DateTimeImmutable('2027-02-01 12:00:00 UTC'));
        $due();
        $due();
        Mail::assertQueued(AccessReviewMail::class, 1);
        Mail::assertQueued(AccessReviewMail::class, function (AccessReviewMail $mail) use ($admin): bool {
            $html = $mail->render();
            $this->assertStringContainsString('01.02.2027', $html);
            $this->assertStringNotContainsString((string) $admin->name, $html);

            return $mail->hasTo($admin->email) && $mail->kind === 'reviews_due';
        });
        $this->travel(8)->days();
        $due();
        Mail::assertQueued(AccessReviewMail::class, 2);

        // fremde Schule: nichts
        AssignmentReviewsDue::dispatch('00000000-0000-4000-8000-00000000abcd', 1, new DateTimeImmutable);
        Mail::assertQueued(AccessReviewMail::class, 2);
    }

    /** @return array<string, array{string, callable(string): void}> */
    public static function controlEvents(): array
    {
        return [
            'überfällig' => ['review_overdue', fn (string $o) => AssignmentReviewOverdue::dispatch($o, 'GEHEIME-KENNUNG', false)],
            'eskaliert' => ['review_escalated', fn (string $o) => AssignmentReviewOverdue::dispatch($o, 'GEHEIME-KENNUNG', true)],
            'letzte Administration' => ['last_admin_suspended', fn (string $o) => LastOrgAdminSuspended::dispatch($o, 'GEHEIME-KENNUNG')],
            'Halt' => ['hold_overdue', fn (string $o) => SecurityHoldOverdue::dispatch($o, 'GEHEIME-KENNUNG', '2027-02-01')],
        ];
    }

    #[DataProvider('controlEvents')]
    public function test_eskalation_geht_an_die_kontrolle_sonst_an_die_schulleitung(string $kind, callable $fire): void
    {
        $this->account('org_admin');
        $fire(Organization::id());
        Mail::assertQueued(AccessReviewMail::class, fn (AccessReviewMail $mail): bool => $mail->kind === $kind && $mail->hasTo('schulleitung@schule.example')
            && ! str_contains($mail->render(), 'GEHEIME-KENNUNG'));

        $this->travel(8)->days();
        $officer = $this->account('governance.data_protection_officer');
        $fire(Organization::id());
        Mail::assertQueued(AccessReviewMail::class, 2);
        Mail::assertQueued(AccessReviewMail::class, fn (AccessReviewMail $mail): bool => $mail->hasTo($officer->email));
        $this->assertSame(0, User::query()->where('email', 'schulleitung@schule.example')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
