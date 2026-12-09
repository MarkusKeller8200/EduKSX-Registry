<?php

namespace App\Http\Controllers;

use App\Auth\TwoFactor;
use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Signature\SignatureException;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Support\HomeRoute;
use App\Support\Organization;
use App\Testing\TestMode;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Demo-Modus (#162, KONZEPT-ADMIN AD25): Einstieg mit Demo-Code und Angaben zur besuchenden Person (Entscheid 1),
 * Demo-Postfach (Entscheid 5), Beispieldateien für den Import und simulierte Unterschrift (Deepsign «fake»). Die
 * Middleware EnsureDemoMode sperrt alles mit 404, wenn der Demo-Modus aus ist.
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
            'samples' => array_keys(self::SAMPLE_FILES),
        ]);
    }

    public function enter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'school' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'accepted' => ['accepted'],
        ], [
            'accepted.accepted' => 'Bitte bestätigen Sie die Hinweise zur Demo.',
        ], [
            'code' => 'Demo-Code', 'school' => 'Schule', 'name' => 'Name', 'email' => 'E-Mail',
        ]);
        if (! DemoMode::codeMatches((string) $data['code'])) {
            SecurityLog::record('demo.denied', Organization::id(), []);

            throw ValidationException::withMessages(['code' => 'Der Demo-Code stimmt nicht.']);
        }

        // Angaben gehen nur per Mail an die Meldeadresse; in der Demo-Datenbank und im Protokoll bleibt davon nichts
        DemoMode::sendNotice(trim((string) $data['school']), trim((string) $data['name']), trim((string) $data['email']));

        $access = DemoMode::createAccessUser();
        $personas = TestMode::personas();
        $start = collect($personas)->first(fn (User $u): bool => $u->role === User::TEST_ALL) ?? $access;

        $request->session()->forget(['url.intended']);
        Auth::guard('web')->login($start);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        // Anmeldung gilt als bestätigt, aber nicht als frisch: heikle Aktionen verlangen den Code aus dem Banner
        $stale = now()->subMinutes(max(1, (int) config('registry.accounts.step_up_minutes', 10)) + 1)->getTimestamp();
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, $stale);
        $request->session()->put(DemoMode::SESSION_ENTERED, now()->getTimestamp());
        if ($start->id !== $access->id) {
            $request->session()->put(TestMode::SESSION_TESTER, $access->id);
        }
        SecurityLog::record('demo.entered', Organization::id(), ['access_id' => $access->id], null, new Actor('user', $access->id));

        return redirect(HomeRoute::for($start))->with('status', 'Willkommen in der Demo. Sie arbeiten als «'.$start->name.'»; über das Banner wechseln Sie die Rolle.');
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
        // Einstieg in dieser Sitzung und gültiges Demo-Zugangskonto (nach der nächtlichen Rücksetzung nicht mehr)
        if (! DemoMode::entered($request) || TestMode::tester($request) === null) {
            abort(403, 'Bitte zuerst die Demo starten.');
        }
    }
}
