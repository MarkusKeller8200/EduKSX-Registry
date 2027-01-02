<?php

namespace App\Providers;

use App\Access\AccessReviewNotice;
use App\Access\AccountDeletion;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentConnection;
use App\Access\Ident\IdentHandover;
use App\Access\Ident\IdentRoles;
use App\Access\RegistryAccounts;
use App\Access\RoleModel;
use App\Access\RoleTakeover;
use App\Approvals\RealDataGate;
use App\Data\RegistryDataClasses;
use App\Demo\DemoMode;
use App\Demo\DemoRateLimiter;
use App\Escola\ConnectorsEscolaClient;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaClient;
use App\Escola\FakeEscolaClient;
use App\Escola\Lists\ConnectorsEscolaListClient;
use App\Escola\Lists\EscolaListClient;
use App\Escola\Lists\FakeEscolaListClient;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Middleware\CameraPermission;
use App\Http\Middleware\ParentContentSecurityPolicy;
use App\Jobs\Middleware\HoldMailForSignIn;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Signature\ConnectorsSignatureService;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureService;
use App\Standards\StandardPackages;
use App\Support\CodeList;
use App\Support\FailedJobs;
use App\Support\JobOrganization;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Support\TitlePictures;
use App\Testing\TestMode;
use App\Transition\RestoreHold;
use App\Transition\SocialSecurityNumbers;
use Carbon\CarbonInterface;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\RoleTakeoverSource;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\ManagedAccounts;
use EduKSX\Core\Backup\BackupRestore;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Erasure\ErasureRegister;
use EduKSX\Core\Events\PlatformEventReceived;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Mail\MicrosoftSignInExpired;
use EduKSX\Core\Mail\TestMail;
use EduKSX\Core\Settings\Settings;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    /** Umgebungen, in denen Einstellungen › Entwickler erlaubt ist (AD12). */
    public const DEVELOPER_ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Rechte, die es nur in diesen Umgebungen gibt */
    private const DEVELOPER_ABILITIES = ['developer.read', 'system.develop'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        RoleModel::apply();   // vor den Routen und dem Zeitplan des Core
        IdentConnection::dropInvalid();
        IdentRoles::apply();
        // Meldet Ident eine Änderung, bevor die Schule zugeordnet ist, legte der Core einen Stand an und ordnete sie ohne
        // Bestätigung zu. Darum gilt die Meldung erst danach (#433); muss vor dem Listener des Core stehen.
        Event::listen('eduksx:'.AccessState::EVENT, fn (PlatformEventReceived $event): ?bool => ($event->data['context'] ?? null) === 'platform' || IdentHandover::led() ? null : false);
        $this->app->bind(ManagedAccounts::class, RegistryAccounts::class);   // Sperren und zweiter Faktor (#532)
        $this->app->bind(RoleTakeoverSource::class, RoleTakeover::class);   // eduksx:rollen-uebernehmen (#322 M10)

        // Scheduler im Container (#441): Kanal für die Meldungen geplanter Befehle, gesetzt vom Startskript. Zur Laufzeit
        // gelesen, nicht aus dem Zwischenspeicher der Einstellungen
        $stream = getenv('LOG_STDERR_STREAM');
        if (is_string($stream) && preg_match('#^php://fd/[3-9]$#', $stream) === 1) {
            config(['logging.channels.stderr.handler_with.stream' => $stream]);
        }

        // PDF-Schriften für TCPDF 7 (tc-lib-pdf) aus dem Repository, damit kein Schriften-Build nötig ist (#174)
        if (! defined('K_PATH_FONTS')) {
            define('K_PATH_FONTS', resource_path('fonts/pdf').DIRECTORY_SEPARATOR);
        }
        // TCPDF 7 liest nur Dateien aus erlaubten Ordnern (sonst Arbeitsordner public/): Vorlagen und Logo, eng gefasst
        if (! defined('K_ALLOWED_PATHS')) {
            define('K_ALLOWED_PATHS', self::pdfReadPaths());
        }

        // E-Mail-Versand (#107): Mailer und Absender aus der Umgebung festhalten, bevor eduksx/core Verbindungen übernimmt
        MailRouting::rememberServer();

        // Fehlgeschlagene Aufträge ohne Werte aus Abfragen, übrige Meldungen maskiert (#443); aufgeschobener Provider, darum extend
        $this->app->extend('queue.failer', fn (object $failer, $app): object => $failer instanceof DatabaseUuidFailedJobProvider
            ? new FailedJobs($app['db'], $app['config']['queue.failed.database'], $app['config']['queue.failed.table'])
            : $failer);

        // Demo (#240): Drosseln je Spielwiese getrennt; ohne aktive Spielwiese (immer ausserhalb der Demo) wie bisher
        // (extend statt singleton: der Cache-Provider ist aufgeschoben und würde eine eigene Bindung überschreiben)
        $this->app->extend(CacheRateLimiter::class, fn (CacheRateLimiter $limiter, $app): DemoRateLimiter => new DemoRateLimiter(
            $app->make('cache')->driver($app['config']->get('cache.limiter'))
        ));

        // Einstellungen der Administration (#63): Definitionen zum Baustein Settings von eduksx/core
        $this->app->afterResolving(Settings::class, function (Settings $settings): void {
            RegistrySettings::define($settings);
            CodeList::define($settings);
            SchoolHolidays::define($settings);
            TitlePictures::define($settings);
            StandardPackages::define($settings);
        });
        // Eildatei von EduKSX (#969), je Anfrage einmal gelesen und geprüft
        $this->app->scoped(StandardPackages::class);

        // Demo-Modus (#162): Deepsign, Escola und Ereignisse an connect aus, E-Mail-Versand fest über die Umgebung (Auflage
        // 470), erfundene Schule als Vorgabe (DemoMode::applyConfig)
        if (DemoMode::enabled()) {
            DemoMode::applyConfig();
        }

        // Signaturdienst (#16, Entscheid E1): Treiber aus registry.signature.driver; Tests und CI nur «fake»
        $this->app->singleton(SignatureService::class, fn (): SignatureService => match ((string) config('registry.signature.driver')) {
            'connectors' => new ConnectorsSignatureService(
                (string) config('registry.signature.connector_url'),
                (string) config('registry.signature.connector_api_key'),
                (bool) config('registry.signature.dry_run'),
                (int) config('registry.signature.timeout_seconds', 60),
            ),
            'fake' => new FakeSignatureService,
            default => throw new InvalidArgumentException('REGISTRY_SIGNATURE_DRIVER: connectors oder fake.'),
        });

        // Escola (#17): Treiber aus registry.escola.driver, Allowlist im Treiber (Auflage 150); Tests und CI nur «fake»
        $this->app->singleton(EscolaClient::class, fn (): EscolaClient => match ((string) config('registry.escola.driver')) {
            'connectors' => new ConnectorsEscolaClient(
                (string) config('registry.escola.connector_url'),
                (string) config('registry.escola.connector_api_key'),
                EscolaAllowlist::fromConfig(),
                (int) config('registry.escola.timeout_seconds', 60),
            ),
            'fake' => new FakeEscolaClient(EscolaAllowlist::fromConfig()),
            default => throw new InvalidArgumentException('REGISTRY_ESCOLA_DRIVER: connectors oder fake.'),
        });

        // Klassenlisten aus der Escola der Primarschulen (#896), getrennt vom Dossier; Tests und CI nur «fake»
        $this->app->singleton(EscolaListClient::class, fn (): EscolaListClient => match ((string) config('registry.escola.lists.driver')) {
            'connectors' => new ConnectorsEscolaListClient(
                (string) config('registry.escola.connector_url'),
                (string) config('registry.escola.lists.connector_api_key'),
                (int) config('registry.import.max_rows', 2000),
                (int) config('registry.escola.lists.timeout_seconds', 120),
            ),
            'fake' => new FakeEscolaListClient,
            default => throw new InvalidArgumentException('REGISTRY_ESCOLA_LISTS_DRIVER: connectors oder fake.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        SystemController::registerChecks();
        // Strenge CSP der Elternseiten (Auflage 734): nach eduksx/core SecurityHeaders anhängen
        Event::listen(RequestHandled::class, fn (RequestHandled $event) => ParentContentSecurityPolicy::apply($event->request, $event->response));
        Event::listen(RequestHandled::class, fn (RequestHandled $event) => CameraPermission::apply($event->request, $event->response));
        // Mandant je Job (KONZEPT-MANDANTEN, #123, Auflage 304): beim Einreihen in den Payload, vor der Ausführung
        // setzen – vor dem Laden der Modelle (SerializesModels), damit der globale Scope den richtigen Mandanten filtert
        if (Organization::multiTenant()) {
            Organization::assertValidConfiguration();
        }
        Queue::createPayloadUsing(fn (): array => JobOrganization::payload());
        Event::listen(fn (JobProcessing $event) => JobOrganization::enter($event->job));
        Event::listen(fn (JobProcessed $event) => JobOrganization::leave($event->job));
        Event::listen(fn (JobExceptionOccurred $event) => JobOrganization::leave($event->job));
        Event::listen(fn (JobFailed $event) => JobOrganization::leave($event->job));

        AccessReviewNotice::register();
        RestrictionHold::register();
        // Sperre vor echten Daten (#1070)
        RealDataGate::register();
        SocialSecurityNumbers::register();

        // Datenklasse je Spalte (DB-Standard B2): Historie, Export und Löschung
        DataClasses::define(RegistryDataClasses::map());

        // Escola (#17): eigene Grenzen je Konto – Anmeldung und Code bzw. übrige Schritte (nicht mit anderen Routen geteilt)
        // Demo-Einstieg (#162, #240, Auflage 827): je IP 5 je Minute und 20 je Tag, für die ganze Instanz 300 je Stunde
        // (Obergrenze der Spielwiesen); nur im Cache, keine IP in der Datenbank
        RateLimiter::for('demo-enter', fn (Request $request): array => [
            Limit::perMinute(5)->by('demo-enter:'.$request->ip()),
            Limit::perDay(20)->by('demo-enter-day:'.$request->ip()),
            Limit::perHour(300)->by('demo-enter-all'),
        ]);
        // Formular «Ich habe Interesse» (#240, Auflage 834): je IP 3 je Stunde, für die ganze Instanz 30 je Tag
        RateLimiter::for('demo-interest', fn (Request $request): array => [
            Limit::perHour(3)->by('demo-interest:'.$request->ip()),
            Limit::perDay(30)->by('demo-interest-all'),
        ]);
        RateLimiter::for('escola-login', fn (Request $request): Limit => Limit::perMinute(10)->by('escola-login:'.self::limiterKey($request)));
        RateLimiter::for('escola', fn (Request $request): Limit => Limit::perMinute(60)->by('escola:'.self::limiterKey($request)));
        // Escola-Sammellauf (#116): je Kind eine Anfrage, eigene Grenze je Konto
        RateLimiter::for('escola-batch', fn (Request $request): Limit => Limit::perMinute(120)->by('escola-batch:'.self::limiterKey($request)));

        // Papier zuordnen (#199, Auflage 615): Dokumentcode prüfen, je Konto 20 je Minute und 200 je Tag. Bestätigen zählt
        // für sich (#707, Auflage 615), sonst wäre nach 100 Blättern Schluss
        RateLimiter::for('paper-code', fn (Request $request): array => [
            Limit::perMinute(20)->by('paper-code:'.self::limiterKey($request)),
            Limit::perDay(200)->by('paper-code-day:'.self::limiterKey($request)),
        ]);
        RateLimiter::for('paper-code-confirm', fn (Request $request): array => [
            Limit::perMinute(30)->by('paper-code-confirm:'.self::limiterKey($request)),
            Limit::perDay(200)->by('paper-code-confirm-day:'.self::limiterKey($request)),
        ]);
        // Scan einlesen (#231, Auflage 772): Stapel prüfen (auch nach Korrekturen in der Prüfliste) 20 je Minute und 200
        // je Tag (dazu höchstens 1000 neue Codes je Tag im Controller), Ablegen je Eintrag 120 je Minute und 1000 je Tag
        RateLimiter::for('paper-scan', fn (Request $request): array => [
            Limit::perMinute(20)->by('paper-scan:'.self::limiterKey($request)),
            Limit::perDay(200)->by('paper-scan-day:'.self::limiterKey($request)),
        ]);
        RateLimiter::for('paper-scan-store', fn (Request $request): array => [
            Limit::perMinute(120)->by('paper-scan-store:'.self::limiterKey($request)),
            Limit::perDay(1000)->by('paper-scan-store-day:'.self::limiterKey($request)),
        ]);

        // Elternzugang (#224, F1): Link übernehmen, Code prüfen und Adresse bestätigen je IP 60 je Minute und 1000 je Tag,
        // für die ganze Instanz 1500 je Stunde. Am Elternabend melden sich viele Eltern aus demselben Schulnetz an
        // (Schlusstest); gegen Raten schützen der geheime Link und die Sperre nach 10 Fehlversuchen je Zugang
        RateLimiter::for('parent-access', fn (Request $request): array => [
            Limit::perMinute(60)->by('parent-access:'.$request->ip()),
            Limit::perDay(1000)->by('parent-access-day:'.$request->ip()),
            Limit::perHour(1500)->by('parent-access-all'),
        ]);

        // Rechte (#322): heutige Rollen aus users.role oder Zuweisungen des Core, je nach REGISTRY_ACCESS_CORE
        RoleModel::register();

        // Halt im Sicherheitsprotokoll (#415): wer auf den Seiten des Core handelt und welche Rollen dort wählbar sind
        AuditHoldArea::register();
        // auch die Befehle des Core halten den ersten Stand des Manifests nur mit REGISTRY_ACCESS_CORE=aus fest (1367)
        Event::listen(function (CommandStarting $event): void {
            if (in_array($event->command, ['eduksx:erster-admin', 'eduksx:manifest-freigeben'], true) && ($problem = RoleModel::baselineProblem()) !== null) {
                throw new RuntimeException($problem);
            }
        });
        ErasureRegister::onApply(AccountDeletion::REGISTER_KIND, AccountDeletion::reapply(...));   // #436
        BackupRestore::after('registry-einschulungen', fn (CarbonInterface $backupAt) => Organization::eachTenant(fn () => RestoreHold::hold($backupAt)));   // #510, Auflage 1516

        // Anmeldung mit EduKSX-Ident, Sperren und Löschungen von dort (#430)
        IdentConnection::register();

        // Einstellungen › Entwickler (KONZEPT-ADMIN AD12) und Entwicklermodus (AD34, #537): nie in Produktion –
        // erlaubt nur in den Umgebungen local, staging (dev) und testing, damit auch eine falsch benannte Produktion sperrt
        Gate::before(fn (mixed $user, string $ability): ?bool => self::abilityOffered($ability) ? null : false);

        // E-Mail-Versand (#107, #108): eine Standard-Verbindung versendet erst, wenn sie mit einer Testmail geprüft ist;
        // bis dahin bleibt der Mailer aus MAIL_* massgebend (MailRouting). Nach dem Übernehmen durch eduksx/core – vor
        // dem Testmodus unten, der mail.manager schon beim Start auflöst
        $this->callAfterResolving('mail.manager', fn () => MailRouting::enforce());
        // Mails warten, solange sich das Versandkonto erneut bei Microsoft anmelden muss (#1071)
        Bus::pipeThrough([HoldMailForSignIn::class]);
        Event::listen(fn (MicrosoftSignInExpired $event) => MailRouting::trackOutage());
        // Mails des Core haben keine Mailart (RoutedMail); für sie gilt dasselbe (#1071). Die Testmail muss immer gehen. Der Link zum
        // zweiten Faktor gilt nur kurz und wartet darum nicht
        Event::listen(function (MessageSending $event): void {
            $mail = $event->data['__laravel_mailable'] ?? null;
            if (is_string($mail) && str_starts_with($mail, 'EduKSX\\Core\\') && $mail !== TestMail::class) {
                MailRouting::holdForSignIn(null, ! ($mail === AccountManagementMail::class && ($event->data['kind'] ?? null) === 'reset'));
            }
        });

        // Absender der Mails aus den Einstellungen (#63), nur wenn dort abweichend von MAIL_FROM_* gespeichert – und nur
        // für Mails über die Server-Einstellung (MAIL_*): Mails über eine Verbindung des E-Mail-Versands (`eduksx-<id>`,
        // auch die Testmail) tragen den Absender der Verbindung (#107, Entscheid 3, Auflage 283). Den setzt seit
        // eduksx/core 0.8 Core selbst je Mailer (#117), auch für eine zugeordnete Zweitverbindung (#131).
        Event::listen(function (MessageSending $event): void {
            $mailer = $event->data['mailer'] ?? null;
            if (is_string($mailer) && str_starts_with($mailer, MailConnections::MAILER_PREFIX)) {
                return;
            }
            $from = RegistrySettings::mailFrom();
            if ($from !== null) {
                $event->message->from(new Address($from['address'], $from['name']));
            }
        });

        // Testmodus (KONZEPT-ADMIN AD23, nur dev): nie in Produktion (Auflage 115); Mails nur an die reservierte
        // Domain und mit «[Test]» im Betreff (Auflage 114) – schon mit gesetztem Schalter, auch ohne Markierung der
        // Datenbank als Testinstanz (Auflage 116; beim Start ohne Datenbankzugriff). Das Test-Postfach
        // REGISTRY_TEST_MODE_MAIL_TO setzt erst der Listener beim Senden, nur auf markierter Testinstanz (Auflage 400). Die Umleitung gilt für jeden
        // Mailer (Auflage 281): `Mail::alwaysTo` wirkt nur auf den Standard-Mailer beim Start, die Verbindungen des
        // E-Mail-Versands (`eduksx-<id>`, auch die Testmail über eine inaktive Verbindung) laufen über eigene Mailer –
        // deshalb ersetzt der Listener Empfänger, Kopie und Blindkopie jeder Nachricht.
        // Der Listener prüft den Schalter bei jeder Mail (Konfiguration kann sich im Prozess ändern, z. B. in Tests).
        TestMode::assertNotInProduction();
        DemoMode::assertNotInProduction();
        if (TestMode::configured() && ! DemoMode::enabled()) {
            Mail::alwaysTo(TestMode::MAIL_RECIPIENT);
        }
        Event::listen(function (MessageSending $event): void {
            if (TestMode::configured() && ! DemoMode::enabled()) {
                TestMode::redirectMessage($event->message);
            }
        });

        // Demo-Modus (#162, AD25, #240): keine Mail verlässt den Server, jede landet im Demo-Postfach der Spielwiese; einzig
        // das Formular «Ich habe Interesse» an REGISTRY_DEMO_NOTIFY_TO geht wirklich hinaus (DemoMode::sendInterest). false
        // bricht den Versand ab (Mailer::shouldSendMessage).
        Event::listen(function (MessageSending $event): ?bool {
            return DemoMode::enabled() ? (DemoMode::intercept($event->message) ? null : false) : null;
        });
    }

    /** Schlüssel der Grenzen je Konto (Escola, Papier zuordnen): Konto, sonst IP-Adresse. */
    private static function limiterKey(Request $request): string
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : (string) $request->ip();
    }

    /**
     * Ordner, aus denen TCPDF lesen darf: Formular-Vorlagen und der Ordner des Logos (REGISTRY_FORM_LOGO). Kein
     * ganzes storage/ oder base_path() (Datenschutz, Auflage 213).
     *
     * @return list<string>
     */
    private static function pdfReadPaths(): array
    {
        $paths = [resource_path('vorlagen'), resource_path('forms')];
        $logo = trim((string) config('registry.school.logo'));
        if ($logo !== '') {
            $logo = str_starts_with($logo, '/') ? $logo : base_path($logo);
            $paths[] = dirname($logo);
        }

        return array_values(array_unique($paths));
    }

    /** Gibt es dieses Recht in dieser Umgebung? developer.read und system.develop nie in Produktion (AD12, AD34). */
    public static function abilityOffered(string $ability): bool
    {
        return ! in_array($ability, self::DEVELOPER_ABILITIES, true) || app()->environment(self::DEVELOPER_ENVIRONMENTS);
    }
}
