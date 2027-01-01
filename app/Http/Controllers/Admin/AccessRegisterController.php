<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccessRegister;
use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\InvitationService;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Benutzer, Register «Klassenlehrpersonen» und «Eltern» (#1051): Personen, die sich ohne Konto der Registry anmelden.
 * Rechte je Register an der Route. Die Zugänge der Eltern verwaltet die Seite «Elternzugänge», auf die jede Zeile führt.
 */
class AccessRegisterController extends Controller
{
    public function teachers(Request $request): Response
    {
        $filters = $this->filters($request);
        $user = $this->user($request);

        return $this->page('teachers', $filters, AccessRegister::teachers($user, $filters['q'], $filters['state'], $filters['round'], $filters['page']),
            ['identHidden' => ! AccountRights::has($user, AccessRegister::IDENT_RIGHT)]);
    }

    public function parents(Request $request): Response
    {
        $filters = $this->filters($request);

        return $this->page('parents', $filters, AccessRegister::parents($this->user($request), $filters['q'], $filters['state'], $filters['round'], $filters['page']));
    }

    public function revoke(Request $request, AccessLink $link, InvitationService $invitations): Response
    {
        $this->assertWritable($link);
        $invitations->revoke($link);

        return $this->teachersAfter($request);
    }

    public function unlock(Request $request, AccessLink $link, InvitationService $invitations): Response
    {
        $this->assertWritable($link);
        $invitations->unlock($link);

        return $this->teachersAfter($request);
    }

    private function assertWritable(AccessLink $link): void
    {
        try {
            RoundLock::assertWritable($link->transitionClass->round, 'link');
        } catch (ValidationException $e) {
            // nicht auf die zuletzt ganz geladene Seite, dort fehlte die Meldung
            throw $e->redirectTo(route('admin.benutzer.teachers.index'));
        }
    }

    /** Gleich mit Suche und Filter antworten: eine Abfrage und ein Protokolleintrag. Die Adresse bleibt jene des Registers. */
    private function teachersAfter(Request $request): Response
    {
        Inertia::resolveUrlUsing(fn (): string => route('admin.benutzer.teachers.index', absolute: false));

        return $this->teachers($request);
    }

    /**
     * Gesucht wird nur per POST: Namen stehen so nie in Adresse, Zugriffsprotokoll oder Verlauf.
     *
     * @return array{q: string, state: string|null, round: string|null, page: int}
     */
    private function filters(Request $request): array
    {
        $data = ! $request->isMethod('post') ? [] : $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(AccessRegister::STATES)],
            'round' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        return ['q' => trim((string) ($data['q'] ?? '')), 'state' => $data['state'] ?? null, 'round' => $data['round'] ?? null, 'page' => (int) ($data['page'] ?? 1)];
    }

    /**
     * @param  array{q: string, state: string|null, round: string|null, page: int}  $filters
     * @param  LengthAwarePaginator<int, covariant array<string, mixed>>  $people
     * @param  array<string, mixed>  $more
     */
    private function page(string $register, array $filters, LengthAwarePaginator $people, array $more = []): Response
    {
        // zuerst der Nachweis, ohne Namen und Suchtext; lässt er sich nicht schreiben, gibt es keine Liste
        SecurityLog::record('accounts.directory_viewed', Organization::id(), ['register' => $register, 'searched' => $filters['q'] !== '', 'state' => $filters['state'], 'round_id' => $filters['round'], 'page' => $people->currentPage(), 'total' => $people->total()]);

        return Inertia::render('admin/benutzer/zugaenge', [
            'register' => $register,
            'people' => $people->items(),
            'pagination' => ['current_page' => $people->currentPage(), 'last_page' => max(1, $people->lastPage()), 'total' => $people->total()],
            'filters' => ['q' => $filters['q'], 'state' => $filters['state'] ?? '', 'round' => $filters['round'] ?? ''],
            'rounds' => AccessRegister::rounds(),
        ] + $more);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
