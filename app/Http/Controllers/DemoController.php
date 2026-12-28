<?php

namespace App\Http\Controllers;

use App\Auth\TwoFactor;
use App\Demo\DemoBusyException;
use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Demo\DemoSandbox;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Support\HomeRoute;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Parents\Access\ParentSession;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Demo-Modus (#162, KONZEPT-ADMIN AD25, AD26): Einstieg ohne Angaben (Demo-Code nur, wenn gesetzt) in eine eigene
 * Spielwiese (#240), Demo-Postfach der Spielwiese, Beispieldateien, simulierte Unterschrift (Deepsign «fake») und
 * Formular «Ich habe Interesse». Die Middleware EnsureDemoMode sperrt alles mit 404, wenn der Demo-Modus aus ist.
 */
final class DemoController extends Controller
{
    /** Beispieldateien (erfunden) für den Import: Name → Datei unter resources/demo. */
    public const SAMPLE_FILES = [
        'demo-primarschule-ahorn.csv' => 'demo-primarschule-ahorn.csv',
        'demo-primarschule-linde.csv' => 'demo-primarschule-linde.csv',
    ];

    public function show(Request $request): Response
    {
        return Inertia::render('demo/start', [
            'entered' => DemoMode::entered($request),
            'codeRequired' => DemoMode::codeRequired(),
            'ready' => DemoSandbox::templateReady(),
            'samples' => array_keys(self::SAMPLE_FILES),
        ]);
    }

    /** Hinweis während des Zurücksetzens bzw. ohne Vorlage. */
    public const BUSY_MESSAGE = 'Die Demo wird gerade vorbereitet. Bitte versuchen Sie es in einer Minute nochmals.';

    /**
     * Demo starten (#240): Kopie der Vorlage als eigene Spielwiese, Kennung nur in der Sitzung (Auflage 820), Anmeldung
     * direkt als «Test Alle Rollen» dieser Spielwiese. Keine Angaben, keine Meldung, kein Konto.
     */
    public function enter(Request $request): RedirectResponse
    {
        if (DemoMode::codeRequired()) {
            $data = $request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'Demo-Code']);
            if (! DemoMode::codeMatches((string) $data['code'])) {
                throw ValidationException::withMessages(['code' => 'Der Demo-Code stimmt nicht.']);
            }
        }
        if (! DemoSandbox::templateReady() || DemoSandbox::resetting()) {
            throw ValidationException::withMessages(['demo' => self::BUSY_MESSAGE]);
        }

        // Neustart: bisherige Spielwiese dieser Sitzung gleich löschen
        $previous = DemoSandbox::fromSession($request);
        if ($previous !== null) {
            DemoSandbox::delete($previous);
        }
        try {
            // unter der Sperre (Obergrenze ohne Wettlauf); danach hält die Anfrage die Sperre geteilt
            $id = DemoSandbox::create();
        } catch (DemoBusyException) {
            throw ValidationException::withMessages(['demo' => self::BUSY_MESSAGE]);
        }
        if ($id === null) {
            throw ValidationException::withMessages(['demo' => 'Die Demo ist im Moment ausgelastet. Bitte versuchen Sie es später nochmals.']);
        }
        DemoSandbox::activate($id);
        $visitor = User::query()->where('email', DemoMode::VISITOR_EMAIL)->first();
        if (! $visitor instanceof User || ! DemoMode::isVisitorAccount($visitor)) {
            DemoSandbox::delete($id);

            throw ValidationException::withMessages(['demo' => self::BUSY_MESSAGE]);
        }

        // auch eine offene Sicht der Eltern endet mit der bisherigen Spielwiese (Auflage 2173)
        $request->session()->forget(['url.intended', TestMode::SESSION_PARENT, ParentSession::KEY, ParentSession::PENDING, ParentSession::CHALLENGE]);
        Auth::guard('web')->login($visitor);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        // Anmeldung gilt als bestätigt, aber nicht als frisch: heikle Aktionen verlangen den Code aus dem Banner
        $stale = TwoFactor::staleAt();
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, $stale);
        $request->session()->put(DemoSandbox::SESSION_KEY, $id);
        $request->session()->put(TestMode::SESSION_TESTER, $visitor->id);
        SecurityLog::record('demo.entered', Organization::id(), [], null, new Actor('user', $visitor->id));

        // Geführter Rundgang (#271): direkt mit Schritt 1 beginnen
        if ($request->boolean('rundgang')) {
            return app(DemoTourController::class)->go($request, 0);
        }

        return redirect(HomeRoute::for($visitor))->with('status', 'Willkommen in der Demo. Sie arbeiten als «'.$visitor->name.'»; über das Banner wechseln Sie die Rolle.');
    }

    /** Formular «Ich habe Interesse» (#240); ohne Empfänger in der Server-Umgebung gibt es das Formular nicht. */
    public function interest(): Response
    {
        $this->ensureInterest();

        return Inertia::render('demo/interesse', ['sent' => false, 'messageMax' => DemoMode::INTEREST_MESSAGE_MAX, 'contact' => DemoMode::contact()]);
    }

    /**
     * Interesse senden: genau eine Mail an REGISTRY_DEMO_NOTIFY_TO, sonst nichts gespeichert (Auflagen 832–835). Fehler
     * ohne die Eingaben in die Sitzung (kein «old input»); das Formular behält die Werte im Browser. Ausgefülltes
     * Lockfeld «homepage»: wie gesendet, aber ohne Mail.
     */
    public function sendInterest(Request $request): RedirectResponse
    {
        $this->ensureInterest();
        $validator = Validator::make($request->only(['school', 'name', 'role', 'email', 'phone', 'message', 'homepage']), [
            'school' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:'.DemoMode::INTEREST_MESSAGE_MAX],
            'homepage' => ['nullable', 'string', 'max:200'],
        ], [], [
            'school' => 'Schule', 'name' => 'Name', 'role' => 'Funktion', 'email' => 'E-Mail', 'phone' => 'Telefon', 'message' => 'Nachricht',
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $data = $validator->validated();
        if (trim((string) ($data['homepage'] ?? '')) === '') {
            $sent = DemoMode::sendInterest([
                'school' => (string) $data['school'],
                'name' => (string) $data['name'],
                'role' => (string) $data['role'],
                'email' => (string) $data['email'],
                'phone' => (string) ($data['phone'] ?? ''),
                'message' => (string) ($data['message'] ?? ''),
            ]);
            if (! $sent) {
                return back()->withErrors(['interest' => 'Die Nachricht liess sich nicht senden. Bitte versuchen Sie es später nochmals.']);
            }
        }

        return redirect('/demo/interesse/gesendet');
    }

    public function interestSent(): Response
    {
        $this->ensureInterest();

        return Inertia::render('demo/interesse', ['sent' => true, 'messageMax' => DemoMode::INTEREST_MESSAGE_MAX, 'contact' => DemoMode::contact()]);
    }

    public function mailbox(Request $request): Response
    {
        $this->ensureEntered($request);

        return Inertia::render('demo/postfach', [
            'mails' => DemoMailbox::all(),
            'signatures' => $this->openSignatures(),
            'samples' => array_keys(self::SAMPLE_FILES),
        ]);
    }

    public function mail(Request $request, string $mail): Response
    {
        $this->ensureEntered($request);
        $found = DemoMailbox::find($mail);
        if ($found === null) {
            abort(404);
        }
        $attachments = array_map(fn (array $a): array => [
            'index' => $a['index'],
            'name' => $a['name'],
            'size' => $a['size'],
            'available' => $a['content'] !== null,
        ], $found['attachments']);

        return Inertia::render('demo/mail', [
            'mail' => [...$found, 'attachments' => $attachments],
            // Links der Vorschau nur auf die Demo selbst klickbar (Auflage 823)
            'origin' => rtrim(url('/'), '/'),
        ]);
    }

    public function attachment(Request $request, string $mail, int $index): HttpResponse
    {
        $this->ensureEntered($request);
        $found = DemoMailbox::find($mail);
        $part = null;
        foreach (is_array($found['attachments'] ?? null) ? $found['attachments'] : [] as $candidate) {
            if (is_array($candidate) && ($candidate['index'] ?? null) === $index) {
                $part = $candidate;
            }
        }
        if (! is_array($part) || ! is_string($part['content'] ?? null)) {
            abort(404);
        }

        $name = (string) $part['name'];
        $fallback = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($name));

        return response((string) base64_decode($part['content'], true), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, str_replace(["\r", "\n", '/', '\\'], '_', $name), $fallback !== '' ? $fallback : 'anhang'),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sample(string $file): HttpResponse
    {
        $path = isset(self::SAMPLE_FILES[$file]) ? resource_path('demo/'.self::SAMPLE_FILES[$file]) : null;
        if ($path === null || ! is_file($path)) {
            abort(404);
        }

        return response()->download($path, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Deepsign simuliert: alle Personen eines Auftrags unterschreiben, danach Abgleich wie beim echten Dienst. */
    public function sign(Request $request, SignatureRequest $signature, SignatureWorkflow $workflow): RedirectResponse
    {
        $this->ensureEntered($request);
        $service = app(SignatureService::class);
        if ($service->provider() !== 'fake' || $signature->provider !== 'fake' || $signature->provider_document_id === null
            || ! in_array($signature->status, ['sent', 'partially_signed'], true)) {
            return back()->with('status', 'Dieser Auftrag lässt sich nicht mehr unterschreiben.');
        }
        try {
            $service->sign($signature->provider_document_id);
            $workflow->poll($signature);
        } catch (SignatureException) {
            return back()->with('status', 'Demo: Dieser Auftrag ist nicht mehr vorhanden. Bitte die Unterschrift beim Kind neu anstossen.');
        }

        return back()->with('status', 'Demo: Unterschrift simuliert. Das unterschriebene Dokument erscheint gleich beim Kind.');
    }

    /** @return list<array{id: string, kind: string, status: string, sent_at: string|null}> */
    private function openSignatures(): array
    {
        return array_values(SignatureRequest::query()
            ->where('provider', 'fake')->whereIn('status', ['sent', 'partially_signed'])
            ->whereNotNull('provider_document_id')
            ->latest('sent_at')->limit(50)->get()
            ->map(fn (SignatureRequest $s): array => [
                'id' => $s->id,
                'kind' => SignatureWorkflow::kindLabel($s->document_kind),
                'status' => $s->status === 'sent' ? 'versendet' : 'teilweise unterschrieben',
                'sent_at' => $s->sent_at?->toIso8601String(),
            ])->all());
    }

    private function ensureEntered(Request $request): void
    {
        // Spielwiese dieser Sitzung aktiv und «Test Alle Rollen» gültig
        if (! DemoMode::entered($request) || TestMode::tester($request) === null) {
            abort(403, 'Bitte zuerst die Demo starten.');
        }
    }

    private function ensureInterest(): void
    {
        if (DemoMode::interestRecipient() === null) {
            abort(404);
        }
    }
}
