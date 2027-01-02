<?php

use App\Approvals\SchoolApprovals;
use App\Demo\DemoMode;
use App\Documents\Letters;
use App\Http\Controllers\AccessReleaseController;
use App\Http\Controllers\AccountReferenceController;
use App\Http\Controllers\Admin\AccessRegisterController;
use App\Http\Controllers\Admin\CodeListController;
use App\Http\Controllers\Admin\DeveloperController;
use App\Http\Controllers\Admin\DocumentTemplateController;
use App\Http\Controllers\Admin\EnvironmentController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\IdentHandoverController;
use App\Http\Controllers\Admin\IdentLinkController;
use App\Http\Controllers\Admin\LetterheadController;
use App\Http\Controllers\Admin\MailCommunicationController;
use App\Http\Controllers\Admin\OperatingContractController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PersonController;
use App\Http\Controllers\Admin\PriorCheckController;
use App\Http\Controllers\Admin\RequirementsController;
use App\Http\Controllers\Admin\RoleOverviewController;
use App\Http\Controllers\Admin\SchoolApprovalController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StandardController;
use App\Http\Controllers\Admin\StandardPackageController;
use App\Http\Controllers\Admin\StandardTransferController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\StepUpController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TitlePictureController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AccountConfirmationController;
use App\Http\Controllers\Auth\FactorLinkController;
use App\Http\Controllers\Auth\IdentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordSetupController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DemoTourController;
use App\Http\Controllers\Eltern\AccessController as ParentLoginController;
use App\Http\Controllers\Eltern\BookingController as ParentBookingController;
use App\Http\Controllers\Eltern\ClassController as ParentClassController;
use App\Http\Controllers\Eltern\DetailsController as ParentDetailsController;
use App\Http\Controllers\Eltern\OverviewController as ParentOverviewController;
use App\Http\Controllers\Eltern\PersonInvitationController as ParentPersonInvitationController;
use App\Http\Controllers\Eltern\ResponseController as ParentResponseController;
use App\Http\Controllers\Eltern\WishController as ParentWishController;
use App\Http\Controllers\EmergencyController;
use App\Http\Controllers\ListTemplateController;
use App\Http\Controllers\MailPreviewController;
use App\Http\Controllers\OwnRightsController;
use App\Http\Controllers\Primar\ClassesController as PrimaryClassesController;
use App\Http\Controllers\Primar\DeliveryImportController;
use App\Http\Controllers\Primar\DeliveryListController as PrimaryDeliveryListController;
use App\Http\Controllers\Primar\DepartureController as PrimaryDepartureController;
use App\Http\Controllers\Primar\EscolaListController;
use App\Http\Controllers\Primar\HomeController as PrimaryHomeController;
use App\Http\Controllers\Primar\LogoController as PrimaryLogoController;
use App\Http\Controllers\Primar\MunicipalityController as PrimaryMunicipalityController;
use App\Http\Controllers\Primar\OverviewController as PrimaryOverviewController;
use App\Http\Controllers\Primar\ProposalController as PrimaryProposalController;
use App\Http\Controllers\Primar\SchoolHeadsController as PrimarySchoolHeadsController;
use App\Http\Controllers\Primar\StudentsController as PrimaryStudentsController;
use App\Http\Controllers\SchoolLogoController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TestModeController;
use App\Http\Controllers\Uebertritt\AccessController;
use App\Http\Controllers\Uebertritt\AppointmentController;
use App\Http\Controllers\Uebertritt\CalendarFeedController;
use App\Http\Controllers\Uebertritt\ClassController;
use App\Http\Controllers\Uebertritt\HandoverConsentController as TransitionHandoverConsentController;
use App\Http\Controllers\Uebertritt\OnsiteSignatureController;
use App\Http\Controllers\Uebertritt\OverviewController as UebertrittOverviewController;
use App\Http\Controllers\Uebertritt\ParentAccessController as TransitionParentAccessController;
use App\Http\Controllers\Uebertritt\ParentInfoController;
use App\Http\Controllers\Uebertritt\ParentMailController;
use App\Http\Controllers\Uebertritt\ProvisionalPlacementController;
use App\Http\Controllers\Uebertritt\ScheduleSubscriptionController as TeacherSubscriptionController;
use App\Http\Controllers\Uebertritt\SecondTalkAppointmentController;
use App\Http\Controllers\Uebertritt\SecondTalkRequestController as UebertrittSecondTalkRequestController;
use App\Http\Controllers\Uebertritt\SignatureController as TransitionSignatureController;
use App\Http\Controllers\Uebertritt\SlotController;
use App\Http\Controllers\Uebertritt\SpecialNeedsController;
use App\Http\Controllers\Uebertritt\StudentController;
use App\Http\Controllers\Uebertritt\TalkDateMailController;
use App\Http\Controllers\Uebertritt\TeacherAccountController;
use App\Http\Controllers\Uebertritt\WishController as TransitionWishController;
use App\Http\Controllers\Verwaltung\AgreementController;
use App\Http\Controllers\Verwaltung\AllocationController;
use App\Http\Controllers\Verwaltung\AssistantController;
use App\Http\Controllers\Verwaltung\BoardCaseController;
use App\Http\Controllers\Verwaltung\BoardDecisionController;
use App\Http\Controllers\Verwaltung\BoardDecisionLetterController;
use App\Http\Controllers\Verwaltung\BoardHearingController;
use App\Http\Controllers\Verwaltung\CareerController;
use App\Http\Controllers\Verwaltung\CareerDeletionController;
use App\Http\Controllers\Verwaltung\CareerHouseController;
use App\Http\Controllers\Verwaltung\CareerMeasureController;
use App\Http\Controllers\Verwaltung\CareerTakeoverController;
use App\Http\Controllers\Verwaltung\ClassAnnouncementController;
use App\Http\Controllers\Verwaltung\ClassAssignmentController;
use App\Http\Controllers\Verwaltung\ClassLettersController;
use App\Http\Controllers\Verwaltung\ClassPeopleController;
use App\Http\Controllers\Verwaltung\ClassReviewController;
use App\Http\Controllers\Verwaltung\ContactProtectionController;
use App\Http\Controllers\Verwaltung\DataTransferController;
use App\Http\Controllers\Verwaltung\DeliveryController;
use App\Http\Controllers\Verwaltung\DeliveryReviewController;
use App\Http\Controllers\Verwaltung\DocumentIntakeController;
use App\Http\Controllers\Verwaltung\EscolaBatchController;
use App\Http\Controllers\Verwaltung\EscolaController;
use App\Http\Controllers\Verwaltung\EscolaImportFileController;
use App\Http\Controllers\Verwaltung\EscolaPagesController;
use App\Http\Controllers\Verwaltung\ExitOutcomeController;
use App\Http\Controllers\Verwaltung\FormReviewController;
use App\Http\Controllers\Verwaltung\FormTemplateController;
use App\Http\Controllers\Verwaltung\GuardianDeliveryController;
use App\Http\Controllers\Verwaltung\GuestSpecialNeedsController;
use App\Http\Controllers\Verwaltung\HandoverConsentController;
use App\Http\Controllers\Verwaltung\IdentOrganizationController;
use App\Http\Controllers\Verwaltung\ImportController;
use App\Http\Controllers\Verwaltung\LeadInvitationController;
use App\Http\Controllers\Verwaltung\LegalBasisController;
use App\Http\Controllers\Verwaltung\LetterController;
use App\Http\Controllers\Verwaltung\MunicipalityClassesController;
use App\Http\Controllers\Verwaltung\MunicipalityImageController;
use App\Http\Controllers\Verwaltung\MunicipalityListController;
use App\Http\Controllers\Verwaltung\MunicipalityLogoController;
use App\Http\Controllers\Verwaltung\MunicipalityPeopleController;
use App\Http\Controllers\Verwaltung\NotEnteringController;
use App\Http\Controllers\Verwaltung\PaperCodeController;
use App\Http\Controllers\Verwaltung\PaperScanController;
use App\Http\Controllers\Verwaltung\ParentAccessController;
use App\Http\Controllers\Verwaltung\ParentPreviewController;
use App\Http\Controllers\Verwaltung\ParentReportController;
use App\Http\Controllers\Verwaltung\PlacementExportController;
use App\Http\Controllers\Verwaltung\PlacementWishController;
use App\Http\Controllers\Verwaltung\PrimaryOfficeController;
use App\Http\Controllers\Verwaltung\RoundDataDeletionController;
use App\Http\Controllers\Verwaltung\RoundExportController;
use App\Http\Controllers\Verwaltung\RoundPlanningController;
use App\Http\Controllers\Verwaltung\RoundScheduleController;
use App\Http\Controllers\Verwaltung\ScheduleController;
use App\Http\Controllers\Verwaltung\ScheduleSubscriptionController;
use App\Http\Controllers\Verwaltung\SecondaryHouseRuleController;
use App\Http\Controllers\Verwaltung\SecondarySchoolController;
use App\Http\Controllers\Verwaltung\SecondarySchoolHouseImageController;
use App\Http\Controllers\Verwaltung\SecondTalkController;
use App\Http\Controllers\Verwaltung\SecondTalkInvitationController;
use App\Http\Controllers\Verwaltung\SecondTalkRequestController;
use App\Http\Controllers\Verwaltung\SecondTalkTeacherController;
use App\Http\Controllers\Verwaltung\SignatureController;
use App\Http\Controllers\Verwaltung\SignedDecisionsController;
use App\Http\Controllers\Verwaltung\SignedOriginalController;
use App\Http\Controllers\Verwaltung\SocialSecurityNumberController;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Http\Controllers\Verwaltung\TransitionAccessController;
use App\Http\Controllers\Verwaltung\TransitionClassController;
use App\Http\Controllers\Verwaltung\TransitionProposalController;
use App\Http\Controllers\Verwaltung\TransitionRoundController;
use App\Http\Middleware\AuditHoldPages;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureParentAccessEnabled;
use App\Http\Middleware\EnsureParentSession;
use App\Http\Middleware\EnsureTransitionAccess;
use App\Http\Middleware\MailConnectionAudit;
use App\Http\Middleware\ParentContentSecurityPolicy;
use App\Http\Middleware\TransitionHeaders;
use App\Support\ApiReference;
use App\Support\AppVersion;
use App\Support\Features;
use App\Support\HomeRoute;
use App\Support\PrivacyNotice;
use App\Support\RegistrySettings;
use App\Support\ReleaseNotes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Parents\Info\SignatureInfo;
use App\Transition\Parents\ParentDates;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Parents\ParentPortal;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\SubjectAccess\ContactDisclosure;
use EduKSX\Core\Http\Controllers\MailConnectionController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;
use Inertia\Inertia;

// Startseite = Wegweiser (#15, KONZEPT-ADMIN AD22): öffentlich, ohne Zahlen, Termine und Namen; Kacheln je nach Recht
// kommen aus den gemeinsamen Angaben (auth.can).
// Version, Datenschutz und Glossary stehen in der Fusszeile aller Seiten (#93, gemeinsame Angabe «footer»).
// Eröffnungsbildschirm (#148): ohne Orts- und Schulnamen, deshalb ohne Kontaktadresse (die steht auf /hilfe).
Route::get('/', fn () => Inertia::render('start', [
    'loginUrl' => config('eduksx.auth.local') ? '/anmelden' : null,
    // Demo-Modus (#162): auf der Demo-Instanz Einstieg in die Demo statt Anmeldung; sonst statischer Link auf die
    // getrennte Demo-Instanz (REGISTRY_DEMO_LINK, Auflage 822), ohne Adresse kein Knopf
    'demoUrl' => DemoMode::enabled() ? '/demo' : DemoMode::externalLink(),
    'demoInstance' => DemoMode::enabled(),
    // Demo-Instanz (#240): ohne Demo-Code startet der Knopf die Spielwiese direkt
    'demoCodeRequired' => DemoMode::enabled() && DemoMode::codeRequired(),
]))->name('start');

// Hilfe und Rechtliches (#97, #98): Pflichtlinks der Fusszeile (GUIDELINE §4.1); öffentlich, ohne Personendaten
// Kontakt und Anschrift aus Administration › Einstellungen (#314), nur Funktionsangaben der Schule
Route::get('/hilfe', fn () => Inertia::render('hilfe', [
    'school' => RegistrySettings::schoolContact(),
    // Demo (#240, Auflage 832): verantwortliche:r Empfänger:in der Interesse-Mails; sonst null
    'demoContact' => DemoMode::contact(),
    'loginUrl' => config('eduksx.auth.local') ? '/anmelden' : null,
]))->name('hilfe');
Route::get('/rechtliches', fn () => Inertia::render('rechtliches', [
    'licenseUrl' => rtrim((string) config('registry.footer.repository'), '/').'/blob/main/LICENSE',
    'thirdPartyUrl' => rtrim((string) config('registry.footer.repository'), '/').'/blob/main/docs/LIZENZEN.md',
]))->name('rechtliches');
// Pflichtseiten eines Moduls (#397, EduKSX-Architektur MV8): öffentlich, ohne Personendaten
Route::get('/versionen', fn () => Inertia::render('versionen', [
    'releases' => ReleaseNotes::all(),
    'current' => AppVersion::release(),
    'changelogUrl' => rtrim((string) config('registry.footer.repository'), '/').'/blob/v'.AppVersion::release().'/CHANGELOG.md',
]))->name('versionen');
Route::get('/datenschutz', fn () => Inertia::render('datenschutz', ['school' => RegistrySettings::schoolContact(), 'notice' => PrivacyNotice::props()]))->name('datenschutz');
Route::get('/impressum', fn () => Inertia::render('impressum', ['school' => RegistrySettings::schoolContact(), 'privacyContact' => RegistrySettings::privacyContact()]))->name('impressum');
Route::get('/api/docs', fn () => Inertia::render('api-docs', ['api' => ApiReference::summary()]))->name('api-docs');
Route::get('/entwickler', fn () => Inertia::render('entwickler', ['repository' => rtrim((string) config('registry.footer.repository'), '/')]))->name('entwickler');
Route::get('/ki-hinweise', fn () => Inertia::render('ki-hinweise'))->name('ki-hinweise');

// Info-Seiten je Gruppe (#152): Eltern, Lehrpersonen und Schulverwaltung Primar öffentlich, ohne Personendaten und
// ohne Orts- oder Schulnamen im Code (Kontakt aus den Einstellungen, #314); die Seite der Schulverwaltung Sekundarschule nur angemeldet (unten).
Route::get('/info', fn () => Inertia::render('info/index'))->name('info');
// Kontaktblock aus «Kontakt und Anschrift Sekundarschule» (#314, Wunsch Markus: überall, wo es Sinn macht)
Route::get('/info/eltern', fn () => Inertia::render('info/eltern', [
    'school' => RegistrySettings::schoolContact(),
    // Abschnitt «Unterschrift» und Kurzinformation als PDF (#330, Auflage 1242): ohne Personendaten
    'signature' => SignatureInfo::props(),
    'signaturePdf' => route('info.eltern.signature-pdf'),
    // Termine aus dem Terminplan, nur nach der Freigabe (#724, U106)
    'dates' => ParentDates::published(),
]))->name('info.eltern');
Route::get('/info/eltern/unterschrift.pdf', fn () => response((new SignatureInfo)->bytes(), 200, [
    'Content-Type' => 'application/pdf',
    'Content-Disposition' => 'inline; filename="'.SignatureInfo::FILENAME.'"',
    'X-Content-Type-Options' => 'nosniff',
]))->middleware('throttle:30,1')->name('info.eltern.signature-pdf');
Route::get('/info/lehrpersonen', fn () => Inertia::render('info/lehrpersonen', ['school' => RegistrySettings::schoolContact()]))->name('info.lehrpersonen');
Route::get('/info/schritte', fn () => Inertia::render('info/schritte'))->name('info.schritte');
// Kontakt aus den Angaben der Schule (Einstellungen bzw. REGISTRY_SCHOOL_*), nie fest im Code; nur Funktionsangaben
Route::get('/info/primarschulverwaltung', fn () => Inertia::render('info/primarschulverwaltung', [
    'school' => RegistrySettings::schoolContact(),
    'loginUrl' => config('eduksx.auth.local') ? '/anmelden' : null,
]))->name('info.primarschulverwaltung');

// Logo der Sekundarschule (#578): öffentlich, ohne Personenbezug; gepflegt unter Administration › Einstellungen
Route::get('/schullogo', [SchoolLogoController::class, 'show'])->name('school-logo');

// Eigene Titelbilder (#932): ohne Konto nur Bilder auf Seiten der Klassenlehrpersonen und Eltern; ohne Personenbezug, gepflegt unter Administration › Titelbilder
Route::get('/titelbild/{image}', [TitlePictureController::class, 'image'])->whereUuid('image')->name('title-image');

// robots.txt und sitemap.xml liefert der Core (config/eduksx.php › search_index, #394)

// API-Beschreibung für den Steckbrief (manifest.urls.openapi); öffentlich, ohne Personendaten
Route::get('/openapi/registry-v1.json', fn () => response(File::get(base_path('openapi/registry-v1.json')), 200, [
    'Content-Type' => 'application/json',
]))->name('openapi');

/*
| Anmeldung der Verwaltung Sek (Entscheid U6): lokales Konto mit TOTP-Pflicht, nur mit EDUKSX_AUTH_LOCAL=true.
| Vor dem Echtbetrieb ersetzt durch OIDC mit Entra ID.
*/
if (config('eduksx.auth.local')) {
    // Demo-Modus (#162, Auflage 479): in der Demo keine Anmeldung mit eigenem Konto (no-demo)
    Route::middleware(['guest', 'no-demo'])->group(function (): void {
        Route::get('/anmelden', [LoginController::class, 'create'])->name('login');
        Route::post('/anmelden', [LoginController::class, 'store'])->name('login.store');
        Route::get('/anmelden/code', [TwoFactorController::class, 'challenge'])->name('login.code');
        Route::post('/anmelden/code', [TwoFactorController::class, 'verify'])->name('login.code.verify');
        Route::post('/anmelden/code/abbrechen', [TwoFactorController::class, 'cancel'])->name('login.code.cancel');
        Route::get('/anmelden/zwei-faktor', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('/anmelden/zwei-faktor', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        // Verknüpfen mit EduKSX-Ident abbrechen und dort abmelden (#430); Anmeldung und Rückkehr sind Routen von eduksx/core
        Route::get('/anmelden/ident/abbrechen', [IdentController::class, 'abort'])->middleware('throttle:20,1')->name('ident.abort');
        Route::get('/anmelden/ident/abgemeldet', [IdentController::class, 'signedOut'])->name('ident.signed-out');   // Ident antwortet nicht (#461)
    });

    // Passwort über den Link aus der Einladung setzen (#43): signiert, befristet, nur einmal gültig
    Route::middleware([TransitionHeaders::class, 'throttle:10,1', 'no-demo'])->group(function (): void {
        Route::get('/anmelden/passwort/{user}', [PasswordSetupController::class, 'show'])->whereUuid('user')->name('password.setup');
        Route::post('/anmelden/passwort/{user}', [PasswordSetupController::class, 'store'])->whereUuid('user')->name('password.setup.store');
        // direkt angelegtes Konto (#593): Adresse bestätigen und eigenes Passwort setzen
        Route::get('/anmelden/bestaetigen/{user}', [AccountConfirmationController::class, 'show'])->whereUuid('user')->name('account.confirm');
        Route::post('/anmelden/bestaetigen/{user}', [AccountConfirmationController::class, 'store'])->whereUuid('user')->name('account.confirm.store');
        // zweiten Faktor nach dem Zurücksetzen neu einrichten (#532): einmaliger Link aus der Mail des Core
        Route::get('/konto/zweiter-faktor/codes', [FactorLinkController::class, 'codes'])->name('factor-link.codes');
        Route::get('/konto/zweiter-faktor/{token}', [FactorLinkController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('factor-link.show');
        Route::post('/konto/zweiter-faktor/{token}', [FactorLinkController::class, 'store'])->where('token', '[A-Za-z0-9]{64}')->name('factor-link.store');
    });
}

// Demo-Modus (#162, KONZEPT-ADMIN AD25, AD26): nur auf der Demo-Instanz; ausserhalb 404 (EnsureDemoMode). Einstieg in
// die eigene Spielwiese (#240, Drossel je IP), Demo-Postfach, Beispieldateien, simulierte Unterschrift und Formular
// «Ich habe Interesse» (nur mit REGISTRY_DEMO_NOTIFY_TO, sonst 404; Drossel 3/Stunde je IP, 30/Tag je Instanz).
Route::middleware('demo')->prefix('demo')->name('demo.')->group(function (): void {
    Route::get('/', [DemoController::class, 'show'])->name('start');
    Route::post('/', [DemoController::class, 'enter'])->middleware('throttle:demo-enter')->name('enter');
    Route::get('/interesse', [DemoController::class, 'interest'])->name('interest');
    Route::post('/interesse', [DemoController::class, 'sendInterest'])->middleware('throttle:demo-interest')->name('interest.send');
    Route::get('/interesse/gesendet', [DemoController::class, 'interestSent'])->name('interest.sent');
    Route::get('/beispieldateien/{file}', [DemoController::class, 'sample'])->middleware('throttle:30,1')->name('sample');
    Route::middleware('throttle:120,1')->group(function (): void {
        Route::get('/postfach', [DemoController::class, 'mailbox'])->name('mailbox');
        Route::get('/postfach/{mail}', [DemoController::class, 'mail'])->whereUuid('mail')->name('mail');
        Route::get('/postfach/{mail}/anhang/{index}', [DemoController::class, 'attachment'])->whereUuid('mail')->whereNumber('index')->name('attachment');
        Route::post('/unterschrift/{signature}', [DemoController::class, 'sign'])->whereUuid('signature')->name('sign');
    });
});

// Testmodus (KONZEPT-ADMIN AD23): nur dev; ausserhalb 404 (EnsureTestMode). Ändern nur POST mit CSRF, begrenzt.
Route::middleware(['test-mode', 'auth', 'two-factor', 'throttle:30,1'])->prefix('testmodus')->name('testmodus.')->group(function (): void {
    Route::post('/person/{user}', [TestModeController::class, 'switch'])->whereUuid('user')->name('person');
    Route::post('/zurueck', [TestModeController::class, 'back'])->name('zurueck');
    Route::post('/klp/{class}', [TestModeController::class, 'transition'])->whereUuid('class')->name('klp');
    // Sicht der Eltern (#804): Liste je Klasse als JSON, kein Seitenaufruf
    Route::get('/klassen/{class}/eltern', [TestModeController::class, 'guardians'])->whereUuid('class')->name('guardians');
    Route::post('/eltern/{guardian}', [TestModeController::class, 'parents'])->whereUuid('guardian')->name('parents');
    Route::post('/zuruecksetzen', [TestModeController::class, 'reset'])->name('zuruecksetzen');
});

// Geführter Rundgang in der Demo (#271, KONZEPT-ADMIN AD27): nur Demo-Instanz nach dem Einstieg; Rollenwechsel über den
// Testmodus. Nur POST mit CSRF, begrenzt; Fortschritt nur in der Sitzung.
Route::middleware(['demo', 'test-mode', 'auth', 'two-factor', 'throttle:60,1'])->prefix('demo/rundgang')->name('demo.tour.')->group(function (): void {
    Route::post('/', [DemoTourController::class, 'start'])->name('start');
    Route::post('/klappen', [DemoTourController::class, 'toggle'])->name('toggle');
    Route::post('/beenden', [DemoTourController::class, 'end'])->name('end');
    Route::post('/{step}', [DemoTourController::class, 'go'])->where('step', '[0-9]{1,3}')->name('go');
});

Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/anmelden/zwei-faktor/codes', [TwoFactorController::class, 'codes'])->name('two-factor.codes');
    // Startziel nach der Anmeldung über Ident: Rollen aus dem Token gelten ab dieser Anfrage (#432)
    Route::get('/anmelden/ziel', fn (Request $request) => redirect(HomeRoute::for($request->user())))->name('login.target');
    // Vorschau einer Mail vor dem Versand (#837): geltende Vorlage mit Beispielwerten, liest und verschickt nichts
    Route::post('/vorschau/mail/{key}/{variant?}', [MailPreviewController::class, 'office'])->where(['key' => '[a-z0-9-]+', 'variant' => '[a-z_]+'])->middleware('throttle:120,1')->name('mail-preview');
    // Bestätigung mit dem zweiten Faktor ohne Administration (#111, Auflage 252): z. B. editor beim Einladen
    Route::get('/bestaetigen', [StepUpController::class, 'show'])->name('step-up');
    Route::post('/bestaetigen', [StepUpController::class, 'verify'])->middleware('throttle:10,1,step-up')->name('step-up.verify');
    // Bestätigung im Fenster über der Seite (#584): Stand abfragen (204 frisch, sonst 423), mit EduKSX-Ident in neuem Tab
    Route::get('/bestaetigen/stand', fn () => response()->noContent())->middleware('two-factor.fresh')->name('step-up.status');
    Route::get('/bestaetigen/neuer-tab', [StepUpController::class, 'tab'])->name('step-up.tab');
    Route::get('/bestaetigen/fertig', [StepUpController::class, 'done'])->name('step-up.done');
    // Notfallkonten (#432 R21): einzige Seite, siehe Middleware EmergencyAccountOnly
    Route::middleware('two-factor.fresh')->prefix('notfall')->name('emergency.')->group(function (): void {
        Route::get('/', [EmergencyController::class, 'show'])->name('show');
        Route::post('/pruefen', [EmergencyController::class, 'check'])->middleware('throttle:6,1')->name('check');
    });
    // Eigene Rollen und Rechte (#530): jedes Konto, nur für sich selbst
    Route::get('/konto/rechte', OwnRightsController::class)->middleware('throttle:120,1,own-rights')->name('own-rights');
    // Anmeldung mit EduKSX-Ident (#430): eigene Verknüpfung ansehen und lösen, auch bei ausgeschalteter Anbindung
    Route::get('/konto/ident', [IdentController::class, 'show'])->name('ident.show');
    Route::get('/anmelden/ident/noetig', [IdentController::class, 'required'])->name('ident.required');
    Route::post('/anmelden/ident/wechseln', [IdentController::class, 'switch'])->middleware('throttle:10,1')->name('ident.switch');
    Route::delete('/konto/ident', [IdentController::class, 'unlink'])->middleware(['two-factor.fresh', 'throttle:10,1'])->name('ident.unlink');
    // Sitemap (#238, EduKSX-Architektur#177 S1–S4): für alle Angemeldeten; Inhalt nach Recht im Browser aus den Menüdaten
    Route::get('/sitemap', fn () => Inertia::render('sitemap'))->name('sitemap');
    Route::get('/info/verwaltung', fn () => Inertia::render('info/verwaltung'))->middleware('can:transition_rounds.read')->name('info.verwaltung');
    Route::get('/info/lehrpersonen/details', fn () => Inertia::render('info/lehrpersonen-details', [
        'school' => RegistrySettings::schoolContact(),
        // Leitfaden der Schule (#218): nur https, sonst null; kein Referrer (Meta-Element und Link, Auflage 689)
        'guide_url' => RegistrySettings::guideUrl(),
    ]))->middleware('can:transition_rounds.read')->name('info.lehrpersonen.details');

    /*
    | Schulverwaltung einer Primarschulgemeinde (#111): Startseite und Upload der Liste der eigenen Gemeinde. Jeder
    | Schritt prüft den Lauf (eigene Gemeinde, Lieferauftrag, Einschulung offen; sonst 404, Auflage 250).
    */
    Route::prefix('primar')->name('primar.')->middleware('can:primary_deliveries.write')->group(function (): void {
        Route::get('/', PrimaryHomeController::class)->name('index');
        // Überblick (#564): nur die eigene Gemeinde
        Route::get('/statistik', [PrimaryOverviewController::class, 'statistics'])->name('statistik');
        Route::get('/ablauf', [PrimaryOverviewController::class, 'workflow'])->name('ablauf');
        Route::get('/terminplan', [PrimaryOverviewController::class, 'schedule'])->name('terminplan');
        // Feste Menüadressen (Kinder, Klassen, Liste) auf den Lieferauftrag der eigenen Gemeinde mit der nächsten Frist
        Route::get('/aktuell/{part}', [PrimaryHomeController::class, 'go'])->whereIn('part', ['kinder', 'klassen', 'liste'])->name('go');
        Route::get('/einschulungen/{round}/liste', [DeliveryImportController::class, 'createDelivery'])->whereUuid('round')->name('import.create');
        // Excel-Vorlage der Liste (#327, U71)
        Route::get('/vorlage-liste.xlsx', ListTemplateController::class)->name('list-template');
        Route::post('/einschulungen/{round}/liste', [DeliveryImportController::class, 'storeDelivery'])->whereUuid('round')->middleware('throttle:20,1')->name('import.store');
        // Aus der Escola der Primarschule laden (#896): frischer zweiter Faktor, Grenzen je Konto wie bei Escola (#17).
        // block: eine dieser Anfragen je Sitzung, sonst entstünden zwei Importe oder die beendete Anmeldung käme zurück;
        // länger als zwei Aufrufe an Escola zu je 120 Sekunden
        Route::prefix('/einschulungen/{round}/liste/escola')->whereUuid('round')->name('escola.')->middleware([EnsureFeatureEnabled::class.':'.Features::ESCOLA_LISTS, 'throttle:escola'])->group(function (): void {
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::post('/anmelden', [EscolaListController::class, 'login'])->middleware('throttle:escola-login')->name('login')->block(300, 10);
                Route::post('/laden', [EscolaListController::class, 'load'])->middleware('throttle:10,1,escola-list')->name('load')->block(300, 10);
                Route::post('/excel', [EscolaListController::class, 'excel'])->middleware('throttle:10,1,escola-list')->name('excel')->block(300, 10);
            });
            Route::post('/methode', [EscolaListController::class, 'method'])->middleware('throttle:escola-login')->name('method')->block(300, 10);
            Route::post('/code', [EscolaListController::class, 'code'])->middleware('throttle:escola-login')->name('code')->block(300, 10);
            Route::post('/code/erneut', [EscolaListController::class, 'resend'])->middleware('throttle:escola-login')->name('resend')->block(300, 10);
            Route::post('/abmelden', [EscolaListController::class, 'logout'])->name('logout')->block(300, 10);
        });
        Route::get('/importe/{run}/zuordnung', [DeliveryImportController::class, 'mapping'])->whereUuid('run')->name('import.mapping');
        Route::post('/importe/{run}/zuordnung', [DeliveryImportController::class, 'saveMapping'])->whereUuid('run')->name('import.mapping.save');
        Route::get('/importe/{run}/vorschau', [DeliveryImportController::class, 'preview'])->whereUuid('run')->name('import.preview');
        Route::get('/importe/{run}/fehler.csv', [DeliveryImportController::class, 'errors'])->whereUuid('run')->name('import.errors');
        // Eine Zeile korrigieren, vergleichen oder auslassen; Ergebnis und Protokoll (#626, #627)
        Route::get('/importe/{run}/vorschau/zeilen/{row}', [DeliveryImportController::class, 'row'])->whereUuid(['run', 'row'])->name('import.row');
        Route::post('/importe/{run}/vorschau/zeilen/{row}', [DeliveryImportController::class, 'correct'])->whereUuid(['run', 'row'])->name('import.correct');
        Route::post('/importe/{run}/entscheid', [DeliveryImportController::class, 'decide'])->whereUuid('run')->name('import.decide');
        Route::get('/importe/{run}/ergebnis', [DeliveryImportController::class, 'result'])->whereUuid('run')->name('import.result');
        Route::get('/importe/{run}/protokoll.csv', [DeliveryImportController::class, 'report'])->whereUuid('run')->name('import.report');
        Route::post('/importe/{run}/uebernehmen', [DeliveryImportController::class, 'apply'])->whereUuid('run')->name('import.apply');
        Route::post('/importe/{run}/verwerfen', [DeliveryImportController::class, 'discard'])->whereUuid('run')->name('import.discard');
        // Kinder der Gemeinde nach dem Hochladen (#159 Teil B): «ohne Klasse» zuteilen, BISTA nachtragen, abschliessen
        Route::get('/einschulungen/{round}/kinder', [PrimaryStudentsController::class, 'index'])->whereUuid('round')->name('kinder');
        Route::middleware('throttle:60,1')->group(function (): void {
            Route::post('/einschulungen/{round}/kinder/klasse', [PrimaryStudentsController::class, 'assign'])->whereUuid('round')->name('kinder.klasse');
            Route::put('/einschulungen/{round}/kinder/{student}/bista', [PrimaryStudentsController::class, 'bista'])->whereUuid(['round', 'student'])->name('kinder.bista');
            Route::post('/einschulungen/{round}/abschliessen', [PrimaryStudentsController::class, 'complete'])->whereUuid('round')->name('abschliessen');
        });
        // Von Hand erfassen (#180): Schulhäuser, Klassen und Lehrpersonen je Einschulung, Kinder auf eigener Seite
        Route::get('/einschulungen/{round}/klassen', [PrimaryClassesController::class, 'index'])->whereUuid('round')->name('klassen');
        Route::get('/einschulungen/{round}/kinder/neu', [PrimaryStudentsController::class, 'create'])->whereUuid('round')->name('kinder.create');
        Route::get('/einschulungen/{round}/kinder/{student}', [PrimaryStudentsController::class, 'edit'])->whereUuid(['round', 'student'])->name('kinder.edit');
        Route::middleware('throttle:60,1')->prefix('einschulungen/{round}')->whereUuid('round')->group(function (): void {
            Route::post('/schulhaeuser', [PrimaryClassesController::class, 'storeSchool'])->name('schulhaeuser.store');
            Route::put('/schulhaeuser/{school}', [PrimaryClassesController::class, 'updateSchool'])->whereUuid('school')->name('schulhaeuser.update');
            Route::delete('/schulhaeuser/{school}', [PrimaryClassesController::class, 'destroySchool'])->whereUuid('school')->name('schulhaeuser.destroy');
            // Zugang über EduKSX-Ident vorschlagen (#510 Paket 6e): nur mit gültiger Bindung als Leitung
            Route::post('/klassen/{class}/lehrpersonen/{teacher}/vorschlag', [PrimaryProposalController::class, 'store'])->whereUuid(['class', 'teacher'])
                ->middleware(['can:transition_proposals.write', 'throttle:20,1'])->name('klassen.lehrpersonen.vorschlag');
            // Austritt melden (#1045): wie der Vorschlag nur mit gültiger Bindung als Leitung
            Route::post('/lehrpersonen/{teacher}/austritt', [PrimaryDepartureController::class, 'store'])->whereUuid('teacher')
                ->middleware(['can:transition_proposals.write', 'two-factor.fresh', 'throttle:20,1'])->name('lehrpersonen.austritt');
            Route::post('/klassen', [PrimaryClassesController::class, 'storeClass'])->name('klassen.store');
            Route::put('/klassen/{class}', [PrimaryClassesController::class, 'updateClass'])->whereUuid('class')->name('klassen.update');
            Route::delete('/klassen/{class}', [PrimaryClassesController::class, 'destroyClass'])->whereUuid('class')->name('klassen.destroy');
            Route::post('/klassen/{class}/lehrpersonen', [PrimaryClassesController::class, 'assignTeacher'])->whereUuid('class')->name('klassen.lehrpersonen.store');
            Route::delete('/klassen/{class}/lehrpersonen/{teacher}', [PrimaryClassesController::class, 'detachTeacher'])->whereUuid(['class', 'teacher'])->name('klassen.lehrpersonen.destroy');
            Route::put('/lehrpersonen/{teacher}', [PrimaryClassesController::class, 'updateTeacher'])->whereUuid('teacher')->name('lehrpersonen.update');
            Route::delete('/lehrpersonen/{teacher}', [PrimaryClassesController::class, 'destroyTeacher'])->whereUuid('teacher')->name('lehrpersonen.destroy');
            Route::post('/schulleitungen', [PrimarySchoolHeadsController::class, 'store'])->name('schulleitungen.store');
            Route::put('/schulleitungen/{head}', [PrimarySchoolHeadsController::class, 'update'])->whereUuid('head')->name('schulleitungen.update');
            Route::delete('/schulleitungen/{head}', [PrimarySchoolHeadsController::class, 'destroy'])->whereUuid('head')->name('schulleitungen.destroy');
            Route::post('/kinder', [PrimaryStudentsController::class, 'store'])->name('kinder.store');
            Route::put('/kinder/{student}', [PrimaryStudentsController::class, 'update'])->whereUuid('student')->name('kinder.update');
            Route::delete('/kinder/{student}', [PrimaryStudentsController::class, 'destroy'])->whereUuid('student')->name('kinder.destroy');
        });
        // Listen «Lernende» und «Personal» bis zum Abschluss der Lieferung (#1031, RS12): nur auf Abruf, ab Werk aus
        Route::middleware([EnsureFeatureEnabled::class.':'.Features::DELIVERY_LISTS, 'throttle:60,1'])->prefix('einschulungen/{round}/listen')->whereUuid('round')->name('listen.')->group(function (): void {
            Route::post('/lernende', [PrimaryDeliveryListController::class, 'students'])->name('lernende');
            Route::post('/personal', [PrimaryDeliveryListController::class, 'staff'])->name('personal');
            // Geschützte Angaben und Dateien (Auflagen 2723–2733): eigener Schalter, Freigabe je Konto, neue Bestätigung je Abruf (darum block())
            Route::middleware(EnsureFeatureEnabled::class.':'.Features::DELIVERY_LISTS_PROTECTED)->group(function (): void {
                Route::post('/lernende/geschuetzt', [PrimaryDeliveryListController::class, 'protected'])->middleware('throttle:20,1,delivery-lists-protected')->name('lernende.geschuetzt')->block(30, 10);
                Route::post('/lernende/excel', [PrimaryDeliveryListController::class, 'exportStudents'])->middleware('throttle:10,1,delivery-lists-export')->name('lernende.excel')->block(30, 10);
                Route::post('/personal/excel', [PrimaryDeliveryListController::class, 'exportStaff'])->middleware('throttle:10,1,delivery-lists-export')->name('personal.excel')->block(30, 10);
            });
        });
        // Gemeinde und Personen (#159 Teil A): lesen alle der Gemeinde; erfassen nur Primar-Admin mit frischem 2. Faktor
        Route::get('/gemeinde', [PrimaryMunicipalityController::class, 'index'])->name('gemeinde');
        // Musterbrief mit dem Logo der Gemeinde (#907): erfundene Angaben, keine Personendaten
        Route::get('/gemeinde/musterbrief.pdf', [PrimaryMunicipalityController::class, 'sampleLetter'])->middleware('throttle:30,1')->name('gemeinde.sample_letter');
        // Mail-Signatur der Gemeinde (#315): Primar-Admin mit frischem zweitem Faktor (60 Minuten, #590)
        Route::put('/gemeinde/signatur', [PrimaryMunicipalityController::class, 'updateSignature'])
            ->middleware(['can:primary_staff.manage', 'two-factor.fresh:extended', 'throttle:20,1'])->name('gemeinde.signature');
        // Verzicht auf das Übertrittsgespräch (#879): Primar-Admin mit frischem zweitem Faktor
        Route::put('/gemeinde/gespraech', [PrimaryMunicipalityController::class, 'updateTalkWaiver'])
            ->middleware(['can:primary_staff.manage', 'two-factor.fresh:extended', 'throttle:20,1'])->name('gemeinde.talk_waiver');
        // Logos der Gemeinde (#812): Primar-Admin mit frischem zweitem Faktor
        Route::get('/gemeinde/logo/{purpose}', [PrimaryLogoController::class, 'show'])->name('gemeinde.logo.show');
        Route::middleware(['can:primary_staff.manage', 'two-factor.fresh', 'throttle:20,1'])->group(function (): void {
            Route::post('/gemeinde/logo/{purpose}', [PrimaryLogoController::class, 'update'])->name('gemeinde.logo.update');
            Route::delete('/gemeinde/logo/{purpose}', [PrimaryLogoController::class, 'destroy'])->name('gemeinde.logo.destroy');
        });
        Route::middleware(['can:primary_staff.manage', 'two-factor.fresh', 'throttle:20,1'])->prefix('gemeinde/personen')->name('gemeinde.')->group(function (): void {
            Route::post('/', [PrimaryMunicipalityController::class, 'store'])->name('store');
            Route::put('/{person}', [PrimaryMunicipalityController::class, 'update'])->whereUuid('person')->name('update');
            // engere Drossel für Passwort-Resets (Auflage 440)
            Route::post('/{person}/passwort', [PrimaryMunicipalityController::class, 'resetPassword'])->whereUuid('person')->middleware('throttle:5,1,primary-reset')->name('password');
        });
    });

    /*
    | Verwaltung Übertritt (Stories B1, A1–A3). Rechte nach config/eduksx.php (access); geprüft wird das Recht.
    */
    Route::prefix('verwaltung')->name('verwaltung.')->group(function (): void {
        Route::redirect('/', '/verwaltung/einschulungen');

        // Überblick (#564): Dashboard und Statistik mit eigenem Leserecht, Terminplan für alle der Verwaltung Sek
        Route::middleware('can:transition_statistics.read')->group(function (): void {
            Route::get('/dashboard', [StatisticsController::class, 'dashboard'])->name('dashboard');
            Route::get('/statistik', StatisticsController::class)->name('statistik');
        });
        Route::get('/terminplan', ScheduleController::class)->middleware('can:transition_rounds.read')->name('terminplan');
        // Kalenderabo (#667): eigene Adresse; der Abruf steht in routes/webhooks.php
        // (beenden geht auch ohne Leserecht)
        Route::middleware(['no-demo', 'throttle:20,1,calendar-subscription'])->group(function (): void {
            Route::post('/terminplan/abo', [ScheduleSubscriptionController::class, 'store'])->middleware('can:transition_rounds.read')->name('terminplan.abo');
            Route::delete('/terminplan/abo', [ScheduleSubscriptionController::class, 'destroy'])->name('terminplan.abo.beenden');
        });

        // Übertritt › Korrespondenzvorlagen (#579, #638, #639): Vorinformationen und Terminplan als Word oder PDF; keine Angaben zu Kindern
        Route::middleware('can:transition_rounds.write')->group(function (): void {
            Route::get('/briefe', [LetterController::class, 'index'])->name('briefe');
            Route::get('/briefe/{key}', [LetterController::class, 'show'])->where('key', '[a-z0-9-]+')->name('briefe.show');
            Route::get('/einschulungen/{round}/briefe/{key}.{format}', [LetterController::class, 'download'])->whereUuid('round')
                ->where('key', '[a-z0-9-]+')->whereIn('format', array_keys(Letters::FORMATS))
                ->middleware('throttle:60,1')->name('briefe.download');

            // Übertritt › Übertrittsformulare (#933): ansehen und mit erfundenen Angaben ausgefüllt; bearbeiten nur mit settings.write
            Route::controller(FormTemplateController::class)->prefix('formulare')->name('formulare')->where(['form' => implode('|', array_keys(FormCatalog::DOCUMENTS))])->group(function (): void {
                Route::get('/', 'index');
                Route::get('/{form}', 'show')->name('.show');
                Route::middleware('throttle:120,1')->group(function (): void {
                    Route::get('/{form}/hintergrund/{version}.pdf', 'background')->where('version', 'standard|[0-9a-f-]{36}')->name('.background');
                    Route::get('/{form}/vorschau/{version}.pdf', 'preview')->where('version', 'standard|aktuell|[0-9a-f-]{36}')->name('.preview');
                });
                Route::middleware('can:settings.write')->group(function (): void {
                    Route::post('/{form}/vorschau', 'draftPreview')->middleware('throttle:60,1')->name('.draft-preview');
                    // neue Ausgabe des Standards (#962)
                    Route::get('/{form}/standard/{edition}.pdf', 'editionPreview')->where('edition', '[1-9][0-9]{0,4}')->middleware('throttle:120,1')->name('.edition-preview');
                    Route::post('/{form}/standard/{edition}/behalten', 'keep')->where('edition', '[1-9][0-9]{0,4}')->middleware('throttle:20,1')->name('.keep');
                    Route::put('/{form}/entwurf', 'save')->middleware('throttle:60,1')->name('.save');
                    Route::middleware(['two-factor.fresh', 'throttle:20,1'])->group(function (): void {
                        Route::post('/{form}/datei', 'upload')->name('.upload');
                        Route::post('/{form}/standard/{edition}', 'take')->where('edition', '[1-9][0-9]{0,4}')->name('.take');
                        Route::delete('/{form}/entwurf', 'discard')->name('.discard');
                        Route::post('/{form}/freigeben', 'release')->name('.release');
                        Route::post('/{form}/fassungen/{version}/gelten-lassen', 'restore')->where('version', 'standard|[0-9a-f-]{36}')->name('.restore');
                        Route::delete('/{form}/fassungen/{version}', 'withdraw')->whereUuid('version')->name('.withdraw');
                    });
                });
            });
        });

        // Übertritt › Rechtsgrundlagen (#832, U156): Wortlaut auf den Zuteilungsentscheiden je Einschulung; eigene Fassungen nur mit settings.write,
        // freigeben nur, wer Einschulungen eröffnet und abschliesst
        Route::middleware('can:transition_rounds.write')->controller(LegalBasisController::class)->prefix('rechtsgrundlagen')->name('rechtsgrundlagen')->group(function (): void {
            Route::get('/', 'index');
            Route::get('/vorschau/{source}/{key}/{form}.pdf', 'preview')->whereIn('source', ['eduksx', 'own', 'release'])->where('key', '[1-9][0-9]{0,4}|[0-9a-f-]{36}')
                ->whereIn('form', ['zuteilungsentscheid-1', 'zuteilungsentscheid-2'])->middleware('throttle:60,1')->name('.preview');
            Route::middleware(['can:settings.write', 'throttle:20,1'])->group(function (): void {
                Route::post('/fassungen', 'store')->name('.store');
                Route::put('/fassungen/{basis}', 'update')->whereUuid('basis')->name('.update');
                Route::delete('/fassungen/{basis}', 'destroy')->whereUuid('basis')->name('.destroy');
            });
            Route::middleware(['can:transition_rounds.open_close', 'two-factor.fresh', 'throttle:20,1'])->group(function (): void {
                Route::post('/einschulungen/{round}/freigeben', 'release')->whereUuid('round')->name('.release');
                Route::delete('/freigaben/{release}', 'cancel')->whereUuid('release')->name('.cancel');
            });
        });

        // Übertritt › Abschluss und Datenübernahme (#572, #644, #645): Exporte einer Einschulung, ohne Angabe die aktuelle
        Route::get('/abschluss', RoundExportController::class)
            ->middleware(['can:transition_rounds.read', 'can:transition_students.export', 'can:placement_decisions.read_sensitive'])->name('abschluss');
        Route::controller(DataTransferController::class)->prefix('einschulungen/{round}/datenuebernahme')->whereUuid('round')->name('abschluss.transfer.')
            ->middleware(['can:transition_rounds.read', 'can:transition_students.export', 'can:placement_decisions.read_sensitive', 'throttle:30,1'])->group(function (): void {
                Route::post('/', 'confirm')->name('confirm');
                Route::delete('/', 'revoke')->name('revoke');
            });

        // Kennung eines Kontos für den Halt im Sicherheitsprotokoll (#415); das Recht prüft der Controller
        Route::post('/halt/kennung', AccountReferenceController::class)->middleware(['two-factor.fresh', 'throttle:20,1'])->name('halt.kennung');

        // Rechte der Registry freigeben (#322 M14): Seite neben denen des Core, mit denselben Prüfungen
        Route::prefix('rechte-freigabe')->name('rechte.')->middleware(['two-factor', AuditHoldPages::class])->controller(AccessReleaseController::class)->group(function (): void {
            Route::get('/', 'index')->name('freigabe');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('freigabe.store');
            Route::post('/{id}/{step}', 'decide')->whereUuid('id')->whereIn('step', ['bestaetigen', 'ablehnen'])->middleware('throttle:30,1')->name('freigabe.decide');
        });

        // Zugänge im Übertritt vergeben und beenden (#510 Paket 6f); «rueckkehr» ist die in EduKSX-Ident eingetragene Rücksprungadresse
        Route::middleware('can:transition_assignments.grant')->prefix('uebertritt-zugaenge')->name('uebertritt-zugaenge.')->controller(TransitionAccessController::class)->group(function (): void {
            Route::get('/', 'index')->middleware('throttle:60,1')->name('index');
            Route::get('/rueckkehr', 'returned')->middleware('throttle:20,1')->name('return');
            Route::middleware(['two-factor.fresh', 'throttle:20,1'])->group(function (): void {
                Route::post('/vorschlaege/{proposal}/bestaetigen', 'handOver')->whereUuid('proposal')->name('hand-over');
                Route::post('/leitungen/{invitation}/bestaetigen', 'handOverLead')->whereUuid('invitation')->name('hand-over-lead');
                Route::post('/{access}/beenden', 'end')->whereUuid('access')->name('end');
                Route::post('/{access}/freigeben', 'release')->whereUuid('access')->name('release');
            });
        });

        // Leere Vorlagen als Hilfestellung (Auflagen 82, 83): nur angemeldet, feste Allowlist
        Route::get('/vorlagen/{template}', TemplateController::class)->name('vorlagen');

        // Frühere Adressen /verwaltung/runden/… (vor der Umbenennung in «Einschulung») leiten dauerhaft weiter
        Route::get('/runden/{pfad?}', fn (?string $pfad = null) => redirect('/verwaltung/einschulungen'.($pfad !== null ? '/'.$pfad : ''), 301))
            ->where('pfad', '[A-Za-z0-9\\-/]+');

        // Bereich «Zuteilung» (#192, Z1 aus #189): Übersicht und feste Menüadressen auf die laufende Einschulung
        Route::middleware('can:transition_rounds.read')->prefix('zuteilung')->name('zuteilung.')->group(function (): void {
            Route::get('/', [AllocationController::class, 'index'])->name('index');
            // Dokumenteneingang (#707): Papier zuordnen (#199, Auflage 615) und Scan einlesen (#231, Auflage 772)
            Route::middleware('can:signature_requests.write')->group(function (): void {
                Route::prefix('dokumenteneingang')->group(function (): void {
                    Route::get('/', DocumentIntakeController::class)->name('eingang');
                    Route::post('/papier', [PaperCodeController::class, 'check'])->middleware('throttle:paper-code')->name('papier.check');
                    Route::post('/papier/bestaetigen', [PaperCodeController::class, 'confirm'])->middleware('throttle:paper-code-confirm')->name('papier.confirm');
                    Route::post('/scan', [PaperScanController::class, 'check'])->middleware('throttle:paper-scan')->name('scan.check');
                    Route::delete('/scan', [PaperScanController::class, 'clear'])->name('scan.clear');
                    Route::post('/scan/{index}/ablegen', [PaperScanController::class, 'store'])->whereNumber('index')->middleware('throttle:paper-scan-store')->name('scan.store');
                });
                // frühere Adressen der beiden Seiten
                foreach (['papier', 'scan'] as $tab) {
                    Route::redirect('/'.$tab, '/verwaltung/zuteilung/dokumenteneingang?reiter='.$tab, 301);
                }
            });
            Route::get('/{part}', [AllocationController::class, 'go'])->whereIn('part', ['klassen', 'pruefliste', 'ze1', 'ze2', 'ze2-lehrpersonen', 'ze2-anfragen', 'schulpflege', 'wuensche'])->name('go');
        });

        // Feste Menüadressen für die übrigen Seiten der laufenden Einschulung: jede Eingabeseite hat einen Menüpunkt.
        // Leitet nur weiter; die Zielseite prüft ihr eigenes Recht, das Menü zeigt den Punkt nur mit diesem Recht.
        Route::get('/einschulung/{part}', [AllocationController::class, 'goRound'])->middleware('can:transition_rounds.read')
            ->whereIn('part', array_keys(AllocationController::ROUND_TARGETS))->name('einschulung.go');

        Route::get('/einschulungen', [TransitionRoundController::class, 'index'])->middleware('can:transition_rounds.read')->name('runden.index');
        Route::post('/einschulungen', [TransitionRoundController::class, 'store'])->middleware('can:transition_rounds.write')->name('runden.store');
        Route::get('/einschulungen/{round}', [TransitionRoundController::class, 'show'])->middleware('can:transition_rounds.read')->name('runden.show');
        Route::put('/einschulungen/{round}', [TransitionRoundController::class, 'update'])->middleware('can:transition_rounds.write')->name('runden.update');
        // Eröffnen und Wiederöffnen (#510): eigene Aktionen mit Bestätigung und Protokoll
        Route::post('/einschulungen/{round}/eroeffnen', [TransitionRoundController::class, 'open'])->middleware('can:transition_rounds.open_close')->name('runden.open');
        Route::post('/einschulungen/{round}/wieder-oeffnen', [TransitionRoundController::class, 'reopen'])->middleware('can:transition_rounds.open_close')->name('runden.reopen');
        // Planung erfassen und bestätigen (#571); Eröffnen prüft die Bestätigungen
        Route::middleware('can:transition_rounds.write')->prefix('einschulungen/{round}/planung')->name('runden.planning.')->group(function (): void {
            Route::post('/{point}/bestaetigen', [RoundPlanningController::class, 'confirm'])->whereIn('point', array_keys(PlanningChecklist::POINTS))->name('confirm');
            Route::put('/{point}/person', [RoundPlanningController::class, 'contact'])->whereIn('point', array_keys(PlanningChecklist::CONTACTS))->name('contact');
            Route::put('/modell', [RoundPlanningController::class, 'model'])->name('model');
            Route::post('/testmail-simulieren', [RoundPlanningController::class, 'simulateMail'])->name('mail');
        });
        // Abschluss der Einschulung (H2, #21): alle Links ungültig, danach nur lesen
        Route::post('/einschulungen/{round}/stand-bestaetigen', [TransitionRoundController::class, 'confirmRestored'])->middleware('can:transition_rounds.open_close')->name('runden.confirm-restored');
        Route::post('/einschulungen/{round}/abschliessen', [TransitionRoundController::class, 'close'])->middleware('can:transition_rounds.open_close')->name('runden.close');

        Route::middleware('can:imports.write')->group(function (): void {
            Route::get('/einschulungen/{round}/import', [ImportController::class, 'create'])->name('import.create');
            // Excel-Vorlage der Liste (#327, U71)
            Route::get('/vorlage-liste.xlsx', ListTemplateController::class)->name('list-template');
            Route::post('/einschulungen/{round}/import', [ImportController::class, 'store'])->name('import.store');
            Route::get('/importe/{run}/zuordnung', [ImportController::class, 'mapping'])->name('import.mapping');
            Route::post('/importe/{run}/zuordnung', [ImportController::class, 'saveMapping'])->name('import.mapping.save');
            Route::get('/importe/{run}/vorschau', [ImportController::class, 'preview'])->name('import.preview');
            Route::get('/importe/{run}/fehler.csv', [ImportController::class, 'errors'])->name('import.errors');
            // Eine Zeile korrigieren, vergleichen oder auslassen; Ergebnis und Protokoll (#626, #627)
            Route::get('/importe/{run}/vorschau/zeilen/{row}', [ImportController::class, 'row'])->whereUuid(['run', 'row'])->name('import.row');
            Route::post('/importe/{run}/vorschau/zeilen/{row}', [ImportController::class, 'correct'])->whereUuid(['run', 'row'])->name('import.correct');
            Route::post('/importe/{run}/entscheid', [ImportController::class, 'decide'])->whereUuid('run')->name('import.decide');
            Route::get('/importe/{run}/ergebnis', [ImportController::class, 'result'])->whereUuid('run')->name('import.result');
            Route::get('/importe/{run}/protokoll.csv', [ImportController::class, 'report'])->whereUuid('run')->name('import.report');
            Route::post('/importe/{run}/uebernehmen', [ImportController::class, 'apply'])->name('import.apply');
            Route::post('/importe/{run}/verwerfen', [ImportController::class, 'discard'])->name('import.discard');
        });
        // Freigabe geschützter Angaben in den Listen der Schulgemeinde (#1031, Auflage 2727): beantragen und beenden. Nicht hinter
        // organizations.write: Im Rollenmodell verwaltet die Zugänge eine andere Funktion als die Schulgemeinden
        Route::middleware(['can:users.manage', EnsureFeatureEnabled::class.':'.Features::DELIVERY_LISTS_PROTECTED])->prefix('schulen')->name('schulen.')->whereUuid(['municipality', 'grant'])->group(function (): void {
            Route::get('/{municipality}/freigaben', [DeliveryReviewController::class, 'index'])->name('freigaben.index');
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::post('/{municipality}/freigaben', [DeliveryReviewController::class, 'store'])->name('freigaben.store');
                Route::delete('/{municipality}/freigaben/{grant}', [DeliveryReviewController::class, 'destroy'])->name('freigaben.destroy');
            });
        });
        // Schulen erfassen (#157, #158): Primarschulgemeinden mit Domain, Konten der Schulverwaltung und Einladung.
        // Recht organizations.write (admin, Schulverwaltung Sek); Lesen und Schreiben wie bisher (#44, AD15)
        Route::middleware('can:organizations.write')->prefix('schulen')->name('schulen.')->group(function (): void {
            Route::get('/', [PrimaryOfficeController::class, 'index'])->name('index');
            Route::get('/{municipality}', [OrganizationController::class, 'show'])->whereUuid('municipality')->name('show');
            Route::get('/{municipality}/importprofil', [OrganizationController::class, 'profilePage'])->whereUuid('municipality')->name('profile.show');
            // Vereinbarung als PDF (#585): herunterladen; senden mit frischem zweitem Faktor (Auflage 1622)
            Route::get('/{municipality}/vereinbarung.{format}', [AgreementController::class, 'download'])->whereUuid('municipality')->whereIn('format', ['pdf', 'docx'])->middleware('throttle:60,1')->name('agreement.download');
            Route::post('/{municipality}/vereinbarung/senden', [AgreementController::class, 'send'])->whereUuid('municipality')
                ->middleware(['two-factor.fresh', 'throttle:10,1'])->name('agreement.send');
            // Eigenes Bild im Seitenkopf (#621)
            Route::get('/{municipality}/bild', [MunicipalityImageController::class, 'show'])->whereUuid('municipality')->name('bild.show');
            Route::post('/{municipality}/bild', [MunicipalityImageController::class, 'update'])->whereUuid('municipality')->middleware('throttle:20,1')->name('bild.update');
            Route::delete('/{municipality}/bild', [MunicipalityImageController::class, 'destroy'])->whereUuid('municipality')->name('bild.destroy');
            // Logos für Briefe und Mail-Signatur (#812): stehen auf Post an Eltern, darum mit frischem zweitem Faktor
            Route::get('/{municipality}/logo/{purpose}', [MunicipalityLogoController::class, 'show'])->whereUuid('municipality')->name('logo.show');
            Route::middleware(['two-factor.fresh', 'throttle:20,1'])->whereUuid('municipality')->group(function (): void {
                Route::post('/{municipality}/logo/{purpose}', [MunicipalityLogoController::class, 'update'])->name('logo.update');
                Route::delete('/{municipality}/logo/{purpose}', [MunicipalityLogoController::class, 'destroy'])->name('logo.destroy');
            });
            // Organisation in EduKSX-Ident (#1045): Liste nur auf Abruf, die Wahl bestimmt das Ende der Zugänge
            Route::get('/{municipality}/ident-organisationen', [IdentOrganizationController::class, 'index'])->whereUuid('municipality')->middleware('throttle:10,1')->name('ident-organisation.index');
            Route::put('/{municipality}/ident-organisation', [IdentOrganizationController::class, 'update'])->whereUuid('municipality')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('ident-organisation.update');
            Route::put('/{municipality}/import-profil', [OrganizationController::class, 'profile'])->whereUuid('municipality')->name('profile');
            // Schulhäuser und 6. Klassen von Hand (#596, AD48): keine Kontoänderung, darum ohne frischen zweiten Faktor
            Route::prefix('{municipality}')->whereUuid(['municipality', 'round', 'school', 'class'])->name('klassen.')->group(function (): void {
                Route::post('/schulhaeuser', [MunicipalityClassesController::class, 'storeSchool'])->name('school.store');
                Route::put('/schulhaeuser/{school}', [MunicipalityClassesController::class, 'updateSchool'])->name('school.update');
                Route::delete('/schulhaeuser/{school}', [MunicipalityClassesController::class, 'destroySchool'])->name('school.destroy');
                Route::post('/einschulungen/{round}/klassen', [MunicipalityClassesController::class, 'storeClass'])->name('store');
                Route::put('/klassen/{class}', [MunicipalityClassesController::class, 'updateClass'])->name('update');
                Route::delete('/klassen/{class}', [MunicipalityClassesController::class, 'destroyClass'])->name('destroy');
            });
            // Lernende und Personal als Tabelle (#1029, U187, Auflagen 2630–2643): nur auf Abruf, nie per GET. AHV-Nummer, besondere
            // Angaben und jede Datei mit neuer Bestätigung je Abruf (PurposeConfirmation, darum block())
            Route::prefix('{municipality}/einschulungen/{round}/listen')->whereUuid(['municipality', 'round'])->controller(MunicipalityListController::class)->name('listen.')->group(function (): void {
                Route::middleware('can:transition_students.read_personal')->group(function (): void {
                    Route::post('/lernende', 'students')->middleware('throttle:60,1')->name('students');
                    Route::post('/lernende/geschuetzt', 'protected')->middleware(['can:student_lists.read_special_details', 'throttle:20,1,student-lists-protected'])->name('students.protected')->block(30, 10);
                    Route::post('/lernende/excel', 'exportStudents')->middleware(['can:student_lists.export', 'throttle:10,1,student-lists-export'])->name('students.export')->block(30, 10);
                });
                Route::middleware('can:invitations.write')->group(function (): void {
                    Route::post('/personal', 'staff')->middleware('throttle:60,1')->name('staff');
                    Route::post('/personal/excel', 'exportStaff')->middleware(['can:student_lists.export', 'throttle:10,1,student-lists-export'])->name('staff.export')->block(30, 10);
                });
            });
            // Klassenlehrpersonen und Schulleitungen (#596, Auflagen 1595, 1596): zusätzlich invitations.write
            Route::prefix('{municipality}')->whereUuid(['municipality', 'round', 'teacher', 'head'])->middleware('can:invitations.write')->name('personen.')->group(function (): void {
                Route::post('/einschulungen/{round}/lehrpersonen', [MunicipalityPeopleController::class, 'storeTeacher'])->name('teacher.store');
                Route::put('/lehrpersonen/{teacher}', [MunicipalityPeopleController::class, 'updateTeacher'])->name('teacher.update');
                Route::delete('/lehrpersonen/{teacher}', [MunicipalityPeopleController::class, 'destroyTeacher'])->name('teacher.destroy');
                Route::post('/einschulungen/{round}/schulleitungen', [MunicipalityPeopleController::class, 'storeHead'])->name('head.store');
                Route::put('/schulleitungen/{head}', [MunicipalityPeopleController::class, 'updateHead'])->name('head.update');
                Route::delete('/schulleitungen/{head}', [MunicipalityPeopleController::class, 'destroyHead'])->name('head.destroy');
            });
            // Personen der Primar-Verwaltung (#159 Teil A): bestätigen, ablehnen, Admin – Kontoänderung (Auflage 432)
            Route::middleware(['can:primary_offices.invite', 'two-factor.fresh', 'throttle:20,1'])->prefix('konten/{user}')->whereUuid('user')->name('konten.')->group(function (): void {
                Route::post('/bestaetigen', [PrimaryOfficeController::class, 'confirm'])->name('confirm');
                Route::post('/ablehnen', [PrimaryOfficeController::class, 'reject'])->name('reject');
                Route::post('/bestaetigung', [PrimaryOfficeController::class, 'confirmation'])->name('confirmation');
                Route::put('/admin', [PrimaryOfficeController::class, 'admin'])->name('admin');
            });
            // Konto direkt anlegen (#593): Kontoänderung wie die Einladung (AD8)
            Route::post('/{municipality}/konten', [PrimaryOfficeController::class, 'store'])->whereUuid('municipality')->middleware(['can:primary_offices.invite', 'two-factor.fresh', 'throttle:20,1'])->name('konten.store');
            // Ändern: frischer zweiter Faktor nur für Domains, E-Mail-Adressen, Plattform-ID und Archivieren, geprüft im Controller (#590)
            Route::put('/{municipality}', [OrganizationController::class, 'update'])->whereUuid('municipality')->name('update');
            // Domain bestimmt, wer ein Konto erhält; Archivieren sperrt Konten: frischer zweiter Faktor (Auflage 423)
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::post('/', [OrganizationController::class, 'store'])->name('store');
                // aus dem Gemeindeverzeichnis (#967)
                Route::post('/verzeichnis', [OrganizationController::class, 'storeFromDirectory'])->middleware('throttle:20,1')->name('directory.store');
                Route::delete('/{municipality}', [OrganizationController::class, 'destroy'])->whereUuid('municipality')->name('destroy');
            });
        });
        // Lieferung der Listen durch die Primarschulgemeinden (#111): einladen – Kontoänderung (AD8)
        Route::middleware(['can:primary_offices.invite', 'two-factor.fresh'])->group(function (): void {
            Route::post('/einschulungen/{round}/gemeinden/{municipality}/einladung', [DeliveryController::class, 'invite'])->whereUuid(['round', 'municipality'])->middleware('throttle:20,1')->name('lieferungen.invite');
        });
        // Erinnern und Frist ändern ohne erneuten Code; vor der ersten Anmeldung verlangt ihn der Controller (Passwortlink, #590)
        Route::middleware('can:primary_offices.invite')->group(function (): void {
            Route::post('/lieferungen/{delivery}/erinnerung', [DeliveryController::class, 'remind'])->whereUuid('delivery')->middleware('throttle:20,1')->name('lieferungen.remind');
            Route::put('/lieferungen/{delivery}/frist', [DeliveryController::class, 'due'])->whereUuid('delivery')->name('lieferungen.due');
        });

        // Klassen, Einladungen und Stand (Stories C1, C3, G1)
        Route::get('/einschulungen/{round}/klassen', [TransitionClassController::class, 'index'])->middleware('can:placement_decisions.read')->name('klassen.index');
        Route::get('/klassen/{class}', [TransitionClassController::class, 'show'])->middleware('can:placement_decisions.read')->name('klassen.show');
        // Vorgeschlagene Zugänge abgebender Schulgemeinden (#510 Paket 6e)
        Route::middleware(['can:transition_rounds.read', 'can:transition_proposals.decide'])->group(function (): void {
            Route::get('/einschulungen/{round}/vorschlaege', [TransitionProposalController::class, 'index'])->whereUuid('round')->name('vorschlaege.index');
            Route::middleware(['two-factor.fresh', 'throttle:20,1'])->prefix('vorschlaege/{proposal}')->whereUuid('proposal')->name('vorschlaege.')->group(function (): void {
                Route::post('/ablehnen', [TransitionProposalController::class, 'reject'])->name('reject');
                Route::post('/weiterverfolgen', [TransitionProposalController::class, 'pursue'])->name('pursue');
                Route::post('/zurueckziehen', [TransitionProposalController::class, 'withdraw'])->name('withdraw');
            });
            Route::delete('/austritte/{teacher}', [TransitionProposalController::class, 'liftDeparture'])->whereUuid('teacher')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('austritte.lift');
            // Leitungen einladen (Paket 6h)
            Route::middleware(['can:primary_leads.invite', 'two-factor.fresh', 'throttle:20,1'])->controller(LeadInvitationController::class)->name('leitungen.')->group(function (): void {
                Route::post('/einschulungen/{round}/leitungen', 'store')->whereUuid('round')->name('store');
                Route::post('/leitungen/{invitation}/neuer-code', 'renew')->whereUuid('invitation')->name('renew');
                Route::post('/leitungen/{invitation}/zurueckziehen', 'withdraw')->whereUuid('invitation')->name('withdraw');
            });
        });
        // Bereits erfasste Kinder ohne Klasse zuweisen (#634, Auflage 1722)
        Route::middleware(['can:placement_decisions.read', 'can:imports.write'])->whereUuid('class')->group(function (): void {
            Route::get('/klassen/{class}/kinder-ohne-klasse', [ClassPeopleController::class, 'unassigned'])->middleware('throttle:60,1')->name('klassen.unassigned');
            Route::post('/klassen/{class}/kinder', [ClassPeopleController::class, 'assign'])->middleware('throttle:60,1')->name('klassen.students');
        });
        // Lehrperson zur Auswahl (#633, Auflage 1721): Rechte wie das Erfassen (1595, 1596)
        Route::get('/klassen/{class}/lehrpersonen', [ClassPeopleController::class, 'teachers'])->whereUuid('class')->middleware(['can:organizations.write', 'can:invitations.write'])->name('klassen.teachers');
        // Verlauf des Versands (#633, Auflage 1720)
        Route::get('/klassen/{class}/lehrpersonen/{teacher}/versand', [ClassPeopleController::class, 'history'])->whereUuid(['class', 'teacher'])->middleware('can:invitations.write')->name('klassen.history');
        Route::middleware('can:invitations.write')->group(function (): void {
            Route::post('/klassen/{class}/einladungen', [TransitionClassController::class, 'invite'])->name('einladungen.store');
            // frische Bestätigung wie im Register der Benutzerverwaltung (#1051, Auflage 1602)
            Route::middleware(['two-factor.fresh:extended', 'throttle:30,1'])->group(function (): void {
                Route::post('/zugaenge/{link}/widerrufen', [TransitionClassController::class, 'revoke'])->name('zugaenge.revoke');
                Route::post('/zugaenge/{link}/entsperren', [TransitionClassController::class, 'unlock'])->name('zugaenge.unlock');
            });
            // Erinnerungen (G2, #20)
            Route::post('/klassen/{class}/erinnerung', [TransitionClassController::class, 'remind'])->middleware('throttle:20,1')->name('klassen.remind');
            Route::post('/einschulungen/{round}/erinnerungen', [TransitionRoundController::class, 'remind'])->middleware('throttle:10,1')->name('runden.remind');
            // fehlende Unterschriften der Eltern (#326, U69)
            Route::post('/einschulungen/{round}/erinnerungen-unterschriften', [TransitionRoundController::class, 'remindSignatures'])->middleware('throttle:10,1')->name('runden.remind-signatures');
            Route::get('/einschulungen/{round}/erinnerungen-unterschriften', [TransitionRoundController::class, 'signatureReminderPreview'])->whereUuid('round')->middleware('throttle:60,1')->name('runden.remind-signatures.preview');
        });
        // Beilage «Fördermassnahmen» ohne Konto (#1044, UT9): einschalten zu zweit, beenden, Code nennen
        Route::whereUuid(['class', 'link'])->prefix('/klassen/{class}/beilage')->name('klassen.beilage.')->controller(GuestSpecialNeedsController::class)->group(function (): void {
            Route::get('/', 'show')->middleware('throttle:60,1')->name('show');
            Route::middleware(['can:guest_access.sensitive_entry', 'two-factor.fresh', 'throttle:30,1'])->group(function (): void {
                Route::post('/', 'store')->name('store');
                Route::post('/bestaetigen', 'confirm')->name('confirm');
                Route::delete('/{link}', 'destroy')->name('destroy');
            });
            Route::post('/{link}/code', 'code')->middleware(['can:guest_access.issue_code', 'two-factor.fresh', 'throttle:20,1'])->name('code');
        });
        // E-Mail-Adresse der Klassenlehrperson ändern (C3, #18): nur transition_rounds.admin (#85, Auflage 137)
        Route::put('/lehrpersonen/{teacher}/email', [TransitionClassController::class, 'changeEmail'])->middleware('can:transition_rounds.admin')->name('lehrpersonen.email');
        // Frist der Klasse verlängern (H1, #21), Formular wieder öffnen (D4, #19)
        Route::post('/klassen/{class}/frist', [TransitionClassController::class, 'extendDeadline'])->middleware('can:transition_rounds.write')->name('klassen.deadline');
        Route::post('/kinder/{student}/wieder-oeffnen', [TransitionClassController::class, 'reopen'])->middleware('can:transition_rounds.write')->name('kinder.reopen');
        // Vermerk «keine Zustellung» je erziehungsberechtigte Person (#327, U70)
        Route::put('/kinder/{student}/eltern/{position}/zustellung', [GuardianDeliveryController::class, 'update'])->whereUuid('student')->whereIn('position', ['1', '2'])
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.no-delivery');
        // Erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877)
        Route::put('/kinder/{student}/eltern/{position}/berechtigung', [GuardianDeliveryController::class, 'authority'])->whereUuid('student')->whereIn('position', ['1', '2'])
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.guardian-authority');
        // Haken «Adresse des Kindes zeigen» entfernen (#881), Widerruf der Bildverwendung (#886)
        Route::delete('/kinder/{student}/eltern/{position}/adressfreigabe', [GuardianDeliveryController::class, 'removeAddressRelease'])->whereUuid('student')->whereIn('position', ['1', '2'])
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.address-release');
        Route::put('/kinder/{student}/eltern/{position}/bildverwendung', [GuardianDeliveryController::class, 'withdrawImages'])->whereUuid('student')->whereIn('position', ['1', '2'])
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.image-withdrawal');
        // Einwilligung zu weiteren Angaben beim Übertritt (#1081, UT13)
        Route::put('/kinder/{student}/eltern/{position}/einwilligung', [HandoverConsentController::class, 'update'])->whereUuid('student')->whereIn('position', ['1', '2'])
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.handover-consent');
        Route::get('/kinder/{student}/einwilligung.pdf', [HandoverConsentController::class, 'sheet'])->whereUuid('student')
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal', 'throttle:60,1'])->name('kinder.handover-sheet');
        // Vermerk «Kontaktangaben geschützt» je Kind (#841)
        Route::put('/kinder/{student}/kontaktschutz', [ContactProtectionController::class, 'update'])->whereUuid('student')
            ->middleware(['can:transition_rounds.write', 'can:transition_students.read_personal'])->name('kinder.contact-protection');
        // AHV-Nummer erfassen, korrigieren, löschen (RS11): Schulverwaltung für Lernende
        Route::put('/kinder/{student}/ahv-nummer', [SocialSecurityNumberController::class, 'update'])->whereUuid('student')
            ->middleware(['can:transition_students.write_ahv_sensitive', 'throttle:30,1'])->name('kinder.ssn');
        // Nachtrag oder gemeldete Abweichung geprüft (#1081)
        Route::post('/kinder/{student}/ahv-nummer/geprueft', [SocialSecurityNumberController::class, 'settle'])->whereUuid('student')
            ->middleware(['can:transition_students.write_ahv_sensitive', 'throttle:30,1'])->name('kinder.ssn.settle');
        // Resultat nach dem Abschluss (#324, U65): Gymiprüfung, Sportschule, Privatschule
        Route::put('/kinder/{student}/resultat', [ExitOutcomeController::class, 'update'])->whereUuid('student')->middleware('can:transition_rounds.write')->name('kinder.exit-outcome');
        Route::get('/kinder/{student}', [TransitionClassController::class, 'student'])->middleware('can:placement_decisions.read')->name('kinder.show');
        // Auskunft nach § 20 IDG (#23, U60, Auflagen 930, 949): Zusatzrolle «Auskunft», frischer zweiter Faktor, throttle
        Route::middleware(['can:subject_access.export', 'two-factor.fresh'])->group(function (): void {
            Route::get('/kinder/{student}/auskunft', [SubjectAccessController::class, 'show'])->whereUuid('student')->name('kinder.auskunft');
            Route::post('/kinder/{student}/auskunft', [SubjectAccessController::class, 'export'])->whereUuid('student')->middleware('throttle:10,1')->name('kinder.auskunft.export');
            // Vorschau mit Protokoll (#1022), Übergabe bestätigen (#1023)
            Route::post('/kinder/{student}/auskunft/vorschau', [SubjectAccessController::class, 'preview'])->whereUuid('student')->middleware('throttle:10,1')->name('kinder.auskunft.preview');
            Route::post('/kinder/{student}/auskunft/uebergabe', [SubjectAccessController::class, 'handOver'])->whereUuid('student')->middleware('throttle:10,1')->name('kinder.auskunft.handover');
            // Personen nur aus der Schullaufbahn (#267, U64, Auflage 1012)
            Route::get('/schullaufbahn/{learner}/auskunft', [SubjectAccessController::class, 'showLearner'])->whereUuid('learner')->name('schullaufbahn.auskunft');
            Route::post('/schullaufbahn/{learner}/auskunft', [SubjectAccessController::class, 'exportLearner'])->whereUuid('learner')->middleware('throttle:10,1')->name('schullaufbahn.auskunft.export');
            Route::post('/schullaufbahn/{learner}/auskunft/vorschau', [SubjectAccessController::class, 'previewLearner'])->whereUuid('learner')->middleware('throttle:10,1')->name('schullaufbahn.auskunft.preview');
            Route::post('/schullaufbahn/{learner}/auskunft/uebergabe', [SubjectAccessController::class, 'handOverLearner'])->whereUuid('learner')->middleware('throttle:10,1')->name('schullaufbahn.auskunft.handover');
        });
        // Papier-Rückfall für die Rückseite mit Bestätigung und Sicherheitsprotokoll (#16, Auflage 153)
        // Recht im Controller (SignatureController::mayControl): Rückseite auch mit signature_requests.write_special_needs
        // und dem Recht für die Rückseite (Z7, #202, Auflage 650)
        Route::post('/kinder/{student}/unterschrift-bestaetigen', [TransitionClassController::class, 'confirmPaper'])->middleware('can:placement_decisions.read')->name('kinder.confirm');
        // Digitale Unterschrift (#16): zurückziehen, erneut senden (Recht je Dokumentart im Controller, siehe oben);
        // signierte PDFs mit Recht und Leseprotokoll
        Route::middleware('can:placement_decisions.read')->group(function (): void {
            Route::post('/kinder/{student}/unterschrift/{kind}/zurueckziehen', [SignatureController::class, 'withdraw'])->whereIn('kind', array_keys(SignatureController::KINDS))->name('kinder.signature.withdraw');
            Route::post('/kinder/{student}/unterschrift/{kind}/erneut-senden', [SignatureController::class, 'resend'])->middleware(EnsureFeatureEnabled::class.':'.Features::DEEPSIGN)->whereIn('kind', array_keys(SignatureController::KINDS))->name('kinder.signature.resend');
        });
        Route::get('/kinder/{student}/unterschrift/signiert-formular.pdf', [SignatureController::class, 'form'])->middleware('can:placement_decisions.read_sensitive')->name('kinder.signature.form');
        Route::get('/kinder/{student}/unterschrift/signiert-b.pdf', [SignatureController::class, 'secondDecision'])->middleware('can:placement_decisions.read_sensitive')->name('kinder.signature.second-decision');
        Route::get('/kinder/{student}/unterschrift/signiert-rueckseite.pdf', [SignatureController::class, 'specialNeeds'])->middleware('can:transition_students.read_special_needs')->name('kinder.signature.special-needs');
        Route::get('/kinder/{student}/formular.pdf', [TransitionClassController::class, 'formPdf'])->middleware(['can:placement_decisions.read_form_sensitive', 'throttle:60,1'])->name('kinder.pdf');
        Route::get('/kinder/{student}/rueckseite.pdf', [TransitionClassController::class, 'specialNeedsPdf'])->middleware(['can:transition_students.read_special_needs', 'throttle:60,1'])->name('kinder.special-needs-pdf');
        Route::get('/kinder/{student}/entscheid-{decision}.pdf', [TransitionClassController::class, 'placementDecisionPdf'])->whereIn('decision', DocumentPath::DECISIONS)->middleware(['can:placement_decisions.read_form_sensitive', 'throttle:60,1'])->name('kinder.placement-decision-pdf');
        // Personaldaten V8 (#825), vollständig oder für eine erziehungsberechtigte Person (Auflagen 2191, 2192)
        Route::get('/kinder/{student}/personaldaten.pdf', [TransitionClassController::class, 'personalDataPdf'])->middleware(['can:transition_students.read_personal', 'throttle:60,1'])->name('kinder.personal-data-pdf');
        // Scan des unterschriebenen Blatts (#231): Recht je Dokument im Controller (PaperScans::mayView), Leseprotokoll
        Route::get('/kinder/{student}/scan/{document}.pdf', [PaperScanController::class, 'view'])->whereIn('document', ['formular', 'rueckseite', ...DocumentPath::DECISIONS])->middleware('can:placement_decisions.read')->name('kinder.scan');
        // Unterschriebene Blätter im Original (#833): Recht je Dokument im Controller, Leseprotokoll; löschen wie wieder öffnen, mit frischem zweitem Faktor
        Route::get('/kinder/{student}/unterschriebene-blaetter/{original}.pdf', [SignedOriginalController::class, 'view'])->whereUuid(['student', 'original'])->middleware(['can:placement_decisions.read', 'throttle:60,1'])->name('kinder.signed-original');
        Route::delete('/kinder/{student}/unterschriebene-blaetter/{original}', [SignedOriginalController::class, 'destroy'])->whereUuid(['student', 'original'])->middleware(['can:placement_decisions.read', 'can:transition_rounds.write', 'two-factor.fresh', 'throttle:20,1'])->name('kinder.signed-original.destroy');

        /*
        | Escola (#17, Entscheid E4): signierte Dokumente ins Escola-Dossier übertragen – nur mit Recht und frischem
        | zweitem Faktor; Escola-Anmeldung höchstens 15 Minuten (Auflage 156). Suche und Probelauf als POST (keine Namen
        | in Adresszeile und Zugriffsprotokoll); GET auf diese Adressen führt zur Seite des Kindes zurück.
        | Ruht in der Januar-Fassung (#346): Schalter aus = 404; die CSV-Dateien für CMI und Escola bleiben.
        */
        Route::prefix('escola')->name('escola.')->middleware([EnsureFeatureEnabled::class.':'.Features::ESCOLA_TRANSFER, 'can:escola_transfers.write', 'two-factor.fresh', 'throttle:escola'])->group(function (): void {
            Route::get('/', [EscolaController::class, 'index'])->name('index');
            // eigene Seiten im Menü (#1002), nur lesen
            Route::get('/zuordnung', [EscolaPagesController::class, 'links'])->name('links');
            Route::get('/protokoll', [EscolaPagesController::class, 'log'])->name('log');
            Route::get('/status', [EscolaPagesController::class, 'status'])->name('status');
            Route::post('/anmelden', [EscolaController::class, 'login'])->middleware('throttle:escola-login')->name('login');
            Route::post('/methode', [EscolaController::class, 'method'])->middleware('throttle:escola-login')->name('method');
            Route::post('/code', [EscolaController::class, 'code'])->middleware('throttle:escola-login')->name('code');
            Route::post('/code/erneut', [EscolaController::class, 'resend'])->middleware('throttle:escola-login')->name('resend');
            Route::get('/kinder/{student}', [EscolaController::class, 'student'])->name('student');
            Route::post('/kinder/{student}/suche', [EscolaController::class, 'search'])->name('search');
            Route::get('/kinder/{student}/suche', fn (string $student) => redirect('/verwaltung/escola/kinder/'.$student))->whereUuid('student');
            Route::post('/kinder/{student}/zuordnung', [EscolaController::class, 'confirm'])->name('confirm');
            Route::post('/kinder/{student}/probelauf', [EscolaController::class, 'dryRun'])->name('dry-run');
            Route::get('/kinder/{student}/probelauf', fn (string $student) => redirect('/verwaltung/escola/kinder/'.$student))->whereUuid('student');
            Route::post('/kinder/{student}/uebertragen', [EscolaController::class, 'transfer'])->name('transfer');
            Route::post('/transfers/{transfer}/rueckgaengig', [EscolaController::class, 'undo'])->name('undo');
            // Sammellauf je Einschulung (#116): Übersicht; die Schritte (JSON) stehen unten in eigener Gruppe
            Route::get('/einschulungen/{round}/sammellauf', [EscolaBatchController::class, 'show'])->whereUuid('round')->name('batch.show');
        });
        // Abmelden bei Escola beendet nur und schreibt nichts: ohne frischen zweiten Faktor (Auflage 278)
        Route::prefix('escola')->name('escola.')->middleware([EnsureFeatureEnabled::class.':'.Features::ESCOLA_TRANSFER, 'can:escola_transfers.write', 'throttle:escola'])->group(function (): void {
            Route::post('/abmelden', [EscolaController::class, 'logout'])->name('logout');
        });
        // Schullaufbahn ruht in der Januar-Fassung (#345): Schalter aus = 404. Die Auskunft (oben) bleibt erreichbar.
        // Löschvorschlag der Schullaufbahn (#256, R9): eigenes Recht; Löschen einer Person mit frischem zweitem Faktor
        Route::middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:learners.delete', 'can:career_events.read'])->group(function (): void {
            Route::get('/schullaufbahn/loeschvorschlag', [CareerDeletionController::class, 'index'])->name('schullaufbahn.loeschvorschlag');
            Route::delete('/schullaufbahn/loeschvorschlag', [CareerDeletionController::class, 'destroyMany'])
                ->middleware(['two-factor.fresh', 'throttle:20,1'])->name('schullaufbahn.loeschvorschlag.destroy');
            Route::delete('/schullaufbahn/{learner}', [CareerDeletionController::class, 'destroy'])
                ->middleware(['two-factor.fresh', 'throttle:20,1'])->whereUuid('learner')->name('schullaufbahn.destroy');
        });
        // Schullaufbahn (#32): Lernende und Ereignisse; Abteilung und Bemerkung nur mit career_events.read_sensitive
        Route::get('/schullaufbahn', [CareerController::class, 'index'])->middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:career_events.read'])->name('schullaufbahn.index');
        Route::get('/schullaufbahn/{learner}', [CareerController::class, 'show'])->middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:career_events.read'])->whereUuid('learner')->name('schullaufbahn.show');
        Route::middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:career_events.write'])->group(function (): void {
            Route::post('/schullaufbahn', [CareerController::class, 'store'])->name('schullaufbahn.store');
            Route::put('/schullaufbahn/{learner}', [CareerController::class, 'update'])->whereUuid('learner')->name('schullaufbahn.update');
            Route::post('/schullaufbahn/{learner}/ereignisse', [CareerController::class, 'storeEvent'])->whereUuid('learner')->name('schullaufbahn.events.store');
            Route::put('/schullaufbahn/{learner}/ereignisse/{event}', [CareerController::class, 'updateEvent'])->whereUuid(['learner', 'event'])->name('schullaufbahn.events.update');
            // Schulhaus von Hand (#805): nie eine Schulleitung, geprüft in LearnerHouses::mayAssign()
            Route::post('/schullaufbahn/{learner}/schulhaus', [CareerHouseController::class, 'store'])->whereUuid('learner')->name('schullaufbahn.house.store');
            Route::put('/schullaufbahn/{learner}/schulhaus/{assignment}', [CareerHouseController::class, 'update'])->whereUuid(['learner', 'assignment'])->name('schullaufbahn.house.update');
        });
        Route::delete('/schullaufbahn/{learner}/ereignisse/{event}', [CareerController::class, 'destroyEvent'])
            ->middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:career_events.admin'])->whereUuid(['learner', 'event'])->name('schullaufbahn.events.destroy');

        /*
        | Prozess nach VSA (#66, U28–U30, U38): Terminplan je Einschulung; Schulpflege der Sekundarstufe und Rekurs nur mit
        | eigenem Recht und frischem zweitem Faktor (60 Minuten, #590), auch nach Abschluss der Einschulung (Entscheid im Mai/Juni).
        */
        Route::put('/einschulungen/{round}/terminplan', [RoundScheduleController::class, 'update'])->middleware('can:transition_rounds.write')->name('runden.schedule');
        Route::patch('/einschulungen/{round}/terminplan', [RoundScheduleController::class, 'updateEntry'])->middleware('can:transition_rounds.write')->name('runden.schedule.entry');
        Route::patch('/einschulungen/{round}/terminplan/pruefung', [RoundScheduleController::class, 'confirmCheck'])->middleware('can:transition_rounds.write')->name('runden.schedule.check');
        Route::put('/einschulungen/{round}/terminplan/eltern', [RoundScheduleController::class, 'publish'])->middleware('can:transition_rounds.write')->name('runden.schedule.publish');
        // zusätzlich read_sensitive: Meldungen und Grund verraten den Stand der Anhörung (Auflage 2240)
        Route::middleware(['can:placement_decisions.board_write', 'can:placement_decisions.read_sensitive', 'two-factor.fresh:extended'])->group(function (): void {
            Route::put('/kinder/{student}/schulpflege', [BoardDecisionController::class, 'board'])->name('kinder.board');
            Route::put('/kinder/{student}/rekurs', [BoardDecisionController::class, 'appeal'])->name('kinder.appeal');
        });
        // Anhörung vor der Schulpflege (#203, U45): zusätzlich read_sensitive, weil der Termin das Verfahren verrät (Auflage 639)
        Route::middleware(['can:placement_decisions.board_write', 'can:placement_decisions.read_sensitive', 'two-factor.fresh:extended'])->group(function (): void {
            Route::put('/kinder/{student}/anhoerung', [BoardHearingController::class, 'update'])->whereUuid('student')->name('kinder.hearing');
            Route::put('/kinder/{student}/anhoerung/durchgefuehrt', [BoardHearingController::class, 'held'])->whereUuid('student')->name('kinder.hearing.held');
            Route::delete('/kinder/{student}/anhoerung', [BoardHearingController::class, 'destroy'])->whereUuid('student')->name('kinder.hearing.destroy');
            // Einladungsbrief an die Eltern als PDF, nie gespeichert (Auflage 724)
            Route::get('/kinder/{student}/anhoerung/einladung.pdf', [BoardHearingController::class, 'letter'])->whereUuid('student')->middleware('throttle:30,1')->name('kinder.hearing.letter');
            Route::post('/kinder/{student}/anhoerung/einladung', [BoardHearingController::class, 'invite'])->whereUuid('student')->middleware('throttle:20,1')->name('kinder.hearing.invite');
            // Entscheid der Schulpflege als Word, je erziehungsberechtigte Person, nie gespeichert (#740)
            Route::get('/kinder/{student}/schulpflege/entscheid/{guardian}.docx', BoardDecisionLetterController::class)->whereUuid(['student', 'guardian'])->middleware('throttle:30,1')->name('kinder.board.letter');
            Route::get('/kinder/{student}/schulpflege/entscheid/{guardian}/vorschau.pdf', [BoardDecisionLetterController::class, 'preview'])->whereUuid(['student', 'guardian'])->middleware('throttle:30,1')->name('kinder.board.letter-preview');
        });
        // «nicht eintretend» (#67, U31): löscht K2–K4 endgültig; eigenes Recht, frischer zweiter Faktor, Bestätigung
        Route::post('/kinder/{student}/nicht-eintretend', [NotEnteringController::class, 'store'])
            ->middleware(['can:transition_students.mark_not_entering', 'two-factor.fresh'])->name('kinder.not-entering');
        // Übertrittsdaten von Hand löschen, wenn die Schullaufbahn ruht (#363, Auflage 1251); sonst 404 (Controller)
        Route::delete('/einschulungen/{round}/uebertrittsdaten', RoundDataDeletionController::class)->whereUuid('round')
            ->middleware(['can:transition_rounds.admin', 'two-factor.fresh', 'throttle:10,1'])->name('runden.data-deletion');
        // Übernahme aus der Einschulung (#81) und Löschvorschlag der Übertrittsdaten (R9)
        Route::middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:transition_rounds.admin', 'can:career_events.write'])->group(function (): void {
            Route::get('/schullaufbahn/uebernahme', [CareerTakeoverController::class, 'index'])->name('schullaufbahn.uebernahme');
            Route::get('/schullaufbahn/uebernahme/{round}/vorschau', [CareerTakeoverController::class, 'preview'])->whereUuid('round')->middleware('can:placement_decisions.read_sensitive')->name('schullaufbahn.uebernahme.preview');
            Route::post('/schullaufbahn/uebernahme/{round}', [CareerTakeoverController::class, 'store'])->whereUuid('round')->name('schullaufbahn.uebernahme.store');
            Route::delete('/schullaufbahn/uebernahme/{round}/uebertrittsdaten', [CareerTakeoverController::class, 'destroy'])->whereUuid('round')->name('schullaufbahn.uebernahme.destroy');
        });
        // Sonderpädagogische Massnahmen (#83): nur Schulleitung und SHP
        Route::middleware([EnsureFeatureEnabled::class.':'.Features::CAREER, 'can:career_measures.write'])->group(function (): void {
            Route::post('/schullaufbahn/{learner}/massnahmen', [CareerMeasureController::class, 'store'])->whereUuid('learner')->name('schullaufbahn.measures.store');
            Route::put('/schullaufbahn/{learner}/massnahmen/{measure}', [CareerMeasureController::class, 'update'])->whereUuid(['learner', 'measure'])->name('schullaufbahn.measures.update');
            Route::delete('/schullaufbahn/{learner}/massnahmen/{measure}', [CareerMeasureController::class, 'destroy'])->whereUuid(['learner', 'measure'])->name('schullaufbahn.measures.destroy');
        });

        /*
        | Escola-Sammellauf je Einschulung (#116, Auflagen 270–273): Schritte als JSON, je Kind eine Anfrage. Recht und
        | frischer zweiter Faktor wie Escola (Beenden ohne, siehe unten), eigene Grenze (escola-batch); Sitzung je Anfrage
        | gesperrt (block), damit sich Schritte nicht überholen.
        */
        Route::prefix('escola')->name('escola.batch.')->middleware([EnsureFeatureEnabled::class.':'.Features::ESCOLA_TRANSFER, 'can:escola_transfers.write', 'two-factor.fresh', 'throttle:escola-batch'])->group(function (): void {
            Route::post('/einschulungen/{round}/sammellauf', [EscolaBatchController::class, 'start'])->whereUuid('round')->block(10, 60)->name('start');
            Route::post('/sammellauf/{batch}/kinder/{student}/probelauf', [EscolaBatchController::class, 'dryRun'])->whereUuid(['batch', 'student'])->block(10, 60)->name('dry-run');
            Route::post('/sammellauf/{batch}/freigeben', [EscolaBatchController::class, 'confirm'])->whereUuid('batch')->block(10, 60)->name('confirm');
            Route::post('/sammellauf/{batch}/kinder/{student}/uebertragen', [EscolaBatchController::class, 'transfer'])->whereUuid(['batch', 'student'])->block(10, 60)->name('transfer');
        });
        // Beenden des Laufs (Abmelden bei Escola, Sperre frei) auch ohne frischen zweiten Faktor (Auflage 278): Recht,
        // CSRF und Bindung an die Kennung des Laufs in der Sitzung bleiben
        Route::prefix('escola')->name('escola.batch.')->middleware([EnsureFeatureEnabled::class.':'.Features::ESCOLA_TRANSFER, 'can:escola_transfers.write', 'throttle:escola-batch'])->group(function (): void {
            Route::post('/sammellauf/{batch}/beenden', [EscolaBatchController::class, 'end'])->whereUuid('batch')->block(10, 60)->name('end');
        });
        // Export der eingeteilten Lernenden als CSV (#116, Auflagen 274–276): eigenes Recht, Lesen der Zuteilung, frischer zweiter Faktor
        Route::get('/einschulungen/{round}/export/einteilung.csv', PlacementExportController::class)
            ->middleware(['can:transition_students.export', 'can:placement_decisions.read_sensitive', 'two-factor.fresh', 'throttle:10,1'])
            ->whereUuid('round')->name('runden.export');
        // Unterschriebene Entscheide je Klasse als ZIP (#732, Auflagen 1990–1994): eigenes Recht (Administration, Schulleitung, Sekretariat)
        Route::get('/unterschriebene-entscheide', [SignedDecisionsController::class, 'current'])
            ->middleware(['can:transition_rounds.read', 'can:signed_decisions.export', 'can:transition_students.read_personal'])->name('signed_decisions');
        Route::controller(SignedDecisionsController::class)->prefix('einschulungen/{round}/unterschriebene-entscheide')->whereUuid('round')->name('runden.signed_decisions')
            ->middleware(['can:transition_rounds.read', 'can:signed_decisions.export', 'can:transition_students.read_personal'])->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'download')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('.download');
            });
        // Importdateien für CMI und Escola nach Abschluss der Klasseneinteilung (#142, Auflagen 780–785, 850–853): wie
        // oben, dazu Lesen von K2; K5 ist enthalten (Auflage 780), die AHV-Nummer nicht (#1081)
        Route::get('/einschulungen/{round}/export/{format}-import.csv', EscolaImportFileController::class)
            ->middleware(['can:transition_students.export', 'can:transition_students.export_special_details', 'can:placement_decisions.read_sensitive', 'can:transition_students.read_personal', 'two-factor.fresh', 'throttle:10,1'])
            ->whereUuid('round')->whereIn('format', ['escola', 'cmi'])->name('runden.escola-datei');
        // dieselben Dateien mit der AHV-Nummer, nur Sekretariat (#1081, Auflage 2751)
        Route::get('/einschulungen/{round}/export/{format}-import-ahv.csv', [EscolaImportFileController::class, 'withNumber'])
            ->middleware(['can:transition_students.export_ahv_sensitive', 'can:transition_students.read_special_details', 'can:placement_decisions.read_form_sensitive', 'can:transition_students.read_personal', 'two-factor.fresh', 'throttle:10,1'])
            ->whereUuid('round')->whereIn('format', ['escola', 'cmi'])->name('runden.import-datei-ahv');
        /*
        | Assistent Übertritt (#110, #112, #113, Plan P1): Ablauf je Einschulung (nur Zahlen), Prüfliste Klassen und
        | Lehrpersonen mit Quittung je Gemeinde und Sammelversand, Prüfstand der Formulare («geprüft» / «Rückfrage»).
        */
        Route::get('/einschulungen/{round}/ablauf', [AssistantController::class, 'show'])->middleware('can:transition_rounds.read')->name('runden.ablauf');
        Route::get('/einschulungen/{round}/pruefliste', [ClassReviewController::class, 'index'])->middleware('can:placement_decisions.read')->name('runden.pruefliste');
        Route::middleware('can:invitations.write')->group(function (): void {
            Route::post('/einschulungen/{round}/gemeinden/{municipality}/pruefung', [ClassReviewController::class, 'store'])->middleware('throttle:20,1')->name('runden.gemeinde-pruefung.store');
            Route::delete('/einschulungen/{round}/gemeinden/{municipality}/pruefung', [ClassReviewController::class, 'destroy'])->middleware('throttle:20,1')->name('runden.gemeinde-pruefung.destroy');
            Route::post('/einschulungen/{round}/einladungen', [ClassReviewController::class, 'invite'])->middleware('throttle:5,1')->name('runden.einladungen');
            // Domain der Lehrpersonen freigeben (#690, Auflage 1891): wie auf der Seite der Schulgemeinde mit frischem zweitem Faktor
            Route::post('/einschulungen/{round}/gemeinden/{municipality}/domain', [ClassReviewController::class, 'releaseDomain'])
                ->middleware(['can:organizations.write', 'two-factor.fresh', 'throttle:20,1'])->name('runden.gemeinde-domain');
        });
        Route::get('/einschulungen/{round}/pruefstand', [FormReviewController::class, 'index'])->middleware('can:placement_decisions.read')->name('runden.pruefstand');
        Route::post('/kinder/{student}/pruefung', [FormReviewController::class, 'store'])->middleware(['can:transition_rounds.write', 'throttle:60,1'])->name('kinder.pruefung');
        // «Zweitgespräche & ZE2» (#702): je Register ein eigenes Recht, geprüft im Controller (Auflage 1910)
        Route::get('/einschulungen/{round}/ze2', [SecondTalkController::class, 'index'])->whereUuid('round')->name('runden.second_talks');
        /*
        | ZE2-Gespräche planen (#114, Schritt 9): Liste verrät die Elternerklärung, deshalb zusätzlich read_sensitive
        | (Auflagen 196, 261); Mitteilungen ohne Link, gedrosselt.
        */
        Route::middleware(['can:second_talks.write', 'can:placement_decisions.read_sensitive'])->group(function (): void {
            Route::put('/kinder/{student}/gespraech/planung', [SecondTalkController::class, 'update'])->whereUuid('student')->name('kinder.second_talk');
            Route::post('/kinder/{student}/gespraech/planung/mitteilung', [SecondTalkController::class, 'notify'])->whereUuid('student')->middleware('throttle:20,1')->name('kinder.second_talk.notify');
            Route::post('/einschulungen/{round}/ze2/mitteilungen', [SecondTalkController::class, 'notifyAll'])->whereUuid('round')->middleware('throttle:10,1')->name('runden.second_talks.notify');
            // Anfragen der Klassenlehrpersonen für Zweitgespräche (#229) und Einladung der Eltern (#230)
            Route::get('/einschulungen/{round}/ze2-anfragen', [SecondTalkRequestController::class, 'index'])->whereUuid('round')->name('runden.second_talk_requests');
            Route::put('/ze2-anfragen/{secondTalkRequest}/erledigt', [SecondTalkRequestController::class, 'done'])->whereUuid('secondTalkRequest')->middleware('throttle:60,1')->name('second_talk_requests.done');
            Route::get('/kinder/{student}/gespraech/einladung.pdf', [SecondTalkInvitationController::class, 'pdf'])->whereUuid('student')->middleware('throttle:60,1')->name('kinder.second_talk.invitation_pdf');
            Route::post('/kinder/{student}/gespraech/einladung/mail', [SecondTalkInvitationController::class, 'mail'])->whereUuid('student')->middleware('throttle:10,1')->name('kinder.second_talk.invitation_mail');
        });
        /*
        | Lehrpersonen der Sek für Zweitgespräche (#216, U52): meldet die Schulleitung je Einschulung; ohne read_sensitive
        | (die Liste verrät keine Fälle, Auflage 683).
        */
        Route::middleware('can:second_talk_teachers.write')->group(function (): void {
            Route::get('/einschulungen/{round}/ze2-lehrpersonen', [SecondTalkTeacherController::class, 'index'])->whereUuid('round')->name('runden.second_talk_teachers');
            Route::post('/einschulungen/{round}/ze2-lehrpersonen', [SecondTalkTeacherController::class, 'store'])->whereUuid('round')->middleware('throttle:30,1')->name('runden.second_talk_teachers.store');
            Route::put('/ze2-lehrpersonen/{teacher}', [SecondTalkTeacherController::class, 'update'])->whereUuid('teacher')->middleware('throttle:30,1')->name('second_talk_teachers.update');
            Route::delete('/ze2-lehrpersonen/{teacher}', [SecondTalkTeacherController::class, 'destroy'])->whereUuid('teacher')->middleware('throttle:30,1')->name('second_talk_teachers.destroy');
        });
        /*
        | Elternzugänge (#224 E1c, O7, Auflage 742): Stand je Zugang, Entsperren nur hier, Widerrufen auch hier. Nur mit
        | eingeschaltetem Elternzugang (sonst 404) und parent_access.write (Sekretariat, Administration); Aktionen mit
        | frischem zweitem Faktor (60 Minuten, #590).
        */
        Route::middleware([EnsureParentAccessEnabled::class, 'can:parent_access.write'])->group(function (): void {
            Route::get('/einschulungen/{round}/elternzugaenge', [ParentAccessController::class, 'index'])->whereUuid('round')->name('runden.parent_accesses');
            // Zugang ansehen (#916): Einzelheiten und, erst auf Klick, der Verlauf
            Route::middleware('throttle:60,1')->group(function (): void {
                Route::get('/elternzugaenge/{access}', [ParentAccessController::class, 'show'])->whereUuid('access')->name('parent_accesses.show');
                Route::get('/elternzugaenge/{access}/verlauf', [ParentAccessController::class, 'history'])->whereUuid('access')->name('parent_accesses.history');
                Route::get('/elternzugaenge/{access}/brief/vorschau.pdf', [ParentAccessController::class, 'letterPreview'])->whereUuid('access')->name('parent_accesses.letter-preview');
            });
            // Ansicht der Eltern (#913, Auflage 2300): Seiten des Elternzugangs mit einer erfundenen Familie, nur lesen
            foreach (ParentPreviewController::PAGES as $page) {
                Route::get('/elternansicht/'.$page, ParentPreviewController::class)->defaults('page', $page)->name('parent_preview.'.$page);
            }
            Route::middleware(['two-factor.fresh:extended', 'throttle:30,1'])->group(function (): void {
                Route::post('/elternzugaenge/{access}/entsperren', [ParentAccessController::class, 'unlock'])->whereUuid('access')->name('parent_accesses.unlock');
                Route::post('/elternzugaenge/{access}/widerrufen', [ParentAccessController::class, 'revoke'])->whereUuid('access')->name('parent_accesses.revoke');
                Route::post('/elternzugaenge/personen/{guardian}/vermerk-setzen', [ParentAccessController::class, 'denyAccess'])->whereUuid('guardian')->name('parent_accesses.deny');
            });
            // Vermerk «kein Elternzugang» entfernen (nur die Verwaltung, Auflage 755, #343) und Widerruf aufheben (#694): Beides lockert einen Schutz, darum weiter 10 Minuten (#590). Neue Aktionen wie «Auf Brief umstellen» (#745) ebenso
            Route::middleware(['two-factor.fresh', 'throttle:30,1'])->group(function (): void {
                Route::post('/elternzugaenge/{access}/vermerk-entfernen', [ParentAccessController::class, 'allowAccess'])->whereUuid('access')->name('parent_accesses.allow');
                Route::post('/elternzugaenge/{access}/auf-brief', [ParentAccessController::class, 'requireLetter'])->whereUuid('access')->name('parent_accesses.require-letter');
                Route::post('/elternzugaenge/{access}/widerruf-aufheben', [ParentAccessController::class, 'restore'])->whereUuid('access')->name('parent_accesses.restore');
                // Bestätigung, Link und Brief mit Code neu auslösen (#916)
                Route::post('/elternzugaenge/{access}/bestaetigung', [ParentAccessController::class, 'confirm'])->whereUuid('access')->name('parent_accesses.confirm');
                Route::post('/elternzugaenge/{access}/link', [ParentAccessController::class, 'send'])->whereUuid('access')->name('parent_accesses.send');
                Route::post('/elternzugaenge/{access}/brief', [ParentAccessController::class, 'letter'])->whereUuid('access')->name('parent_accesses.letter');
            });
        });
        /*
        | Meldungen der Eltern zu den Personalien (#225 E2, Entscheid F3, Auflagen 741, 742): übernehmen oder verwerfen je
        | Feld bzw. alle eines Kindes. Nur mit eingeschaltetem Elternzugang (sonst 404) und parent_reports.write
        | (Sekretariat, Administration).
        */
        Route::middleware([EnsureParentAccessEnabled::class, 'can:parent_reports.write'])->group(function (): void {
            Route::get('/einschulungen/{round}/elternmeldungen', [ParentReportController::class, 'index'])->whereUuid('round')->name('runden.parent_reports');
            Route::middleware('throttle:60,1')->group(function (): void {
                Route::post('/elternmeldungen/{item}/uebernehmen', [ParentReportController::class, 'accept'])->whereUuid('item')->name('parent_reports.accept');
                Route::post('/elternmeldungen/{item}/verwerfen', [ParentReportController::class, 'reject'])->whereUuid('item')->name('parent_reports.reject');
                Route::post('/kinder/{student}/elternmeldungen/uebernehmen', [ParentReportController::class, 'acceptAll'])->whereUuid('student')->name('parent_reports.accept_all');
                // ohne Brief gesendet, gilt erst nach der Bestätigung (#1046)
                Route::post('/elternmeldungen/unbestaetigt/{pending}/bestaetigen', [ParentReportController::class, 'confirmSubmission'])->whereUuid('pending')->name('parent_reports.confirm_submission');
                Route::post('/elternmeldungen/unbestaetigt/{pending}/verwerfen', [ParentReportController::class, 'discardSubmission'])->whereUuid('pending')->name('parent_reports.discard_submission');
                // Gemeldete zweite Person als Ganzes (#658)
                Route::post('/kinder/{student}/elternmeldungen/zweite-person/uebernehmen', [ParentReportController::class, 'acceptSecond'])->whereUuid('student')->name('parent_reports.accept_second');
                Route::post('/kinder/{student}/elternmeldungen/zweite-person/verwerfen', [ParentReportController::class, 'rejectSecond'])->whereUuid('student')->name('parent_reports.reject_second');
            });
        });
        // Schulpflege und Rekurse (#706, U92): Verfahrensverlauf je Kind, mit Leseprotokoll
        Route::get('/einschulungen/{round}/schulpflege', [BoardCaseController::class, 'index'])->whereUuid('round')
            ->middleware('can:placement_decisions.read_sensitive')->name('runden.board_cases');
        /*
        | Zuteilungswünsche der Eltern (#115, #704, Schritt 10). Für die Seite genügt placement_wishes.write (auch
        | Sekretariat): Ohne read_sensitive enthält sie nur Wünsche, Art, Eingang und Ergebnis ohne Grund. Ergebnis setzen
        | und Grund nur mit read_sensitive (Auflagen 196, 266). Die Adresse rekurse-wuensche leitet nur noch weiter.
        */
        Route::middleware('can:placement_wishes.write')->group(function (): void {
            Route::get('/einschulungen/{round}/rekurse-wuensche', [PlacementWishController::class, 'index'])->whereUuid('round')->name('runden.appeals_wishes');
            Route::get('/einschulungen/{round}/zuteilungswuensche', [PlacementWishController::class, 'wishes'])->whereUuid('round')->name('runden.wishes');
            Route::post('/kinder/{student}/wuensche', [PlacementWishController::class, 'store'])->whereUuid('student')->name('kinder.wishes.store');
            Route::put('/wuensche/{wish}', [PlacementWishController::class, 'update'])->whereUuid('wish')->name('wuensche.update');
            Route::put('/wuensche/{wish}/ergebnis', [PlacementWishController::class, 'outcome'])->whereUuid('wish')->middleware('can:placement_decisions.read_sensitive')->name('wuensche.outcome');
            Route::delete('/wuensche/{wish}', [PlacementWishController::class, 'destroy'])->whereUuid('wish')->name('wuensche.destroy');
        });
        /*
        | Klasseneinteilung (#31, Schritt 11, Auflagen 520–529): Schulhäuser und Sek-Klassen, Einteilungsseite, Klassenliste
        | und alle Änderungen nur mit class_assignments.write UND placement_decisions.read_sensitive (Auflagen 521, 522,
        | 525). Die Übersicht je Schulhaus und Klasse genügt transition_rounds.read; ohne read_sensitive liefert der
        | Controller weder Abteilungen noch «Zuteilung offen» (Auflagen 524, 527).
        | Schulhäuser, Schulleitungen, Regeln, «Klassen übernehmen» und «Einteilung abschliessen» zusätzlich nur mit
        | class_assignments.manage_houses, das die Schulleitung nicht hat (#439, Auflage 1552).
        */
        // Bild eines Schulhauses (#720): ohne «Zuteilung lesen», sonst stünde jeder Abruf als Lesen besonderer Angaben im Protokoll (Auflage 2160)
        Route::get('/sek-schulhaeuser/{house}/bild', [SecondarySchoolHouseImageController::class, 'show'])->whereUuid('house')->middleware('can:class_assignments.write')->name('sek-klassen.houses.image');
        Route::middleware(['can:class_assignments.write', 'can:placement_decisions.read_sensitive'])->group(function (): void {
            Route::get('/einschulungen/{round}/sek-klassen', [SecondarySchoolController::class, 'index'])->whereUuid('round')->name('sek-klassen.index');
            Route::middleware('throttle:60,1')->group(function (): void {
                Route::post('/sek-schulhaeuser', [SecondarySchoolController::class, 'storeHouse'])->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.store');
                Route::put('/sek-schulhaeuser/{house}', [SecondarySchoolController::class, 'updateHouse'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.update');
                Route::delete('/sek-schulhaeuser/{house}', [SecondarySchoolController::class, 'destroyHouse'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.destroy');
                Route::post('/sek-schulhaeuser/{house}/reaktivieren', [SecondarySchoolController::class, 'restoreHouse'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.restore');
                // Schulleitung je Schulhaus (#221) und Regel Primarschulhaus → Sek-Schulhaus (#223)
                Route::put('/sek-schulhaeuser/{house}/schulleitung', [SecondarySchoolController::class, 'heads'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.heads');
                // Eigenes Bild (#720)
                Route::post('/sek-schulhaeuser/{house}/bild', [SecondarySchoolHouseImageController::class, 'update'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.image.update');
                Route::delete('/sek-schulhaeuser/{house}/bild', [SecondarySchoolHouseImageController::class, 'destroy'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.houses.image.destroy');
                Route::put('/einschulungen/{round}/schulhaus-regeln', [SecondaryHouseRuleController::class, 'update'])->whereUuid('round')->middleware('can:class_assignments.manage_houses')->name('schulhaus-regeln.update');
                Route::put('/einschulungen/{round}/klassengroessen', [SecondaryHouseRuleController::class, 'classSizes'])->whereUuid('round')->middleware('can:class_assignments.manage_houses')->name('schulhaus-regeln.class_sizes');
                Route::put('/sek-schulhaeuser/{house}/farbe', [SecondaryHouseRuleController::class, 'color'])->whereUuid('house')->middleware('can:class_assignments.manage_houses')->name('schulhaus-regeln.color');
                Route::post('/einschulungen/{round}/sek-klassen', [SecondarySchoolController::class, 'storeClass'])->whereUuid('round')->name('sek-klassen.store');
                Route::post('/einschulungen/{round}/sek-klassen/uebernehmen', [SecondarySchoolController::class, 'copyFromPrevious'])->whereUuid('round')->middleware('can:class_assignments.manage_houses')->name('sek-klassen.copy');
                Route::put('/sek-klassen/{class}', [SecondarySchoolController::class, 'updateClass'])->whereUuid('class')->name('sek-klassen.update');
                Route::delete('/sek-klassen/{class}', [SecondarySchoolController::class, 'destroyClass'])->whereUuid('class')->name('sek-klassen.destroy');
                Route::post('/einschulungen/{round}/klasseneinteilung', [ClassAssignmentController::class, 'assign'])->whereUuid('round')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.assign');
                Route::post('/einschulungen/{round}/klasseneinteilung/entfernen', [ClassAssignmentController::class, 'remove'])->whereUuid('round')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.remove');
                Route::post('/einschulungen/{round}/klasseneinteilung/abschliessen', [ClassAssignmentController::class, 'complete'])->whereUuid('round')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->middleware('can:class_assignments.manage_houses')->name('klasseneinteilung.complete');
                // Visuelle Einteilung und Varianten (#756, #757, #742)
                Route::post('/einschulungen/{round}/klasseneinteilung/verschieben', [ClassAssignmentController::class, 'move'])->whereUuid('round')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.move');
                Route::post('/einschulungen/{round}/klasseneinteilung/varianten', [ClassAssignmentController::class, 'storeVariant'])->whereUuid('round')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.variants.store');
                Route::post('/klassenvarianten/{variant}/verschieben', [ClassAssignmentController::class, 'moveVariant'])->whereUuid('variant')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.variants.move');
                Route::post('/klassenvarianten/{variant}/uebernehmen', [ClassAssignmentController::class, 'adoptVariant'])->whereUuid('variant')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.variants.adopt');
                Route::delete('/klassenvarianten/{variant}', [ClassAssignmentController::class, 'destroyVariant'])->whereUuid('variant')->middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->name('klasseneinteilung.variants.destroy');
            });
            Route::get('/einschulungen/{round}/schulhaus-regeln', [SecondaryHouseRuleController::class, 'index'])->whereUuid('round')->name('schulhaus-regeln.index');
            // Kinder einteilen und Klassenliste ruhen in der Januar-Fassung (#344): Schalter aus = 404
            Route::middleware(EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT)->group(function (): void {
                Route::get('/einschulungen/{round}/klasseneinteilung', [ClassAssignmentController::class, 'index'])->whereUuid('round')->name('klasseneinteilung.index');
                Route::get('/einschulungen/{round}/klasseneinteilung/planer', [ClassAssignmentController::class, 'planner'])->whereUuid('round')->name('klasseneinteilung.planner');
                Route::get('/einschulungen/{round}/klasseneinteilung/varianten', [ClassAssignmentController::class, 'variants'])->whereUuid('round')->name('klasseneinteilung.variants');
                // Briefe «Klassenzuteilung» an die Eltern (#739, Auflagen 2039–2043): dazu die Personalien der Eltern
                Route::controller(ClassLettersController::class)->prefix('einschulungen/{round}/klasseneinteilung/briefe')->whereUuid('round')->middleware('can:transition_students.read_personal')->name('klasseneinteilung.letters')->group(function (): void {
                    Route::get('/', 'index');
                    Route::get('/vorschau.pdf', 'example')->middleware('throttle:60,1')->name('.preview');
                    Route::post('/', 'download')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('.download');
                });
                // Klassenzuteilung im Elternzugang (#739, Auflagen 2044–2049): dazu die Elternzugänge
                Route::controller(ClassAnnouncementController::class)->prefix('einschulungen/{round}/klasseneinteilung/elternzugang')->whereUuid('round')
                    ->middleware([EnsureParentAccessEnabled::class, 'can:parent_access.write', 'can:transition_students.read_personal'])->name('klasseneinteilung.announcement')->group(function (): void {
                        Route::get('/', 'index');
                        Route::put('/', 'update')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('.update');
                        Route::post('/', 'send')->middleware(['two-factor.fresh', 'throttle:10,1'])->name('.send');
                    });
                Route::get('/sek-klassen/{class}/liste', [ClassAssignmentController::class, 'classList'])->whereUuid('class')->name('klasseneinteilung.class_list');
            });
        });
        Route::get('/einschulungen/{round}/klasseneinteilung/uebersicht', [ClassAssignmentController::class, 'overview'])->whereUuid('round')
            ->middleware([EnsureFeatureEnabled::class.':'.Features::CLASS_ASSIGNMENT, 'can:transition_rounds.read'])->name('klasseneinteilung.overview');
    });

    /*
    | Administration (#39, KONZEPT-ADMIN): nur mit zweitem Faktor und Recht «Administration öffnen»; jede Seite prüft
    | zusätzlich ihr eigenes Recht. Keine Seite zeigt K3/K4 oder daraus abgeleitete Zählungen (U15).
    */
    // frühere Adresse der Statistik (seit #564 unter «Überblick», ausserhalb der Administration)
    Route::get('/admin/statistik', fn (Request $request) => redirect('/verwaltung/statistik'.($request->getQueryString() !== null ? '?'.$request->getQueryString() : ''), 302))
        ->name('statistik.redirect');

    // Personen und Auskunft (#1024, #1025, U185): Zusatzrolle «Auskunft», auch ohne «Administration öffnen»; weitere Rechte je Datensatzart im Controller
    Route::prefix('admin/personen')->name('admin.personen.')->controller(PersonController::class)
        ->middleware(['can:subject_access.export', 'two-factor.fresh', TransitionHeaders::class, EncryptHistoryMiddleware::class])->group(function (): void {
            Route::get('/', 'index')->middleware('throttle:60,1')->name('index');
            Route::post('/', 'index')->middleware('throttle:60,1')->name('search');
            Route::get('/{kind}/{person}/auskunft', 'show')->whereIn('kind', array_keys(ContactDisclosure::RIGHTS))->whereUuid('person')->middleware('throttle:30,1')->name('auskunft');
            Route::post('/{kind}/{person}/auskunft', 'request')->whereIn('kind', array_keys(ContactDisclosure::RIGHTS))->whereUuid('person')->middleware('throttle:10,1')->name('auskunft.request');
        });

    Route::prefix('admin')->name('admin.')->middleware('can:administration.access')->group(function (): void {
        Route::get('/', OverviewController::class)->name('uebersicht');

        // Titelbilder (#655, #932): ansehen ohne weiteres Recht, keine Personendaten; austauschen wie Einstellungen
        Route::get('/titelbilder', [TitlePictureController::class, 'index'])->name('titelbilder');
        Route::middleware(['can:settings.write', 'two-factor.fresh', 'throttle:60,1'])->controller(TitlePictureController::class)->group(function (): void {
            Route::put('/titelbilder', 'update')->name('titelbilder.update');
            Route::post('/titelbilder/bilder', 'store')->name('titelbilder.store');
            Route::put('/titelbilder/bilder/{image}', 'animate')->whereUuid('image')->name('titelbilder.animate');
            Route::delete('/titelbilder/bilder/{image}', 'destroy')->whereUuid('image')->name('titelbilder.destroy');
        });

        // Frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen (Auflage 85)
        Route::get('/bestaetigen', [StepUpController::class, 'show'])->name('step-up');
        Route::post('/bestaetigen', [StepUpController::class, 'verify'])->middleware('throttle:10,1,step-up')->name('step-up.verify');

        // Rollen und Berechtigungen (#912): nur ansehen, ohne Namen
        Route::middleware('can:users.manage')->controller(RoleOverviewController::class)->group(function (): void {
            Route::get('/rollen', 'index')->name('rollen');
            Route::get('/rollen/seiten', 'pages')->name('rollen.seiten');
        });

        // Benutzer (#43, KONZEPT-ADMIN AD6–AD9): Regeln in App\Access\AccountAdministration und RoleRequests
        Route::middleware('can:users.manage')->prefix('benutzer')->name('benutzer.')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('index');
            // Schule EduKSX-Ident zuordnen: prüfen und bestätigen, nur Organisations-Admin (#433)
            Route::middleware('two-factor.fresh')->prefix('ident-zuordnung')->name('ident-handover.')->group(function (): void {
                Route::get('/', [IdentHandoverController::class, 'show'])->name('show');
                Route::post('/', [IdentHandoverController::class, 'confirm'])->middleware('throttle:20,1')->name('confirm');
                Route::delete('/', [IdentHandoverController::class, 'withdraw'])->name('withdraw');
            });
            // Personen ohne Konto der Registry (#1051): Klassenlehrpersonen und Eltern. Suche nur per POST, ohne Zwischenspeicher
            Route::controller(AccessRegisterController::class)->middleware([TransitionHeaders::class, EncryptHistoryMiddleware::class])->group(function (): void {
                Route::middleware('can:invitations.write')->prefix('klassenlehrpersonen')->name('teachers.')->group(function (): void {
                    Route::get('/', 'teachers')->middleware('throttle:60,1')->name('index');
                    Route::post('/', 'teachers')->middleware('throttle:60,1')->name('search');
                    Route::middleware(['two-factor.fresh:extended', 'throttle:30,1'])->whereUuid('link')->group(function (): void {
                        Route::post('/{link}/widerrufen', 'revoke')->name('revoke');
                        Route::post('/{link}/entsperren', 'unlock')->name('unlock');
                    });
                });
                // Liste über alle Einschulungen: frische Bestätigung (60 Minuten)
                Route::middleware([EnsureParentAccessEnabled::class, 'can:parent_access.write', 'two-factor.fresh:extended', 'throttle:60,1'])->prefix('eltern')->name('parents.')->group(function (): void {
                    Route::get('/', 'parents')->name('index');
                    Route::post('/', 'parents')->name('search');
                });
            });
            Route::get('/{user}', [UserController::class, 'show'])->name('show');
            // jede Änderung an Konten verlangt eine frische Bestätigung (AD8, Auflage 85)
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::post('/', [UserController::class, 'store'])->name('store');
                // Auskunft zum Konto, auch gesperrt oder ersetzt (#486)
                Route::post('/{user}/auskunft', [UserController::class, 'requestDisclosure'])->name('disclosure.request');
                Route::get('/{user}/auskunft', [UserController::class, 'disclosure'])->middleware(['throttle:30,1', TransitionHeaders::class, EncryptHistoryMiddleware::class])->name('disclosure');
                Route::post('/{user}/sperren', [UserController::class, 'disable'])->middleware('can:accounts.lock')->name('disable');
                Route::post('/{user}/entsperren', [UserController::class, 'enable'])->middleware('can:accounts.lock')->name('enable');
                // nach dem letzten Öffnen von Hand noch einmal, zu zweit (#484)
                Route::post('/{user}/oeffnen-beantragen', [UserController::class, 'requestReopening'])->name('reopening.request');
                Route::post('/{user}/oeffnen-bestaetigen', [UserController::class, 'confirmReopening'])->name('reopening.confirm');
                Route::post('/{user}/oeffnen-ablehnen', [UserController::class, 'rejectReopening'])->name('reopening.reject');
                // Gesperrtes Konto löschen bzw. nach einer Meldung aus Ident behalten (#436)
                Route::post('/{user}/loeschen', [UserController::class, 'destroy'])->name('destroy');
                Route::post('/{user}/behalten', [UserController::class, 'keep'])->name('keep');
                Route::post('/{user}/rollenantrag', [UserController::class, 'requestRole'])->name('role-request');
                // Zusatzrolle «Auskunft» entziehen (#261): ohne zweite Person, mit Geschäftsnummer
                Route::post('/{user}/auskunft-entziehen', [UserController::class, 'revokeSubjectAccess'])->name('subject-access.revoke');
                Route::put('/{user}', [UserController::class, 'update'])->name('update');
                Route::put('/{user}/rolle', [UserController::class, 'role'])->name('role');
                Route::middleware('can:accounts.reset_factor')->group(function (): void {
                    Route::post('/{user}/zwei-faktor-zuruecksetzen', [UserController::class, 'resetTwoFactor'])->name('reset-two-factor');
                    // geschütztes Konto: zweite Person der Benutzerverwaltung (#532, ZF10)
                    Route::post('/{user}/zwei-faktor-bestaetigen', [UserController::class, 'confirmTwoFactorReset'])->name('reset-two-factor.confirm');
                    Route::post('/{user}/zwei-faktor-ablehnen', [UserController::class, 'rejectTwoFactorReset'])->name('reset-two-factor.reject');
                });
                Route::post('/{user}/einladung', [UserController::class, 'invitation'])->name('invitation');
                Route::post('/{user}/bestaetigung', [UserController::class, 'confirmation'])->name('confirmation');
                // Verknüpfung mit EduKSX-Ident lösen und eine neue freigeben (#442)
                Route::post('/{user}/ident-loesen', [IdentLinkController::class, 'unlink'])->name('ident.unlink');
                Route::post('/{user}/ident-freigeben', [IdentLinkController::class, 'release'])->name('ident.release');
                // zu zweit ein neues Konto freigeben oder die Anmeldung einem anderen Konto zuordnen (#477)
                Route::post('/{user}/ident-anderes-konto', [IdentLinkController::class, 'releaseTo'])->name('ident.release-to');
                Route::post('/{user}/ident-anfrage', [IdentLinkController::class, 'request'])->name('ident.request');
                Route::post('/{user}/ident-entscheid', [IdentLinkController::class, 'decide'])->name('ident.decide');
            });
        });
        // Primarschulgemeinden (#44) seit #158 unter /verwaltung/schulen; frühere Pfade leiten dauerhaft weiter
        Route::get('/primarschulgemeinden/{path?}', fn (?string $path = null) => redirect('/verwaltung/schulen'.($path !== null ? '/'.$path : ''), 301))
            ->where('path', '.*')->name('primarschulgemeinden.redirect');
        Route::get('/organisationen/{path?}', fn (?string $path = null) => redirect('/verwaltung/schulen'.($path !== null ? '/'.$path : ''), 301))
            ->where('path', '.*')->name('organisationen.redirect');
        // Einstellungen, System, Entwickler (#63, KONZEPT-ADMIN AD11–AD13) und Statistik (#64, AD17, AD18)
        Route::get('/einstellungen', [SettingsController::class, 'show'])->middleware('can:settings.write')->name('einstellungen');
        Route::put('/einstellungen', [SettingsController::class, 'update'])->middleware(['can:settings.write', 'two-factor.fresh'])->name('einstellungen.update');
        // Logos für Briefe und Mail-Signatur (#578, #812)
        Route::get('/einstellungen/logo/{purpose}', [SchoolLogoController::class, 'preview'])->middleware('can:settings.write')->name('einstellungen.logo.show');
        Route::post('/einstellungen/logo/{purpose}', [SchoolLogoController::class, 'update'])->middleware(['can:settings.write', 'two-factor.fresh'])->name('einstellungen.logo.update');
        Route::delete('/einstellungen/logo/{purpose}', [SchoolLogoController::class, 'destroy'])->middleware(['can:settings.write', 'two-factor.fresh'])->name('einstellungen.logo.destroy');
        // Bestätigungen der Schule und der Schulpflege (#780)
        Route::get('/einstellungen/bestaetigungen', [SchoolApprovalController::class, 'index'])->middleware('can:settings.write')->name('bestaetigungen');
        Route::middleware(['can:settings.write', 'two-factor.fresh', 'throttle:30,1'])->group(function (): void {
            Route::put('/einstellungen/bestaetigungen/{subject}', [SchoolApprovalController::class, 'store'])->whereIn('subject', SchoolApprovals::subjects())->name('bestaetigungen.store');
            Route::delete('/einstellungen/bestaetigungen/{subject}', [SchoolApprovalController::class, 'destroy'])->whereIn('subject', SchoolApprovals::subjects())->name('bestaetigungen.destroy');
        });
        // Standardwerte (#960, #961): Übersicht, Vergleich und zurück zum Standard
        Route::get('/standardwerte', [StandardController::class, 'index'])->middleware('can:settings.write')->name('standardwerte');
        Route::post('/standardwerte/zuruecksetzen', [StandardController::class, 'reset'])->middleware(['can:settings.write', 'two-factor.fresh', 'throttle:30,1'])->name('standardwerte.zuruecksetzen');
        Route::post('/standardwerte/behalten', [StandardController::class, 'keep'])->middleware(['can:settings.write', 'throttle:30,1'])->name('standardwerte.behalten');
        // als Datei ausgeben und einlesen (#963); die Prüfung einer Datei speichert nichts
        Route::controller(StandardTransferController::class)->prefix('standardwerte')->name('standardwerte.')->middleware('can:settings.write')->group(function (): void {
            Route::get('/ausgeben', 'export')->name('ausgeben');
            Route::post('/ausgeben', 'download')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('datei');
            Route::get('/einlesen', 'import')->name('einlesen');
            Route::post('/einlesen/pruefen', 'check')->middleware('throttle:30,1')->name('pruefen');
            Route::post('/einlesen/vorschau', 'preview')->middleware('throttle:30,1')->name('vorschau');
            Route::post('/einlesen', 'store')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('uebernehmen');
        });
        // Länder und Sprachen (#965)
        Route::controller(CodeListController::class)->prefix('listen')->name('listen')->middleware('can:settings.write')->group(function (): void {
            Route::get('/', 'index');
            Route::post('/{list}', 'store')->whereIn('list', array_keys(CodeListController::PATHS))->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.store');
            Route::post('/{list}/{code}/standard', 'reset')->whereIn('list', array_keys(CodeListController::PATHS))->where('code', '[A-Za-z]{2,3}')->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.reset');
        });
        // Übersetzungen des Elternzugangs (#968)
        Route::controller(TranslationController::class)->prefix('uebersetzungen')->name('uebersetzungen')->middleware('can:settings.write')->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{language}', 'index')->whereIn('language', array_keys(ParentLanguages::NAMES))->name('.sprache');
            Route::post('/{language}', 'store')->whereIn('language', array_keys(ParentLanguages::NAMES))->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.store');
            Route::post('/{language}/standard', 'reset')->whereIn('language', array_keys(ParentLanguages::NAMES))->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.reset');
        });
        // Ferien je Schuljahr (#966)
        Route::get('/ferien', [HolidayController::class, 'index'])->middleware('can:settings.write')->name('ferien');
        Route::put('/ferien/{year}', [HolidayController::class, 'update'])->where('year', '20[0-9]{2}')->middleware(['can:settings.write', 'two-factor.fresh', 'throttle:60,1'])->name('ferien.update');
        // Betriebsvertrag (#1061): enthält Namen und Telefonnummern, darum ohne Zwischenspeicher und mit verschlüsseltem Verlauf
        Route::controller(OperatingContractController::class)->prefix('betriebsvertrag')->name('vertrag')
            ->middleware(['can:settings.write', 'can:users.manage', TransitionHeaders::class, EncryptHistoryMiddleware::class])->group(function (): void {
                Route::get('/', 'show');
                Route::get('/bestaetigen', 'stepUp')->middleware('two-factor.fresh')->name('.step-up');
                Route::get('/vertrag.{format}', 'document')->whereIn('format', ['pdf', 'docx'])->middleware('throttle:60,1')->name('.dokument');
                Route::put('/', 'update')->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.update');
            });
        // Vorgaben vor echten Daten und Vorabkontrolle (#1070), gleiche Rechte wie der Betriebsvertrag
        Route::middleware(['can:settings.write', 'can:users.manage', TransitionHeaders::class, EncryptHistoryMiddleware::class])->group(function (): void {
            Route::get('/vorgaben', RequirementsController::class)->name('vorgaben');
            Route::controller(PriorCheckController::class)->prefix('vorabkontrolle')->name('vorabkontrolle')->group(function (): void {
                Route::get('/', 'show');
                Route::get('/bestaetigen', 'stepUp')->middleware('two-factor.fresh')->name('.step-up');
                Route::get('/vorabkontrolle.{format}', 'document')->whereIn('format', ['pdf', 'docx'])->middleware('throttle:60,1')->name('.dokument');
                Route::put('/', 'update')->middleware(['two-factor.fresh', 'throttle:60,1'])->name('.update');
            });
        });
        // signierte Eildatei von EduKSX (#969)
        Route::controller(StandardPackageController::class)->prefix('standardwerte/eildatei')->name('standardwerte.eildatei')->middleware('can:settings.write')->group(function (): void {
            Route::get('/', 'show');
            Route::post('/pruefen', 'check')->middleware('throttle:30,1')->name('.pruefen');
            Route::post('/', 'store')->middleware(['two-factor.fresh', 'throttle:20,1'])->name('.einspielen');
        });
        Route::get('/standardwerte/vergleich/{item}', [StandardController::class, 'compare'])->where('item', '[a-z0-9:._-]+')->middleware('can:settings.write')->name('standardwert');
        Route::post('/standardwerte/vergleich/{item}', [StandardController::class, 'take'])->where('item', '[a-z0-9:._-]+')->middleware(['can:settings.write', 'two-factor.fresh', 'throttle:30,1'])->name('standardwert.uebernehmen');
        // Mail - Kommunikation (#315): Verbindungen, Versand nach Mailart, Vorlagen und Mail-Protokoll an einem Ort.
        // Ändern nur mit frisch bestätigtem zweitem Faktor; vorher zur Bestätigung und zurück zur Seite (#107, UI-Befund S1)
        Route::prefix('mail')->name('mail.')->group(function (): void {
            Route::redirect('/', '/admin/mail/verbindungen')->name('start');
            Route::middleware('can:settings.write')->group(function (): void {
                Route::get('/verbindungen', [MailCommunicationController::class, 'connections'])->name('verbindungen');
                Route::get('/versand', [MailCommunicationController::class, 'routes'])->name('versand');
                Route::get('/vorlagen', [MailCommunicationController::class, 'templates'])->name('vorlagen');
                Route::get('/vorlagen/{key}/{variant?}', [MailCommunicationController::class, 'template'])
                    ->where(['key' => '[a-z0-9-]+', 'variant' => '[a-z_]+'])->name('vorlage');
                // Dokumentvorlagen (#585)
                Route::post('/vorlagen/{key}/{variant}/vorschau', [MailCommunicationController::class, 'draftTemplate'])
                    ->where(['key' => '[a-z0-9-]+', 'variant' => '[a-z0-9_-]+'])->middleware('throttle:240,1')->name('vorlage.entwurf');
                Route::get('/dokumente', [DocumentTemplateController::class, 'index'])->name('dokumente');
                // Briefpapier (#641) und frühere Fassungen (#642)
                Route::get('/dokumente/briefpapier', [LetterheadController::class, 'edit'])->name('briefpapier');
                Route::get('/dokumente/briefpapier/muster.pdf', [LetterheadController::class, 'sample'])->name('briefpapier.muster');
                Route::get('/dokumente/{key}/fassungen/{version}', [DocumentTemplateController::class, 'version'])->where('key', '[a-z0-9-]+')->whereUuid('version')->name('dokument.fassung');
                Route::get('/dokumente/{key}', [DocumentTemplateController::class, 'edit'])->where('key', '[a-z0-9-]+')->name('dokument');
                Route::get('/dokumente/{key}/vorschau.pdf', [DocumentTemplateController::class, 'preview'])->where('key', '[a-z0-9-]+')->name('dokument.vorschau');
                // ungespeicherter Text als Blöcke (#579): liest nur, darum ohne zweiten Faktor
                Route::post('/dokumente/{key}/vorschau', [DocumentTemplateController::class, 'draft'])->where('key', '[a-z0-9-]+')->middleware('throttle:240,1')->name('dokument.entwurf');
                Route::get('/zweiter-faktor', [MailCommunicationController::class, 'stepUp'])->middleware('two-factor.fresh')->name('step-up');
                Route::middleware(['two-factor.fresh', 'throttle:30,1,mail-change'])->group(function (): void {
                    Route::put('/absender', [MailCommunicationController::class, 'updateSender'])->name('absender.update');
                    Route::put('/versand', [MailCommunicationController::class, 'updateRoutes'])->name('versand.update');
                    Route::put('/dokumente/briefpapier', [LetterheadController::class, 'update'])->name('briefpapier.update');
                    Route::post('/dokumente', [DocumentTemplateController::class, 'store'])->name('dokument.store');
                    Route::put('/dokumente/{key}/angaben', [DocumentTemplateController::class, 'describe'])->where('key', '[a-z0-9-]+')->name('dokument.angaben');
                    Route::delete('/dokumente/{key}', [DocumentTemplateController::class, 'destroy'])->where('key', '[a-z0-9-]+')->name('dokument.destroy');
                    Route::delete('/dokumente/{key}/fassungen/{version}', [DocumentTemplateController::class, 'destroyVersion'])->where('key', '[a-z0-9-]+')->whereUuid('version')->name('dokument.fassung.destroy');
                    Route::put('/dokumente/{key}', [DocumentTemplateController::class, 'update'])->where('key', '[a-z0-9-]+')->name('dokument.update');
                });
                // Texte ohne Wirkung auf Konten und Empfänger (#590)
                Route::middleware(['two-factor.fresh:extended', 'throttle:30,1,mail-change'])->group(function (): void {
                    Route::put('/signatur', [MailCommunicationController::class, 'updateSignature'])->name('signatur.update');
                    Route::put('/vorlagen/{key}/{variant}', [MailCommunicationController::class, 'updateTemplate'])
                        ->where(['key' => '[a-z0-9-]+', 'variant' => '[a-z_]+'])->name('vorlage.update');
                });
            });
            Route::get('/protokoll', [MailCommunicationController::class, 'protocol'])->middleware('can:system.read')->name('protokoll');
        });
        // frühere Adressen (vor #315)
        Route::redirect('/einstellungen/zweiter-faktor', '/admin/mail/zweiter-faktor')->name('einstellungen.step-up');
        // E-Mail-Versand (#107, #108): Endpunkte (JSON) von eduksx/core unter dem Pfad von registry, alles mit
        // settings.write; Änderungen und Testmail mit frischem zweiten Faktor und Grenzen je Konto (Auflage 280).
        // Domainprüfung, SMTP-Server, Sicherheitsprotokoll und queue:restart in MailConnectionAudit (Auflagen 282–284).
        Route::middleware('can:settings.write')->prefix('einstellungen/e-mail-verbindungen')->name('mail.')->group(function (): void {
            Route::get('/', [MailConnectionController::class, 'index'])->name('index');
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::middleware(['throttle:30,1,mail-change', MailConnectionAudit::class])->group(function (): void {
                    Route::post('/', [MailConnectionController::class, 'store'])->name('store');
                    Route::put('/{connection}', [MailConnectionController::class, 'update'])->whereUuid('connection')->name('update');
                    Route::delete('/{connection}', [MailConnectionController::class, 'destroy'])->whereUuid('connection')->name('destroy');
                    Route::post('/{connection}/default', [MailConnectionController::class, 'makeDefault'])->whereUuid('connection')->name('default');
                    Route::post('/{connection}/active', [MailConnectionController::class, 'activate'])->whereUuid('connection')->name('active');
                    // «Mit Microsoft anmelden» (#1071): Start, Trennen und Rücksprung, alle mit frischem zweitem Faktor
                    Route::post('/{connection}/microsoft', [MailConnectionController::class, 'microsoft'])->whereUuid('connection')->name('microsoft');
                    Route::delete('/{connection}/microsoft', [MailConnectionController::class, 'microsoftDisconnect'])->whereUuid('connection')->name('microsoft.disconnect');
                    Route::get('/microsoft/rueckkehr', [MailCommunicationController::class, 'microsoftCallback'])->name('microsoft.callback');
                });
                Route::post('/{connection}/test', [MailConnectionController::class, 'test'])->middleware(['throttle:5,1,mail-test', MailConnectionAudit::class])->whereUuid('connection')->name('test');
            });
        });
        Route::get('/system', [SystemController::class, 'show'])->middleware('can:system.read')->name('system');
        Route::post('/system/auftraege-wiederholen', [SystemController::class, 'retryFailedJobs'])->middleware(['can:system.write', 'throttle:10,1'])->name('system.retry');
        Route::get('/entwickler', DeveloperController::class)->middleware('can:developer.read')->name('entwickler');
        // Umgebungsvariablen (#311): Geheimnisse verborgen, frischer zweiter Faktor, no-store und verschlüsselter Verlauf (1164)
        Route::get('/entwickler/umgebung', EnvironmentController::class)->middleware(['can:developer.read', 'two-factor.fresh', TransitionHeaders::class, EncryptHistoryMiddleware::class])->name('entwickler.umgebung');
        // Bestätigen und ablehnen: Schulleitung oder Administration (Entscheid S4, Recht roles.confirm)
        Route::middleware('can:roles.confirm')->prefix('rollenantraege')->name('rollenantraege.')->group(function (): void {
            Route::get('/', [UserController::class, 'requests'])->name('index');
            Route::middleware('two-factor.fresh')->group(function (): void {
                Route::post('/{roleRequest}/bestaetigen', [UserController::class, 'approve'])->name('approve');
                Route::post('/{roleRequest}/ablehnen', [UserController::class, 'reject'])->name('reject');
                // Geschützte Angaben in den Listen einer Schulgemeinde: zweite Person (#1031, Auflage 2727)
                Route::middleware(EnsureFeatureEnabled::class.':'.Features::DELIVERY_LISTS_PROTECTED)->whereUuid('grant')->group(function (): void {
                    Route::post('/freigabe/{grant}/bestaetigen', [DeliveryReviewController::class, 'approve'])->name('freigabe.approve');
                    Route::post('/freigabe/{grant}/ablehnen', [DeliveryReviewController::class, 'reject'])->name('freigabe.reject');
                });
                // Löschung eines geschützten Kontos: zweite Person (#436, Auflage 1340)
                Route::post('/loeschung/{user}/bestaetigen', [UserController::class, 'confirmDeletion'])->name('deletion.confirm');
                Route::post('/loeschung/{user}/ablehnen', [UserController::class, 'rejectDeletion'])->name('deletion.reject');
            });
        });
    });
});

/*
| Zugang der Primar-Klassenlehrperson ohne Konto (U2, Konzept §3): Link mit Token im URL-Fragment, Einmalcode per E-Mail,
| nur die eigene Klasse. Kopfzeilen no-store, noindex, no-referrer.
*/
// Inertia-History verschlüsselt (#201, Auflage 648): Bild bzw. Name der Unterschrift vor Ort und Personalien nicht im
// Klartext in der Browser-Historie; beim Abmelden geleert (TransitionSession::end).
Route::middleware([TransitionHeaders::class, EncryptHistoryMiddleware::class])->prefix('uebertritt')->group(function (): void {
    Route::get('/', [AccessController::class, 'start'])->name('uebertritt.start');
    Route::post('/einladung', [AccessController::class, 'invitation'])->name('uebertritt.invitation');
    Route::get('/code', [AccessController::class, 'code'])->name('uebertritt.code');
    Route::post('/code/senden', [AccessController::class, 'sendCode'])->name('uebertritt.code.send');
    Route::post('/code', [AccessController::class, 'verify'])->name('uebertritt.code.verify');
    Route::post('/abmelden', [AccessController::class, 'logout'])->name('uebertritt.logout');
    // Auskunft zum eigenen Konto über EduKSX-Ident (#510 Paket 6g), auch ohne Zugang zu einer Klasse; sonst 404
    Route::get('/meine-angaben', [TeacherAccountController::class, 'show'])->middleware('throttle:20,1')->name('uebertritt.account');

    Route::middleware(EnsureTransitionAccess::class)->group(function (): void {
        // Startseite mit der Checkliste der eigenen Klasse und Stand der Unterschriften (#673)
        Route::get('/uebersicht', [ClassController::class, 'index'])->name('uebertritt.class');
        Route::get('/unterschriften', [ClassController::class, 'signatures'])->name('uebertritt.signatures');
        // Blätter zum Unterschreiben der ganzen Klasse (#723)
        Route::get('/unterschriften/blaetter.pdf', [ClassController::class, 'signatureSheets'])->middleware('throttle:10,1')->name('uebertritt.signatures.sheets');
        // frühere Adresse der Klassenliste, z. B. in Lesezeichen
        Route::redirect('/klasse', '/uebertritt/uebersicht');
        // Überblick (#564): nur die eigene Klasse
        Route::get('/statistik', [UebertrittOverviewController::class, 'statistics'])->name('uebertritt.statistics');
        Route::get('/ablauf', [UebertrittOverviewController::class, 'workflow'])->name('uebertritt.workflow');
        Route::get('/terminplan', [UebertrittOverviewController::class, 'schedule'])->name('uebertritt.schedule');
        Route::post('/klasse/wechseln', [TeacherAccountController::class, 'choose'])->name('uebertritt.class.choose');
        Route::post('/klasse/abschliessen', [ClassController::class, 'submit'])->name('uebertritt.class.submit');
        // Gespräche planen (#198, Z3): Termin des Zuteilungsgesprächs je Kind der eigenen Klasse, kein Versand an Eltern
        // Provisorische Zuteilung der Klasse (#288, Paket L2)
        Route::get('/zuteilung', [ProvisionalPlacementController::class, 'index'])->name('uebertritt.placements');
        Route::put('/zuteilung/{student}', [ProvisionalPlacementController::class, 'update'])->whereUuid('student')->middleware('throttle:120,1')->name('uebertritt.placements.update');
        Route::get('/gespraeche', [AppointmentController::class, 'index'])->name('uebertritt.appointments');
        // Kalenderabo der Klassenlehrperson (#677); der Abruf steht in routes/webhooks.php
        Route::middleware(['no-demo', 'throttle:20,1,calendar-subscription'])->group(function (): void {
            Route::post('/terminplan/abo', [TeacherSubscriptionController::class, 'store'])->name('uebertritt.schedule.subscribe');
            Route::delete('/terminplan/abo', [TeacherSubscriptionController::class, 'destroy'])->name('uebertritt.schedule.unsubscribe');
        });
        Route::get('/gespraeche/{student}/personen', [AppointmentController::class, 'guardians'])->whereUuid('student')->middleware('throttle:120,1')->name('uebertritt.appointments.guardians');
        Route::put('/gespraeche/{student}', [AppointmentController::class, 'update'])->name('uebertritt.appointments.update');
        Route::delete('/gespraeche/{student}', [AppointmentController::class, 'destroy'])->name('uebertritt.appointments.destroy');
        // Terminbestätigung mit ICS an alle Eltern der Klasse (#292 L6, Auflagen 1130, 1131)
        Route::post('/gespraeche-bestaetigen', [AppointmentController::class, 'confirm'])->middleware([EnsureParentAccessEnabled::class, 'throttle:5,1'])->name('uebertritt.appointments.confirm');
        // Zeitfenster für Eltern (#227 E4): nur mit eingeschaltetem Elternzugang (sonst 404), nur eigene Klasse
        Route::get('/terminfenster', [SlotController::class, 'index'])->middleware(EnsureParentAccessEnabled::class)->name('uebertritt.slots');
        // Kalender-Abo der KLP (#290, Auflage 1142): nur belegte Zeiten, nichts gespeichert
        Route::middleware([EnsureParentAccessEnabled::class, 'throttle:20,1'])->prefix('terminfenster/kalender')->group(function (): void {
            Route::put('/', [CalendarFeedController::class, 'update'])->name('uebertritt.calendar-feed.update');
            Route::delete('/', [CalendarFeedController::class, 'destroy'])->name('uebertritt.calendar-feed.destroy');
            Route::get('/belegt', [CalendarFeedController::class, 'show'])->name('uebertritt.calendar-feed.show');
        });
        Route::middleware([EnsureParentAccessEnabled::class, 'throttle:60,1'])->prefix('gespraeche/fenster')->group(function (): void {
            Route::post('/', [SlotController::class, 'store'])->name('uebertritt.slots.store');
            Route::post('/freigeben', [SlotController::class, 'release'])->name('uebertritt.slots.release');
            // ganze Serie: nur ihre freien Fenster (#680)
            Route::put('/serie/{series}', [SlotController::class, 'moveSeries'])->whereUuid('series')->name('uebertritt.slots.series.update');
            Route::delete('/serie/{series}', [SlotController::class, 'destroySeries'])->whereUuid('series')->name('uebertritt.slots.series.destroy');
            Route::put('/{slot}', [SlotController::class, 'update'])->whereUuid('slot')->name('uebertritt.slots.update');
            Route::delete('/{slot}', [SlotController::class, 'destroy'])->whereUuid('slot')->name('uebertritt.slots.destroy');
        });
        // Termin des Zweitgesprächs durch die KLP (#215, U51): nur Datum, Zeit, Ort; Mitteilung an die Sek-LP gedrosselt
        Route::put('/kinder/{student}/gespraech/termin', [SecondTalkAppointmentController::class, 'update'])->middleware('throttle:10,1')->name('uebertritt.student.second-talk');
        // Einladungsbrief an die Eltern als PDF, nie gespeichert (Auflage 724)
        Route::get('/kinder/{student}/gespraech/termin/einladung.pdf', [SecondTalkAppointmentController::class, 'invitation'])->middleware('throttle:30,1')->name('uebertritt.student.second-talk.invitation');
        // Anfrage für ein Zweitgespräch mit Nachricht (#229)
        Route::post('/kinder/{student}/gespraech/anfrage', [UebertrittSecondTalkRequestController::class, 'store'])->middleware('throttle:10,1')->name('uebertritt.student.second-talk-request');
        // Datum des Standortgesprächs per E-Mail (#744, U103)
        Route::post('/kinder/{student}/standortgespraech/mail', TalkDateMailController::class)->middleware('throttle:10,1')->name('uebertritt.student.talk-date-mail');
        Route::get('/kinder/{student}', [StudentController::class, 'show'])->name('uebertritt.student');
        Route::put('/kinder/{student}', [StudentController::class, 'update'])->name('uebertritt.student.update');
        // fehlende AHV-Nummer nachtragen (RS11): eigener Endpunkt, die Antwort enthält den Wert nie
        Route::put('/kinder/{student}/ahv-nummer', [StudentController::class, 'recordSocialSecurityNumber'])->middleware('throttle:20,1')->name('uebertritt.student.ssn');
        // erfasste AHV-Nummer kontrollieren (#1081, AH4): anzeigen mit Eintrag im Protokoll, Abweichung melden
        Route::post('/kinder/{student}/ahv-nummer/anzeigen', [StudentController::class, 'showSocialSecurityNumber'])->middleware('throttle:60,1')->name('uebertritt.student.ssn.show');
        Route::post('/kinder/{student}/ahv-nummer/abweichung', [StudentController::class, 'reportSocialSecurityNumber'])->middleware('throttle:20,1')->name('uebertritt.student.ssn.report');
        Route::post('/kinder/{student}/abschliessen', [StudentController::class, 'submit'])->name('uebertritt.student.submit');
        Route::get('/kinder/{student}/formular.pdf', [StudentController::class, 'pdf'])->middleware('throttle:60,1')->name('uebertritt.student.pdf');
        Route::get('/kinder/{student}/entscheid-{decision}.pdf', [StudentController::class, 'placementDecisionPdf'])->whereIn('decision', DocumentPath::DECISIONS)->middleware('throttle:60,1')->name('uebertritt.student.placement-decision-pdf');
        Route::get('/kinder/{student}/personaldaten.pdf', [StudentController::class, 'personalDataPdf'])->middleware('throttle:60,1')->name('uebertritt.student.personal-data-pdf');
        // Einwilligung zu weiteren Angaben (#1081, UT13): Blätter drucken, Antwort erfassen
        Route::put('/kinder/{student}/eltern/{position}/einwilligung', [TransitionHandoverConsentController::class, 'update'])->whereIn('position', ['1', '2'])->middleware('throttle:30,1')->name('uebertritt.student.handover-consent');
        Route::get('/kinder/{student}/einwilligung.pdf', [TransitionHandoverConsentController::class, 'sheet'])->middleware('throttle:60,1')->name('uebertritt.student.handover-sheet');
        Route::get('/kinder/{student}/weitere-angaben.pdf', [TransitionHandoverConsentController::class, 'content'])->middleware('throttle:60,1')->name('uebertritt.student.handover-content');
        // Versand zur digitalen Unterschrift nach dem Abschluss (#16, Entscheid E2)
        Route::post('/kinder/{student}/unterschrift', [TransitionSignatureController::class, 'store'])->middleware([EnsureFeatureEnabled::class.':'.Features::DEEPSIGN, 'throttle:10,1'])->name('uebertritt.student.signature');
        // Unterschrift vor Ort (#201, Z4, U44): nach dem Abschluss, Bild oder eingetippter Name je Person und Dokument
        Route::post('/kinder/{student}/unterschrift-vor-ort', [OnsiteSignatureController::class, 'store'])->middleware([EnsureFeatureEnabled::class.':'.Features::ONSITE_SIGNATURE, 'throttle:30,1'])->name('uebertritt.student.onsite');
        Route::get('/kinder/{student}/unterschrift-vor-ort/code', [OnsiteSignatureController::class, 'code'])->middleware(EnsureFeatureEnabled::class.':'.Features::ONSITE_SIGNATURE)->name('uebertritt.student.onsite.code');
        // Zuteilungswünsche der Eltern im Gespräch (#204, Z9): nur Kinder der eigenen Klasse
        Route::post('/kinder/{student}/wuensche', [TransitionWishController::class, 'store'])->middleware('throttle:60,1')->name('uebertritt.student.wishes.store');
        Route::delete('/kinder/{student}/wuensche/{wish}', [TransitionWishController::class, 'destroy'])->whereUuid('wish')->middleware('throttle:60,1')->name('uebertritt.student.wishes.destroy');
        // PDF ZE1/ZE2 auf Wunsch der Eltern per E-Mail mit Passwort (#205, Z6): nur mit REGISTRY_PARENT_DECISION_MAIL, sonst 404
        Route::post('/kinder/{student}/eltern-mail/{document}', [ParentMailController::class, 'store'])->whereIn('document', DocumentPath::DECISIONS)->middleware('throttle:30,1')->name('uebertritt.student.parent-mail.store');
        Route::delete('/kinder/{student}/eltern-mail/{document}', [ParentMailController::class, 'destroy'])->whereIn('document', DocumentPath::DECISIONS)->middleware('throttle:30,1')->name('uebertritt.student.parent-mail.destroy');
        Route::post('/kinder/{student}/eltern-mail/{document}/senden', [ParentMailController::class, 'send'])->whereIn('document', DocumentPath::DECISIONS)->middleware('throttle:10,1')->name('uebertritt.student.parent-mail.send');
        Route::get('/kinder/{student}/rueckseite', [SpecialNeedsController::class, 'show'])->name('uebertritt.special-needs');
        Route::put('/kinder/{student}/rueckseite', [SpecialNeedsController::class, 'update'])->name('uebertritt.special-needs.update');
        // Beilage ohne Konto (#1044): nur Selbsterfasstes löschen, Code der Schulverwaltung
        Route::delete('/kinder/{student}/rueckseite', [SpecialNeedsController::class, 'destroy'])->name('uebertritt.special-needs.destroy');
        Route::get('/kinder/{student}/rueckseite/code', [SpecialNeedsController::class, 'code'])->name('uebertritt.special-needs.code');
        Route::post('/kinder/{student}/rueckseite/code', [SpecialNeedsController::class, 'confirmCode'])->middleware('throttle:10,1')->name('uebertritt.special-needs.code.confirm');
        Route::get('/kinder/{student}/rueckseite.pdf', [SpecialNeedsController::class, 'pdf'])->middleware('throttle:60,1')->name('uebertritt.special-needs.pdf');
        // Vorschau einer Mail vor dem Versand (#837)
        Route::post('/vorschau/mail/{key}/{variant?}', [MailPreviewController::class, 'teacher'])->where(['key' => '[a-z0-9-]+', 'variant' => '[a-z_]+'])->middleware('throttle:120,1')->name('uebertritt.mail-preview');
        // Elternzugang der eigenen Klasse (#224 E1): nur mit eingeschaltetem Elternzugang, sonst 404 (Auflage 730)
        Route::middleware(EnsureParentAccessEnabled::class)->prefix('eltern')->group(function (): void {
            Route::get('/', [TransitionParentAccessController::class, 'index'])->name('uebertritt.parents');
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('/{guardian}/bestaetigung', [TransitionParentAccessController::class, 'confirm'])->whereUuid('guardian')->name('uebertritt.parents.confirm');
                Route::post('/{guardian}/zugang', [TransitionParentAccessController::class, 'send'])->whereUuid('guardian')->name('uebertritt.parents.send');
                Route::post('/{guardian}/brief', [TransitionParentAccessController::class, 'letter'])->whereUuid('guardian')->name('uebertritt.parents.letter');
                Route::get('/{guardian}/brief/vorschau.pdf', [TransitionParentAccessController::class, 'letterPreview'])->whereUuid('guardian')->name('uebertritt.parents.letter-preview');
                Route::get('/briefe/vorschau.pdf', [TransitionParentAccessController::class, 'lettersPreview'])->name('uebertritt.parents.letters-preview');
                Route::post('/{guardian}/widerruf', [TransitionParentAccessController::class, 'revoke'])->whereUuid('guardian')->name('uebertritt.parents.revoke');
                Route::post('/{guardian}/widerruf-aufheben', [TransitionParentAccessController::class, 'restore'])->whereUuid('guardian')->name('uebertritt.parents.restore');
                Route::post('/{guardian}/anmeldung', [TransitionParentAccessController::class, 'loginMode'])->whereUuid('guardian')->name('uebertritt.parents.login-mode');
                Route::post('/{guardian}/kein-zugang', [TransitionParentAccessController::class, 'noAccess'])->whereUuid('guardian')->name('uebertritt.parents.no-access');
                // ohne Brief gesendet, gilt erst nach der Bestätigung (#1046)
                Route::post('/eingaben/{pending}/bestaetigen', [TransitionParentAccessController::class, 'confirmSubmission'])->whereUuid('pending')->name('uebertritt.parents.confirm-submission');
                Route::post('/eingaben/{pending}/verwerfen', [TransitionParentAccessController::class, 'discardSubmission'])->whereUuid('pending')->name('uebertritt.parents.discard-submission');
                // Bestätigung bei der ganzen Klasse anfordern (#682)
                Route::post('/bestaetigungen', [TransitionParentAccessController::class, 'confirmAll'])->middleware('throttle:5,1')->name('uebertritt.parents.confirm-all');
                // Einladungen zum Gespräch (#226 E3): je Kind, ganze Klasse, Sammelbrief der Klasse
                Route::post('/kinder/{student}/einladen', [TransitionParentAccessController::class, 'invite'])->whereUuid('student')->name('uebertritt.parents.invite');
                Route::post('/einladen', [TransitionParentAccessController::class, 'inviteAll'])->middleware('throttle:5,1')->name('uebertritt.parents.invite-all');
                Route::post('/briefe', [TransitionParentAccessController::class, 'letters'])->middleware('throttle:10,1')->name('uebertritt.parents.letters');
                // Text der Einladung und Freigabe der provisorischen Zuteilung (#291 L5, #294 L8)
                Route::put('/text', [ParentInfoController::class, 'update'])->name('uebertritt.parents.text');
                Route::put('/freigabe', [ParentInfoController::class, 'release'])->name('uebertritt.parents.release');
            });
        });
        Route::get('/vorlagen/{template}', TemplateController::class)->name('uebertritt.vorlagen');
        // Ausführlicher Leitfaden nur angemeldet (#152); Kontakt aus den Einstellungen, nie fest im Code
        Route::get('/leitfaden', [UebertrittOverviewController::class, 'guide'])->name('uebertritt.leitfaden');
    });
});

/*
| Elternzugang ohne Konto (#224 E1, Entscheid U55, Auflagen 730–737): Link aus der Mail (Token im URL-Fragment, per POST)
| und Papiercode. Alles nur mit eingeschaltetem Elternzugang (sonst 404), ohne Zwischenspeicher und Referrer, Browser-
| Historie verschlüsselt. Eigene Grenze «parent-access» je IP und für die ganze Instanz. Seiten mit Sitzung tragen keine
| Kind-ID in der Adresse (Kind und Zugang aus ParentSession).
*/
Route::middleware([EnsureParentAccessEnabled::class, TransitionHeaders::class, ParentContentSecurityPolicy::class, EncryptHistoryMiddleware::class])->prefix('eltern')->group(function (): void {
    Route::get('/', [ParentLoginController::class, 'start'])->name('eltern.start');
    Route::post('/', [ParentLoginController::class, 'link'])->middleware('throttle:parent-access')->name('eltern.link');
    Route::get('/adresse', [ParentLoginController::class, 'address'])->name('eltern.address');
    Route::post('/adresse', [ParentLoginController::class, 'confirmAddress'])->middleware('throttle:parent-access')->name('eltern.address.confirm');
    Route::get('/code', [ParentLoginController::class, 'code'])->name('eltern.code');
    Route::post('/code', [ParentLoginController::class, 'verify'])->middleware('throttle:parent-access')->name('eltern.code.verify');
    // ohne Brief (#745): 404, solange der Systemschalter aus ist
    Route::post('/code/anfordern', [ParentLoginController::class, 'requestCode'])->middleware('throttle:parent-access')->name('eltern.code.request');
    Route::get('/einmalcode', [ParentLoginController::class, 'oneTimeCode'])->name('eltern.one-time-code');
    Route::post('/einmalcode', [ParentLoginController::class, 'redeem'])->middleware('throttle:parent-access')->name('eltern.one-time-code.redeem');
    Route::post('/abmelden', [ParentLoginController::class, 'logout'])->name('eltern.logout');
    Route::get('/abgemeldet', [ParentLoginController::class, 'signedOut'])->name('eltern.signed-out');
    // Datenschutz in Kürze in den Sprachen des Elternzugangs (#891): ohne Anmeldung, ohne Personendaten; verbindlich ist /datenschutz
    Route::get('/datenschutz', fn () => Inertia::render('eltern/datenschutz', ParentPortal::privacy()))->name('eltern.privacy');
    // Eingeladene zweite Person (#846): Link und Code, ohne Sitzung des Elternzugangs; 404, solange der Systemschalter aus ist
    Route::controller(ParentPersonInvitationController::class)->group(function (): void {
        Route::get('/einladung', 'show')->name('eltern.invitation');
        Route::post('/einladung', 'verify')->middleware('throttle:parent-access')->name('eltern.invitation.verify');
        Route::get('/einladung/angaben', 'form')->name('eltern.invitation.form');
        Route::post('/einladung/angaben', 'submit')->middleware('throttle:parent-access')->name('eltern.invitation.submit');
    });

    Route::middleware(EnsureParentSession::class)->group(function (): void {
        Route::get('/uebersicht', [ParentOverviewController::class, 'show'])->name('eltern.overview');
        // Klassenzuteilung (#739): im Fenster die einzige Seite (EnsureParentSession)
        Route::get('/klasse', ParentClassController::class)->name('eltern.class');
        // Angaben (#225 E2): bestätigen, Korrektur melden, zweite Person melden; Meldungen prüft das Sekretariat
        Route::get('/angaben', [ParentDetailsController::class, 'show'])->name('eltern.details');
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('/angaben/bestaetigen', [ParentDetailsController::class, 'confirm'])->name('eltern.details.confirm');
            Route::post('/angaben/korrektur', [ParentDetailsController::class, 'report'])->name('eltern.details.report');
            Route::post('/angaben/adresse', [ParentDetailsController::class, 'adoptAddress'])->name('eltern.details.address');
            Route::put('/angaben/freigabe', [ParentDetailsController::class, 'share'])->name('eltern.details.share');
            Route::put('/angaben/bildverwendung', [ParentDetailsController::class, 'images'])->name('eltern.details.images');
            Route::post('/angaben/zweite-person', [ParentDetailsController::class, 'second'])->name('eltern.details.second');
        });
        // Zweite Person einladen (#846): 404, solange der Systemschalter aus ist
        Route::middleware('throttle:10,1')->controller(ParentPersonInvitationController::class)->group(function (): void {
            Route::post('/angaben/einladung', 'store')->name('eltern.details.invitation');
            Route::post('/angaben/einladung/code', 'mailCode')->name('eltern.details.invitation.code');
            Route::delete('/angaben/einladung', 'destroy')->name('eltern.details.invitation.destroy');
        });
        Route::post('/vorschau/mail/{key}', [MailPreviewController::class, 'parent'])->where('key', '[a-z0-9-]+')->middleware('throttle:30,1')->name('eltern.mail-preview');
        // Gesprächstermin (#227 E4): freie Fenster der eigenen Klasse buchen, umbuchen, absagen (bis 48 h vorher)
        Route::get('/termin', [ParentBookingController::class, 'show'])->name('eltern.booking');
        Route::get('/termin/kalender', [ParentBookingController::class, 'calendar'])->middleware('throttle:20,1')->name('eltern.booking.calendar');
        Route::middleware('throttle:20,1')->group(function (): void {
            Route::post('/termin', [ParentBookingController::class, 'store'])->name('eltern.booking.store');
            Route::delete('/termin', [ParentBookingController::class, 'destroy'])->name('eltern.booking.destroy');
            // Verzicht auf einen Termin (#294 L8, Auflage 1132)
            Route::post('/termin/verzicht', [ParentBookingController::class, 'waive'])->name('eltern.booking.waive');
            Route::delete('/termin/verzicht', [ParentBookingController::class, 'withdrawWaiver'])->name('eltern.booking.waive.withdraw');
        });
        // Vorinformation (#228 E5): «einverstanden» bzw. «im Gespräch besprechen», änderbar bis zum Gespräch
        Route::get('/rueckmeldung', [ParentResponseController::class, 'show'])->name('eltern.response');
        Route::put('/rueckmeldung', [ParentResponseController::class, 'update'])->middleware('throttle:20,1')->name('eltern.response.update');
        // Einteilungsgesuch (#746): nur mit dem Systemschalter, bis zur Frist im Terminplan
        Route::get('/gesuch', [ParentWishController::class, 'show'])->name('eltern.wishes');
        Route::middleware('throttle:20,1')->group(function (): void {
            Route::post('/gesuch', [ParentWishController::class, 'store'])->name('eltern.wishes.store');
            Route::delete('/gesuch/{wish}', [ParentWishController::class, 'destroy'])->whereUuid('wish')->name('eltern.wishes.destroy');
        });
    });
});

// Unbekannte Adresse (#308): innerhalb der web-Gruppe, damit die Seite «Seite nicht gefunden» Sitzung, Anmeldestand
// und Fusszeile hat (NotFoundPage). Alle Methoden ohne CSRF-Prüfung (die Route tut nichts): eine unbekannte Adresse
// gibt 404 statt 405/419, ebenso eine bekannte Adresse mit falscher Methode (z. B. GET /abmelden, vorher 405).
// Ausgenommen und weiter schlichte 404 ohne Sitzung: /api/* (application/problem+json), Pfade mit Dateiendung und
// Punkt-Pfade (/wp-login.php, /.env, fehlende /build/…): so legen Scanner keine Sitzungen an.
Route::any('{fallbackPlaceholder}', fn () => abort(404))
    ->where('fallbackPlaceholder', '(?!api(/|$))(?!(.*/)?\\.)(?!.*\\.[A-Za-z0-9]{1,8}$).*')
    ->fallback()
    ->withoutMiddleware(PreventRequestForgery::class);
