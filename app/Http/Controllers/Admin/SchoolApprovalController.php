<?php

namespace App\Http\Controllers\Admin;

use App\Approvals\RealDataGate;
use App\Approvals\SchoolApprovals;
use App\Http\Controllers\Controller;
use App\Signature\DigitalSignature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Einstellungen › Bestätigungen (#780, U112): was Schule und Schulpflege bestätigt haben. Recht `settings.write`,
 * festhalten und zurückziehen mit frischem zweitem Faktor (Route).
 */
class SchoolApprovalController extends Controller
{
    /** gibt Angaben zu Kindern frei (Auflagen 2668, 2748) */
    private const RELEASES = [...RealDataGate::REQUIRED, SchoolApprovals::SOCIAL_SECURITY_NUMBER];

    public function index(): Response
    {
        return Inertia::render('admin/einstellungen/bestaetigungen', [
            'approvals' => array_map(fn (array $row): array => $row + ['allowed' => ! in_array($row['subject'], self::RELEASES, true) || Gate::allows('users.manage')], SchoolApprovals::overview()),
            'max_reference' => SchoolApprovals::MAX_REFERENCE,
            'today' => now('Europe/Zurich')->toDateString(),
        ]);
    }

    public function store(Request $request, string $subject): RedirectResponse
    {
        self::authorizeRelease($subject);
        $data = $request->validate([
            'approved_by' => ['required', Rule::in(SchoolApprovals::approvers($subject))],
            'approved_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.now('Europe/Zurich')->toDateString()],
            'reference' => ['required', 'string', 'max:'.SchoolApprovals::MAX_REFERENCE],
            'scope' => $subject === SchoolApprovals::DIGITAL_SIGNATURE ? ['required', Rule::in([DigitalSignature::DEEPSIGN, DigitalSignature::BOTH])] : ['prohibited'],
            'text_hash' => ['nullable', 'string', 'size:64'],
            'statement' => ['accepted'],
        ], [
            'approved_by.*' => 'Bitte wählen, wer bestätigt hat.',
            'approved_on.*' => 'Bitte das Datum der Bestätigung angeben, nicht in der Zukunft.',
            'reference.required' => 'Bitte die Grundlage angeben, z. B. eine Geschäftsnummer.',
            'scope.*' => 'Bitte wählen, für welche Wege die Bestätigung gilt.',
            'statement.accepted' => 'Bitte bestätigen, dass die Aussage zutrifft.',
        ]);
        SchoolApprovals::record($subject, $data['approved_by'], Carbon::parse($data['approved_on']), trim($data['reference']), $data['scope'] ?? null, $data['text_hash'] ?? null, self::user($request));

        return redirect()->route('admin.bestaetigungen')->with('status', 'Bestätigung festgehalten.');
    }

    public function destroy(Request $request, string $subject): RedirectResponse
    {
        self::authorizeRelease($subject);
        $withdrawn = SchoolApprovals::withdraw($subject, self::user($request));

        return redirect()->route('admin.bestaetigungen')->with('status', $withdrawn ? 'Bestätigung zurückgezogen.' : 'Keine Änderung.');
    }

    /** Echte Daten gibt nur die ganze Administration frei, nicht die Technik allein (Auflage 2668). */
    private static function authorizeRelease(string $subject): void
    {
        if (in_array($subject, self::RELEASES, true)) {
            Gate::authorize('users.manage');
        }
    }

    private static function user(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
