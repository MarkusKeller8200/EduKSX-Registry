<?php

use App\Demo\DemoMode;
use App\Http\Errors\DeniedPage;
use App\Http\Errors\NotFoundPage;
use App\Http\Middleware\EmergencyAccountOnly;
use App\Http\Middleware\EnsureDemoMode;
use App\Http\Middleware\EnsureNotDemo;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Http\Middleware\EnsureTestMode;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use App\Http\Middleware\ForgetSignInQuery;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HoldOnlySession;
use App\Http\Middleware\OwnSchoolHouse;
use App\Http\Middleware\RealDataLock;
use App\Http\Middleware\RenewCalendarSubscription;
use App\Http\Middleware\RequireIdentLogin;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\TestModeGuard;
use App\Http\Middleware\ThrottleActions;
use App\Http\Middleware\TransitionTeacherAccount;
use App\Http\Middleware\UseDemoSandbox;
use App\Support\DatabaseErrors;
use EduKSX\Core\Http\Middleware\ResolveIdentClaims;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Webhooks (Deepsign, #16): ohne Sitzung und CSRF, eigene Datei
        then: function (): void {
            Route::group([], base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hinter einem Reverse Proxy (Traefik, Caddy): HTTPS und Client-IP aus den Proxy-Headern übernehmen.
        $middleware->trustProxies(at: '*');

        // Mandant aus der Domain (KONZEPT-MANDANTEN M2, #123), nach TrustProxies (X-Forwarded-Host) und vor Sitzung
        // und Anmeldung der Gruppen; ohne REGISTRY_TENANTS die Instanz
        $middleware->append(ResolveOrganization::class);

        // Schutz-Kopfzeilen und X-Request-Id für alle Antworten kommen aus eduksx/core.

        $middleware->web(append: [
            // Demo (#240): Datenbank der Spielwiese dieses Besuchs; Priorität direkt nach StartSession (unten), also vor
            // Routenbindung, Anmeldung und Drossel
            UseDemoSandbox::class,
            // Sitzungsdauer nach AN5: Verwaltung 30 Minuten Leerlauf, absolut 12 Stunden (eduksx.auth.admin_paths)
            SessionTimeout::class,
            // Notfallkonten erreichen nur ihre eigene Seite (#432 R21)
            EmergencyAccountOnly::class,
            // Rechte aus dem Token von EduKSX-Ident (#432): ohne eine solche Sitzung ohne Wirkung
            ResolveIdentClaims::class,
            // Testmodus (KONZEPT-ADMIN AD23, nur dev): Ausschalten wirkt sofort, Aktionen mit Tester-ID (Auflagen 107, 111)
            TestModeGuard::class,
            // abgebende Klassenlehrperson mit eigenem Konto: nur die Seiten ihrer Klasse (#510); vor RequireIdentLogin, das die Zuordnung braucht
            TransitionTeacherAccount::class,
            // ohne Anmeldung über EduKSX-Ident keine Rechte: Grund statt leerer Seiten (#432)
            RequireIdentLogin::class,
            // nur eine Funktion für den Halt: nur dessen Seiten (#508)
            HoldOnlySession::class,
            // Schulleitung: nur Kinder des eigenen Schulhauses (#439); Priorität direkt nach der Routenbindung (unten)
            OwnSchoolHouse::class,
            // Sperre vor echten Daten (#1070)
            RealDataLock::class,
            RenewCalendarSubscription::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // vor der Sitzung: `code` aus dem Rücksprung von Microsoft nie darin ablegen (#1071)
        $middleware->append(ForgetSignInQuery::class);
        $middleware->appendToPriorityList(StartSession::class, UseDemoSandbox::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, OwnSchoolHouse::class);

        // Lokales Login der Verwaltung (Entscheid U6): Verwaltung nur mit bestätigtem zweitem Faktor
        $middleware->alias([
            'two-factor' => EnsureTwoFactorConfirmed::class,
            // frische Bestätigung (≤ 10 Minuten) vor heiklen Aktionen der Administration (Auflage 85)
            'two-factor.fresh' => EnsureRecentTwoFactor::class,
            'test-mode' => EnsureTestMode::class,
            'demo' => EnsureDemoMode::class,
            'no-demo' => EnsureNotDemo::class,
            // Grenze je Aktion statt für alle Aktionen einer Person zusammen
            'throttle' => ThrottleActions::class,
        ]);
        // Demo-Modus (#162): ohne eigenes Konto führt der Weg über den Einstieg der Demo
        $middleware->redirectGuestsTo(fn (): string => DemoMode::enabled() ? '/demo' : '/anmelden');
        // schon angemeldet: eigene Startseite je Rolle, sonst sähe die Schulverwaltung Primar «Kein Zugriff»
        $middleware->redirectUsersTo('/anmelden/ziel');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Dokumentcode (#199) nie als «old input» in der Sitzung (Auflage 616); ebenso Bild und Name der Unterschrift
        // vor Ort (#201, Auflagen 607, 612) und die geheime Adresse des Kalender-Abos (#290, Auflage 1142) und die AHV-Nummer (Auflage 1423). «values»: Korrektur im Import mit AHV-Nummer und Kontakten (#627, Auflage 1683); Namen und Grund aus Gesuchen der Eltern (#746, Auflage 2034); Token persönlicher Links (#846, Auflage 2219); Benutzername bei Escola (#945, Auflage 2284); Datei mit Standardwerten (#963, Auflage 2361); Spaltennamen des Importprofils, wenn jemand eine AHV-Nummer einträgt (#1010, Auflage 2500)
        $exceptions->dontFlash(['initial_password', 'code', 'image', 'typed_name', 'calendar_feed_url', 'social_security_number', 'personal.social_security_number', 'values', 'named_person', 'teacher_name', 'reason_code', 'reason_note', 'token', 'email_repeat', 'username', 'content', 'columns',
            // Beilage «Fördermassnahmen» (#1044, Auflage 2791)
            'measures', 'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note', 'special_needs_teacher_signed_on',
            'parents_confirmed_completeness_on', 'records_access_status', 'records_access_acknowledged_on']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API: Fehler als application/problem+json mit code und request_id aus eduksx/core (API-Standard A6)
        Problem::register($exceptions);
        $exceptions->report(DatabaseErrors::report(...));   // nie die Werte aus der Abfrage (#441)

        // Falsche Adresse (#308): freundliche Seite mit Weiterleitung zur Startseite statt der nackten 404-Seite
        // dazu «Keine Berechtigung» und «Zu viele Anfragen» auf Deutsch
        $exceptions->respond(fn (Response $response, Throwable $e, Request $request): Response => DeniedPage::respond(NotFoundPage::respond($response, $e, $request), $e, $request));
    })->create();
