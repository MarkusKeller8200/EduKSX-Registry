<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Support\SchoolYear;
use App\Transition\Process\RoundSchedule;
use EduKSX\Core\Backup\BackupFeatures;
use EduKSX\Core\Backup\BackupStore;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Einstellungen, System, Entwickler (#63, KONZEPT-ADMIN AD11–AD13, Auflagen 89, 90). Nur erfundene
 * Daten, Adressen unter .example.
 */
final class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function values(array $overrides = []): array
    {
        return ['values' => $overrides + [
            'school_year.cutoff' => '01.08.',
            'rounds.placement_requests_due' => '12.03.',
            'rounds.submission_due' => '30.03.',
            'rounds.second_submission_due' => '23.04.',
            'rounds.links_valid_until' => '15.06.',
            'reminders.default_days_before' => '5',
        ]];
    }

    public function test_rechte(): void
    {
        foreach (['/admin/einstellungen', '/admin/system', '/admin/entwickler'] as $path) {
            $this->get($path)->assertRedirect('/anmelden');
        }
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/admin/einstellungen')->assertForbidden();
        }
        // Schulleitung: Administration ja, Einstellungen, System und Entwickler nein
        $this->signIn('school_head');
        $this->get('/admin/einstellungen')->assertForbidden();
        $this->get('/admin/system')->assertForbidden();
        $this->get('/admin/entwickler')->assertForbidden();
        $this->put('/admin/einstellungen', $this->values())->assertForbidden();
        $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => ($can['settings.write'] ?? null) === false && ($can['developer.read'] ?? null) === false));
    }

    public function test_admin_aendert_einstellungen_mit_protokoll(): void
    {
        $this->signIn('admin');
        $this->get('/admin/einstellungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/einstellungen/index')
            ->has('groups', 12)
            // Rubrik «Stufenübertritt», Tage als TT.MM. (#313)
            ->where('groups.0.label', 'Stufenübertritt')
            ->where('groups.0.settings.0.key', 'school_year.cutoff')
            ->where('groups.0.settings.0.value', '01.08.')
            ->where('groups.0.settings.0.max', 6)
            ->where('groups.0.settings.13.default', '30.03.')
            ->where('groups.0.settings.0.source', 'default')
            // Mail und Kommunikation (#315): nicht mehr unter Einstellungen
            ->missing('mail')
            ->where('groups', fn ($groups): bool => collect($groups)->flatMap(fn ($g) => $g['settings'])->pluck('key')
                ->filter(fn (string $key): bool => str_starts_with($key, 'mail.') || str_starts_with($key, 'invitation.'))->isEmpty()));

        $this->put('/admin/einstellungen', $this->values([
            'rounds.submission_due' => '10.4',
            'reminders.default_days_before' => '7',
            // übergangen: gehört zu «Mail - Kommunikation»
            'mail.from_address' => 'registry@schule.example',
        ]))->assertRedirect('/admin/einstellungen');
        $this->assertNotSame('registry@schule.example', app(Settings::class)->string('mail.from_address'));
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put('/admin/mail/absender', ['values' => ['mail.from_address' => 'registry@schule.example', 'mail.from_name' => 'Registry Sek']])
            ->assertRedirect('/admin/mail/verbindungen');

        app(Settings::class)->flush();
        $this->assertSame('04-10', app(Settings::class)->string('rounds.submission_due'));
        $this->assertSame(7, app(Settings::class)->int('reminders.default_days_before'));
        $this->get('/admin/einstellungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups.0.settings.13.key', 'rounds.submission_due')
            ->where('groups.0.settings.13.value', '10.04.')
            ->where('groups.0.settings.13.source', 'administration'));

        $event = DB::table('security_events')->where('action', 'settings.updated')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('rounds.submission_due', (string) $event->details);

        // Vorgaben für eine neue Einschulung
        $next = SchoolYear::current() + 1;
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('defaultReminderDays', 7)
            ->where('defaultDeadlines.submission_due_on', $next.'-04-10')
            ->where('defaultDeadlines.links_valid_until_on', $next.'-06-15'));

        // Absender der Mails: gilt für jede Mail (Ereignis MessageSending)
        Mail::raw('Erfundener Testinhalt.', fn ($message) => $message->to('klp@schule.example')->subject('Test'));
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame('registry@schule.example', $sent[0]->getOriginalMessage()->getFrom()[0]->getAddress());
        $this->assertSame('Registry Sek', $sent[0]->getOriginalMessage()->getFrom()[0]->getName());
    }

    /** Freie Texte der Schulangaben nur in der Einstellung, nie in der Historie (#983, Auflage 2404); übrige Angaben wie bisher. */
    public function test_freie_texte_der_schulangaben_stehen_nicht_in_der_historie(): void
    {
        $this->signIn('admin');
        foreach (['MERKWERT eins', 'MERKWERT zwei', ''] as $text) {
            $this->put('/admin/einstellungen', $this->values([
                RegistrySettings::PROCESSORS => $text, RegistrySettings::DISTRICT_COUNCIL => $text, 'school.office' => 'Schulverwaltung '.strlen($text),
            ]))->assertSessionHasNoErrors();
            app(Settings::class)->flush();
            $this->assertSame($text, app(Settings::class)->string(RegistrySettings::PROCESSORS));
            $this->assertSame($text, app(Settings::class)->string(RegistrySettings::DISTRICT_COUNCIL));
        }
        $history = DB::table('data_changes')->where('subject_type', 'settings')->get();
        foreach (RegistrySettings::FREE_TEXTS as $key) {
            $entries = $history->where('subject_id', $key);
            $this->assertCount(3, $entries);
            foreach ($entries as $entry) {
                $this->assertSame(['value' => 'changed'], json_decode((string) $entry->changes, true));
            }
        }
        $this->assertStringNotContainsString('MERKWERT', (string) json_encode($history));
        $this->assertStringNotContainsString('MERKWERT', (string) json_encode(DB::table('security_events')->get()));
        $this->assertStringContainsString('Schulverwaltung 13', $history->where('subject_id', 'school.office')->pluck('changes')->implode(' '));
    }

    /** Terminplan als Standardwerte (#562): ein neues Schuljahr erhält alle Termine, Eingaben gehen vor. */
    public function test_neues_schuljahr_erhaelt_alle_termine(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', $this->values(['rounds.links_sent' => '08.02.', 'rounds.decision_letters' => '']))
            ->assertSessionHasNoErrors();
        app(Settings::class)->flush();

        $this->signIn('editor');
        $year = SchoolYear::current() + 1;
        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => $year,
            'submission_due_on' => $year.'-04-02',
            'links_valid_until_on' => $year.'-06-30',
            'placement_requests_due_on' => '',
        ])->assertSessionHasNoErrors();

        $round = TransitionRound::query()->sole();
        foreach ([
            'template_sent_on' => '-01-15', 'data_delivery_due_on' => '-01-27', 'links_sent_on' => '-02-08',
            'assessment_due_on' => '-03-02', 'signatures_due_on' => '-04-09', 'attachments_due_on' => '-05-24',
            'info_event_on' => '-01-21', 'preliminary_talk_due_on' => '-02-12', 'second_talk_report_due_on' => '-03-30',
            'second_talks_from_on' => '-04-05', 'board_meeting_on' => '-06-10', 'effective_on' => '-08-23',
            'gymnasium_exam_on' => '-03-08', 'gymnasium_results_on' => '-03-31', 'placement_from_on' => '-04-26', 'placement_to_on' => '-05-07',
            'submission_due_on' => '-04-02', 'links_valid_until_on' => '-06-30',
            'transfer_talks_from_on' => '-03-03', 'transfer_talks_to_on' => '-03-24', 'board_decision_due_on' => '-06-30',
            'first_regrading_on' => '-12-01',
        ] as $field => $day) {
            $this->assertSame($year.$day, $round->{$field}?->toDateString(), $field);
        }
        // Vorschläge für die Hinweise (#573)
        $this->assertSame(RoundSchedule::DEFAULT_NOTES, $round->schedule_notes);
        // Vorinformation (#577): Jahr vor dem Schulbeginn
        $this->assertSame(($year - 1).'-12-15', $round->pre_information_on?->toDateString());
        // leer im Dialog bzw. ohne Standardwert bleibt leer
        $this->assertNull($round->placement_requests_due_on);
        $this->assertNull($round->second_submission_due_on);
        $this->assertNull($round->decision_letters_on);

        // «Standardwerte einsetzen»: Werte nur für die Formulare, gespeichert bleibt alles
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('default_dates.placement_requests_due_on', $year.'-03-12')
            ->where('default_dates.links_sent_on', $year.'-02-08')
            ->where('default_dates.decision_letters_on', null));
        $this->assertNull($round->refresh()->placement_requests_due_on);
    }

    /** Alle Standardwerte für 2027 (#562, #563): keine Hinweise zur Reihenfolge; nur die Einteilung liegt in den Ferien (#666). */
    public function test_standardwerte_2027_in_richtiger_reihenfolge(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $round->forceFill(RegistrySettings::roundDefaults(2027))->save();
        $round->refresh();

        $this->assertNotContains(null, RoundSchedule::dates($round));
        $this->assertSame([], RoundSchedule::hints($round));
        // kein anderer Standardwert liegt 2027 in den Ferien oder auf einem Wochenende; ZE2 bis Ende April (§ 34 VSV)
        $checks = RoundSchedule::checks($round);
        $this->assertSame(['placement_from_on'], array_column($checks, 'key'));
        $this->assertSame('fällt vollständig in die Frühlingsferien (26.04.–07.05.2027)', $checks[0]['message']);
        $this->assertLessThanOrEqual('2027-04-30', $round->second_submission_due_on?->toDateString());
        $this->assertSame('2026-12-15', $round->pre_information_on?->toDateString());
        $this->assertSame('pre_information_on', RoundSchedule::chronological($round)[0]['key']);
    }

    public function test_einteilung_bis_nicht_vor_von(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $this->put($url, ['lock_version' => $round->lock_version, 'placement_from_on' => '2027-05-07', 'placement_to_on' => '2027-04-26'])
            ->assertSessionHasErrors('placement_to_on');
        // nur «bis» ist erlaubt
        $this->put($url, ['lock_version' => $round->lock_version, 'placement_to_on' => '2027-05-07'])->assertSessionHasNoErrors();
    }

    /** Übertrittsgespräche (#580): «bis» nicht vor «von». */
    public function test_uebertrittsgespraeche_bis_nicht_vor_von(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $this->put($url, ['lock_version' => $round->lock_version, 'transfer_talks_from_on' => '2027-03-24', 'transfer_talks_to_on' => '2027-03-03'])
            ->assertSessionHasErrors('transfer_talks_to_on');
        $this->put($url, ['lock_version' => $round->lock_version, 'transfer_talks_from_on' => '2027-03-03', 'transfer_talks_to_on' => '2027-03-24'])
            ->assertSessionHasNoErrors();
    }

    public function test_vorgabe_der_ferien(): void
    {
        $this->assertSame(
            ['Herbstferien', 'Weihnachtsferien', 'Sportferien', 'Ostern', 'Frühlingsferien', 'Pfingstmontag', 'Sommerferien'],
            array_column(SchoolHolidays::years(SchoolHolidays::periods())[2026], 'name'),
        );
        $this->assertSame(1, preg_match(SchoolHolidays::PATTERN, app(Settings::class)->string(SchoolHolidays::SETTING)));
    }

    public function test_ungueltige_werte_werden_abgelehnt(): void
    {
        $this->signIn('admin');
        $this->put('/admin/einstellungen', $this->values([
            'school_year.cutoff' => '30.02.',
            'rounds.submission_due' => '',
            'rounds.links_valid_until' => '06-15',
            'reminders.default_days_before' => '99',
        ]))->assertSessionHasErrors(['school_year.cutoff', 'rounds.submission_due', 'rounds.links_valid_until', 'reminders.default_days_before']);
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put('/admin/mail/absender', ['values' => ['mail.from_address' => 'kein-mail']])->assertSessionHasErrors(['values.mail.from_address']);

        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'settings.updated')->count());
    }

    /** Tage im Jahr: Eingabe TT.MM., gespeichert MM-TT (#313). */
    public function test_tage_im_jahr_tt_mm(): void
    {
        foreach (['1.8' => '08-01', ' 1.8. ' => '08-01', '29.02.' => '02-29', '31.12.' => '12-31', '' => ''] as $input => $stored) {
            $this->assertSame($stored, RegistrySettings::parseDay((string) $input), (string) $input);
        }
        foreach (['31.04.', '32.01.', '0.5.', '03-31', '31.03.2027', 'August'] as $invalid) {
            $this->assertNull(RegistrySettings::parseDay($invalid), $invalid);
        }
        $this->assertSame('01.08.', RegistrySettings::displayDay('08-01'));
        $this->assertSame('8-1', RegistrySettings::displayDay('8-1'));
    }

    public function test_system_nur_liste_ohne_download(): void
    {
        $dir = sys_get_temp_dir().'/registry-backups-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/geheim-host-db.sql.gz', 'x');
        touch($dir.'/geheim-host-db.sql.gz', time() - 3600);
        touch($dir.'/leer.sql.gz');
        config(['eduksx.backups.operation_path' => $dir]);
        $round = TransitionRound::factory()->open()->create();
        EmailDispatch::factory()->create(['transition_round_id' => $round->id, 'recipient_email' => 'klp@schule.example', 'status' => 'sent']);

        $this->signIn('admin');
        $response = $this->get('/admin/system')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/einstellungen/system')
            ->where('backups.configured', true)
            ->has('backups.items', 2)
            ->where('backups.items.0.status', 'leer')
            ->where('backups.items.1.status', 'vorhanden')
            ->missing('mails')
            ->where('canWrite', true));
        // Mail-Protokoll unter «Mail - Kommunikation» (#315), Recht system.read
        $this->get('/admin/mail/protokoll')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/mail/protokoll')
            ->where('mails.0.recipient', 'klp@schule.example')
            ->where('mails.0.status', 'versandt')
            ->where('mails.0.mailer', '–'));
        $this->assertStringNotContainsString('geheim-host-db', json_encode($response->viewData('page'), JSON_THROW_ON_ERROR));
        $this->get('/admin/system/sicherungen/1')->assertNotFound();

        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    /** #389: Liste über den Baustein des Core; Erstellen, Download und Wiederherstellen bleiben aus (AD13, SI10). */
    public function test_sicherungen_ueber_core_nur_liste(): void
    {
        foreach (['create', 'download', 'restore_command'] as $feature) {
            $this->assertFalse(BackupFeatures::enabled($feature), $feature);
        }
        $this->assertTrue(BackupFeatures::enabled(BackupFeatures::LIST));
        $this->assertTrue(config('eduksx.backups.sensitive'));
        $this->assertSame([], config('eduksx.backups.environments'));
        $this->assertFalse(config('eduksx.backups.routes'));

        // auch der Befehl auf dem Server erstellt in registry keine Sicherung
        $this->artisan('eduksx:sicherung')->assertFailed();
        $refused = DB::table('security_events')->where('action', 'backup.created')->latest('id')->value('details');
        $this->assertNotNull($refused);
        $this->assertStringContainsString('environment', (string) $refused);
        $this->assertSame([], glob(BackupStore::directory().'/*') ?: []);

        // Seite des Core aus; ohne Ordner des Betriebs keine Anzeige
        config(['eduksx.backups.operation_path' => null]);
        $this->signIn('admin');
        $this->get('/admin/sicherungen')->assertNotFound();
        $this->get('/admin/system')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('backups.configured', false)
            ->has('backups.items', 0));

        // Liste ausgeschaltet: keine Anzeige, auch mit Ordner
        $dir = sys_get_temp_dir().'/registry-backups-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/sicherung.sql.gz', 'x');
        config(['eduksx.backups.operation_path' => $dir, 'eduksx.backups.features.list' => false]);
        $this->get('/admin/system')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('backups.configured', false)
            ->has('backups.items', 0));

        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    /** #388: Zustand, Version und Umgebung aus dem Core; von der Umgebung nur «gesetzt», nie ein Wert (Auflage 2161). */
    public function test_system_aus_dem_core_ohne_werte_der_umgebung(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v99.0.0'])]);
        putenv('EDUKSX_ACCOUNT_CONTACT=geheime-stelle@schule.example');
        putenv('EDUKSX_FEDERATION_IDENT_SECRET=fake-secret-388');
        try {
            $this->signIn('admin');
            $response = $this->get('/admin/system')->assertOk();
        } finally {
            putenv('EDUKSX_ACCOUNT_CONTACT');
            putenv('EDUKSX_FEDERATION_IDENT_SECRET');
        }
        $props = $response->viewData('page')['props'];
        $json = json_encode($props['overview'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('geheime-stelle', $json);
        $this->assertStringNotContainsString('fake-secret-388', $json);
        $set = array_column($props['overview']['environment'], 'set', 'name');
        $this->assertTrue($set['EDUKSX_ACCOUNT_CONTACT']);
        $this->assertTrue($set['EDUKSX_FEDERATION_IDENT_SECRET']);
        $this->assertFalse($set['EDUKSX_ERASURE_KEY']);
        foreach ($props['overview']['environment'] as $item) {
            $this->assertSame(['name', 'group', 'meaning', 'set'], array_keys($item));
        }
        $this->assertContains('migrations', array_column($props['overview']['checks'], 'name'));
        // eigene Prüfungen stehen in ihren Abschnitten, nicht doppelt; keine gescheiterte und keine unbekannte Prüfung
        $this->assertSame([], array_intersect(['EduKSX-Ident', 'Rollen und Rechte', 'Prüfungen'], array_column($props['overview']['checks'], 'area')));
        $this->assertSame('Anmeldung', $props['ident'][0]['name']);
        $this->assertSame('Stellung', $props['roleModel'][0]['name']);
        // Prüfung auf neue Versionen nur als Opt-in
        $this->assertFalse($props['overview']['update']['enabled']);
        Http::assertNothingSent();

        config(['eduksx.system.update_check' => true]);
        $this->get('/admin/system')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.update.newer', true)->where('overview.update.latest', '99.0.0'));
    }

    public function test_entwickler_nur_admin_und_nie_in_produktion(): void
    {
        $this->signIn('admin');
        $this->get('/admin/entwickler')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/einstellungen/entwickler')
            ->has('runtime')
            ->missing('logs'));

        foreach (['production', 'prod'] as $environment) {
            $this->app->detectEnvironment(fn (): string => $environment);
            $this->assertFalse(Gate::forUser(auth()->user())->allows('developer.read'), $environment);
        }
        $this->assertTrue(Gate::forUser(auth()->user())->allows('system.read'));
    }

    public function test_absender_nur_aus_erlaubten_domains(): void
    {
        config(['registry.accounts.allowed_domains' => ['schule.example']]);
        $this->signIn('admin');
        $this->get('/admin/mail/zweiter-faktor')->assertRedirect('/admin/mail/verbindungen');
        $this->put('/admin/mail/absender', ['values' => ['mail.from_address' => 'absender@fremd.example']])
            ->assertSessionHasErrors(['values.mail.from_address']);
        $this->put('/admin/mail/absender', ['values' => ['mail.from_address' => 'registry@schule.example']])
            ->assertSessionHasNoErrors();
        $event = DB::table('security_events')->where('action', 'settings.updated')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"mail_sender_changed":true', (string) $event->details);
    }

    public function test_angaben_der_schule_fuer_das_formular(): void
    {
        config(['registry.accounts.allowed_domains' => ['schule.example']]);
        $this->signIn('admin');
        $this->put('/admin/einstellungen', $this->values(['school.email' => 'person@fremd.example', 'school.name' => '']))
            ->assertSessionHasErrors(['school.email', 'school.name']);
        $this->put('/admin/einstellungen', $this->values([
            'school.name' => 'Sekundarschule Musterhausen', 'school.email' => 'sek@schule.example', 'school.phone' => '',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Sekundarschule Musterhausen', app(Settings::class)->string('school.name'));
        $this->assertSame('sek@schule.example', RegistrySettings::school()['email']);
        $this->get('/admin/einstellungen')->assertInertia(fn ($page) => $page
            ->where('groups.1.label', 'Kontakt und Anschrift Sekundarschule')
            ->where('groups.1.settings.0.key', 'school.name')
            ->where('groups.2.label', 'Adressen und Domains')
            ->where('groups.3.label', 'Primarschulgemeinden')
            ->where('groups.4.label', 'Übertrittsformular'));
    }

    public function test_kontaktzeile_und_platzhalter_aus_der_rubrik(): void
    {
        // #314: eine Stelle für Kontakt und Anschrift, ersetzt REGISTRY_CONTACT
        app(Settings::class)->set([
            'school.name' => 'Sekundarschule Musterhausen', 'school.office' => 'Schulverwaltung', 'school.street' => 'Beispielweg 1',
            'school.locality' => '9999 Musterhausen', 'school.phone' => '044 000 00 00', 'school.email' => 'sek@schule.example', 'school.website' => 'www.schule.example',
        ]);

        $this->assertSame('Schulverwaltung Sekundarschule Musterhausen, Beispielweg 1, 9999 Musterhausen, Tel. 044 000 00 00, sek@schule.example', RegistrySettings::contact());
        $this->assertSame([
            'schule' => 'Sekundarschule Musterhausen',
            'kontakt' => RegistrySettings::contact(),
            'kontaktstelle' => 'Schulverwaltung',
            'strasse' => 'Beispielweg 1',
            'plz_ort' => '9999 Musterhausen',
            'adresse' => 'Beispielweg 1, 9999 Musterhausen',
            'telefon' => '044 000 00 00',
            'email_schule' => 'sek@schule.example',
            'website' => 'www.schule.example',
        ], RegistrySettings::contactPlaceholders());
        $this->assertArrayNotHasKey('requests_address', RegistrySettings::schoolContact());

        app(Settings::class)->set(['school.phone' => '', 'school.email' => '', 'school.office' => '']);
        $this->assertSame('Sekundarschule Musterhausen, Beispielweg 1, 9999 Musterhausen', RegistrySettings::contact());
    }

    public function test_fehlgeschlagene_auftraege_erneut_versuchen(): void
    {
        $this->signIn('school_head');
        $this->post('/admin/system/auftraege-wiederholen')->assertForbidden();

        $this->signIn('admin');
        $this->post('/admin/system/auftraege-wiederholen')->assertRedirect('/admin/system');
        $this->assertSame(0, DB::table('security_events')->where('action', 'system.failed_jobs_retried')->count());

        DB::table('failed_jobs')->insert([
            'uuid' => '0193b000-0000-7000-8000-00000000f001', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['uuid' => '0193b000-0000-7000-8000-00000000f001', 'displayName' => 'Test', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]),
            'exception' => 'Erfundener Fehler', 'failed_at' => now(),
        ]);
        $this->post('/admin/system/auftraege-wiederholen')->assertRedirect('/admin/system');
        $this->assertSame(1, DB::table('security_events')->where('action', 'system.failed_jobs_retried')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_ohne_gespeicherten_absender_gilt_die_konfiguration(): void
    {
        $this->assertNull(RegistrySettings::mailFrom());
    }
}
