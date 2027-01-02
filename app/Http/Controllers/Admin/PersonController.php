<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Verwaltung\SubjectAccessController;
use App\Models\OperatingContractPerson;
use App\Models\RoleRequest;
use App\Models\SecondTalkTeacher;
use App\Models\SendingSchoolHead;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\SubjectAccess\ContactDisclosure;
use App\Transition\SubjectAccess\PersonDirectory;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Personen und Auskunft (#1024, #1025; Entscheide U185, U186, Auflagen 2620–2629): Liste aller erfassten Personen und
 * Auskunft zu Personen ohne Konto. Nur mit der Zusatzrolle «Auskunft» (subject_access.export), auch ohne «Administration öffnen»;
 * frischer zweiter Faktor an der Route.
 */
class PersonController extends Controller
{
    private const SESSION = 'contact_disclosure';

    /** So lange gilt eine angegebene Geschäftsnummer, wie bei der Auskunft zum Konto */
    private const MINUTES = 10;

    public function index(Request $request): Response
    {
        // Suche und Blättern nur per POST: Namen stehen so nie in Adresse, Zugriffsprotokoll, Referrer oder Verlauf (Auflage 2622)
        $data = ! $request->isMethod('post') ? [] : $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'art' => ['nullable', Rule::in(array_keys(PersonDirectory::KINDS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $user = $this->user($request);
        $kinds = PersonDirectory::kindsFor($user);
        $kind = in_array($data['art'] ?? null, $kinds, true) ? (string) $data['art'] : null;
        $search = trim((string) ($data['q'] ?? ''));
        $people = PersonDirectory::search($user, $search, $kind, (int) ($data['page'] ?? 1));
        // Wer hat die Liste geöffnet: nur Arten und ob gesucht wurde, nie der Suchtext (Auflage 2622)
        SecurityLog::record('subject_access.directory_viewed', Organization::id(), ['kinds' => $kind !== null ? [$kind] : $kinds, 'searched' => $search !== '', 'page' => $people->currentPage(), 'total' => $people->total()]);

        return Inertia::render('admin/personen/index', [
            'people' => array_map(fn (array $person): array => [
                'id' => $person['id'], 'name' => $person['name'], 'kind' => PersonDirectory::KINDS[$person['kind']], 'href' => $person['href'], 'blocked' => $person['blocked'],
            ], $people->items()),
            'pagination' => ['current_page' => $people->currentPage(), 'last_page' => max(1, $people->lastPage()), 'total' => $people->total()],
            'filters' => ['q' => $search, 'art' => $kind ?? ''],
            'kinds' => array_map(fn (string $key): array => ['value' => $key, 'label' => PersonDirectory::KINDS[$key]], $kinds),
            // ohne Bezug zu einer Person: Schutz und Schulhaus blenden Einzelne aus (Auflage 2623)
            'limited' => ! AccountRights::has($user, 'transition_rounds.write') || HouseScope::housesOf($user) !== [],
            'missing' => array_values(array_diff_key(PersonDirectory::KINDS, array_flip($kinds))),
        ]);
    }

    /** Zuerst das Gesuch, danach die Auskunft; dieselbe Adresse. */
    public function show(Request $request, string $kind, string $person): Response
    {
        $records = $this->records($request, $kind, $person);
        $asked = $request->session()->get(self::SESSION);
        $reference = is_array($asked) && ($asked['person'] ?? null) === $person && (int) ($asked['until'] ?? 0) >= now()->getTimestamp() ? (string) $asked['reference'] : null;
        if ($reference !== null) {
            // zuerst der Nachweis: Ohne ihn keine Auskunft
            SecurityLog::record('subject_access.contact_viewed', Organization::id(), ['kind' => $kind, 'record_ids' => array_column($records, 'id'), 'reference' => $reference, 'free_text' => ($asked['free_text'] ?? false) === true]);
        }

        return Inertia::render('admin/personen/auskunft', [
            'person' => ['id' => $person, 'kind' => $kind, 'name' => ContactDisclosure::name($records[0]), 'kind_label' => PersonDirectory::KINDS[$kind]],
            'reference' => $reference,
            'sections' => $reference !== null ? ContactDisclosure::of($kind, $records, ($asked['free_text'] ?? false) === true) : [],
            'createdAt' => now()->timezone('Europe/Zurich')->format('d.m.Y, H:i'),
        ]);
    }

    public function request(Request $request, string $kind, string $person): RedirectResponse
    {
        $this->records($request, $kind, $person);
        $data = $request->validate([
            'reference' => ['required', 'string', 'min:3', 'max:50', 'regex:'.RoleRequest::REFERENCE_PATTERN, 'regex:'.SubjectAccessController::REFERENCE_DIGIT],
            'confirmed' => ['accepted'],
            'free_text' => ['nullable', 'boolean'],
        ], [
            'reference.required' => 'Bitte die Geschäftsnummer des Gesuchs angeben.',
            'reference.*' => 'Nur Geschäftsnummer mit mindestens einer Ziffer: Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich und Bindestrich, keine Namen.',
            'confirmed.accepted' => 'Bitte bestätigen, dass das Gesuch schriftlich vorliegt und die Identität geprüft ist.',
        ]);
        $request->session()->put(self::SESSION, ['person' => $person, 'reference' => trim((string) $data['reference']), 'free_text' => (bool) ($data['free_text'] ?? false), 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);

        return redirect()->route('admin.personen.auskunft', [$kind, $person]);
    }

    /** @return non-empty-list<TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson> */
    private function records(Request $request, string $kind, string $person): array
    {
        abort_unless(PersonDirectory::allows($this->user($request), $kind), 403);
        $records = ContactDisclosure::find($kind, $person);
        abort_if($records === null, 404);

        return $records;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
