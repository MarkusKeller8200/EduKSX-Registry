<?php

namespace App\Providers;

use App\Data\RegistryDataClasses;
use App\Escola\ConnectorsEscolaClient;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaClient;
use App\Escola\FakeEscolaClient;
use App\Models\User;
use App\Signature\ConnectorsSignatureService;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureService;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    /** Umgebungen, in denen Einstellungen › Entwickler erlaubt ist (AD12). */
    public const DEVELOPER_ENVIRONMENTS = ['local', 'staging', 'testing'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Einstellungen der Administration (#63): Definitionen zum Baustein Settings von eduksx/core
        $this->app->afterResolving(Settings::class, fn (Settings $settings) => RegistrySettings::define($settings));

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Mandant je Job (KONZEPT-MANDANTEN, #123, Auflage 304): beim Einreihen in den Payload, vor der Ausführung
        // setzen – vor dem Laden der Modelle (SerializesModels), damit der globale Scope den richtigen Mandanten filtert
        Queue::createPayloadUsing(fn (): array => ['organization_id' => Organization::id()]);
        $forcedRoot = [];
        Event::listen(function (JobProcessing $event) use (&$forcedRoot): void {
            $id = $event->job->payload()['organization_id'] ?? null;
            Organization::push(is_string($id) ? $id : null);
            // Links aus Jobs auf die Domain des Mandanten (ohne Zuordnung bleibt APP_URL bzw. die Anfrage)
            $host = is_string($id) ? Organization::hostFor($id) : null;
            $forcedRoot[] = $host !== null;
            if ($host !== null) {
                URL::forceRootUrl((string) parse_url((string) config('app.url'), PHP_URL_SCHEME).'://'.$host);
            }
        });
        $reset = function () use (&$forcedRoot): void {
            Organization::pop();
            if (array_pop($forcedRoot) === true) {
                URL::forceRootUrl(null);
            }
        };
        Event::listen(JobProcessed::class, $reset);
        Event::listen(JobFailed::class, $reset);

        // Datenklasse je Spalte (DB-Standard B2): Historie, Export und Löschung
        DataClasses::define(RegistryDataClasses::map());

        // Escola (#17): eigene Grenzen je Konto – Anmeldung und Code bzw. übrige Schritte (nicht mit anderen Routen geteilt)
        RateLimiter::for('escola-login', fn (Request $request): Limit => Limit::perMinute(10)->by('escola-login:'.self::limiterKey($request)));
        RateLimiter::for('escola', fn (Request $request): Limit => Limit::perMinute(60)->by('escola:'.self::limiterKey($request)));

        // Rechte aus config/eduksx.php (access); Rollen der lokalen Konten aus der Spalte users.role
        Abilities::registerGates(fn (mixed $user): array => $user instanceof User ? $user->roleNames() : []);

        // Einstellungen › Entwickler (KONZEPT-ADMIN AD12, Entscheid 2026-12-07): developer.read nie in Produktion –
        // erlaubt nur in den Umgebungen local, staging (dev) und testing, damit auch eine falsch benannte Produktion sperrt
        Gate::before(fn (mixed $user, string $ability): ?bool => $ability === 'developer.read' && ! app()->environment(self::DEVELOPER_ENVIRONMENTS) ? false : null);

        // Absender der Mails aus den Einstellungen (#63), nur wenn dort abweichend von MAIL_FROM_* gespeichert
        Event::listen(function (MessageSending $event): void {
            $from = RegistrySettings::mailFrom();
            if ($from !== null) {
                $event->message->from(new Address($from['address'], $from['name']));
            }
        });

        // Testmodus (KONZEPT-ADMIN AD23, nur dev): nie in Produktion (Auflage 115); Mails nur an die reservierte
        // Domain und mit «[Test]» im Betreff (Auflage 114) – schon mit gesetztem Schalter, auch ohne Markierung der
        // Datenbank als Testinstanz (Auflage 116; beim Start ohne Datenbankzugriff)
        TestMode::assertNotInProduction();
        if (TestMode::configured()) {
            Mail::alwaysTo('postfach@'.TestMode::PERSONA_DOMAIN);
            Event::listen(function (MessageSending $event): void {
                $subject = (string) $event->message->getSubject();
                if (! str_starts_with($subject, '[Test] ')) {
                    $event->message->subject('[Test] '.$subject);
                }
            });
        }
    }

    /** Schlüssel der Escola-Grenzen: Konto, sonst IP-Adresse. */
    private static function limiterKey(Request $request): string
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : (string) $request->ip();
    }
}
