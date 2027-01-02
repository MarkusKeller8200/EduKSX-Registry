<?php

namespace App\Http\Middleware;

use App\Access\AccessFunctions;
use App\Access\AssignmentApproval;
use App\Access\AssignmentNotice;
use App\Access\AuditHoldArea;
use App\Access\RoleModel;
use App\Access\RoleTakeover;
use App\Auth\TwoFactor;
use App\Models\User;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\AccessLocks;
use EduKSX\Core\Access\ApprovingAuthority;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ProcessingRestrictions;
use EduKSX\Core\Access\RoleMapping;
use EduKSX\Core\Access\RoleProposals;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seiten des Core für den Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30):
 *
 * - Offen sind nur «Halt», «Zuweisungen», «Überprüfung» und «Schulpräsidium» (#1048), mit REGISTRY_ACCESS_CORE=vorbereiten oder ein dazu
 *   «Vorschläge», «Zuordnung» und «Freigabe» (#322 M14). Jede andere Seite der Rechteverwaltung des Core antwortet mit
 *   404, auch eine, die ein späteres Update mitbringt.
 * - Jeder Aufruf verlangt eine frische Bestätigung mit dem zweiten Faktor (Auflage 85), auch das Ansehen.
 * - Vergeben lassen sich nur die Funktionen aus {@see AccessFunctions}, an aktive Konten und für die ganze Schule.
 */
final class AuditHoldPages
{
    /** Ohne frische Bestätigung weist sie der Core ab und hält den Versuch im Protokoll fest. */
    private const LOGGED_STEPS = ['eduksx.access.holds.store', 'eduksx.access.hold.decide', 'eduksx.access.authority.confirm', 'eduksx.access.authority.unlock'];

    private const ROUTES = [
        'eduksx.access.holds', ...self::LOGGED_STEPS,
        'eduksx.access.assignments', 'eduksx.access.assignments.store', 'eduksx.access.assignments.account',
        'eduksx.access.assignments.lock', 'eduksx.access.assignment.step',
        'eduksx.access.reviews', 'eduksx.access.review.confirm',
        'eduksx.access.authority',   // «Schulpräsidium» (#1048), die beiden Schritte oben
    ];

    /** Nur wenn das neue Rollenmodell vorbereitet wird oder gilt (#322 M14). */
    private const PREPARING = [
        'eduksx.access.proposals', 'eduksx.access.proposal.decide',
        'eduksx.access.mapping', 'eduksx.access.mapping.store', 'eduksx.access.mapping.reset',
        'eduksx.access.version', 'eduksx.access.version.step',
        'verwaltung.rechte.freigabe', 'verwaltung.rechte.freigabe.store', 'verwaltung.rechte.freigabe.decide',
    ];

    /** Schritte, die eine Zuweisung ändern können: Mitteilung an Person und Schulleitung (Auflage 1328). */
    private const CHANGING = ['eduksx.access.assignments.store', 'eduksx.access.assignment.step', 'eduksx.access.proposal.decide'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();
        // ohne Bestätigung in Produktion (EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION) gibt es die Seiten nicht
        $known = in_array($route, self::ROUTES, true) || (AccessFunctions::open() && in_array($route, self::PREPARING, true));
        if (! $known || ! AccessAdmin::available()) {
            abort(404);
        }
        // eine eingeschränkte Bearbeitung hebt die Registry selbst auf (RestrictionHold), ohne die Tabellen des Core
        if ($route === 'eduksx.access.authority.confirm' && $request->route('step') === 'einschraenkung' && ! ProcessingRestrictions::installed()) {
            abort(404);
        }
        $user = $request->user();
        if (! $user instanceof User || ! AuditHoldArea::eligible($user)) {
            abort(403);
        }
        // aus dem Menü (Inertia): die Seiten des Core sind gewöhnliche Seiten und brauchen einen vollen Aufruf
        if ($request->isMethod('GET') && $request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        $minutes = max(1, min(StepUp::minutes(), (int) config('registry.accounts.step_up_minutes', 10)));
        if (! TwoFactor::isFresh($request, $minutes)) {
            StepUp::forget($request);
            if (in_array($route, self::LOGGED_STEPS, true)) {
                // der Core weist den Schritt ab und hält den Versuch im Protokoll fest
                $response = $next($request);
                if (! $response instanceof RedirectResponse) {
                    return $response;
                }
                $request->session()->forget('errors');
            }

            return EnsureRecentTwoFactor::stepUp($request);
        }
        TwoFactor::shareWithCore($request);

        $problem = $this->personaProblem($request, $user) ?? match (true) {
            $route === 'eduksx.access.assignments.store' && self::may($user, AccessAdministration::ASSIGNMENTS_CREATE) => $this->newProblem($request, $user),
            // ruhende Zuweisung (Core 0.12, nur neben Ident): über das Formular, damit alle Regeln der Registry gelten
            $route === 'eduksx.access.assignment.step' && $request->route('step') === 'neu-vergeben' => 'Bitte die Funktion als neue Zuweisung vergeben.',
            $route === 'eduksx.access.assignment.step' && $request->route('step') === 'genehmigen' && self::may($user, AccessAdministration::APPROVALS_APPROVE) => $this->approvalProblem($request, $user),
            $route === 'eduksx.access.proposal.decide' && $request->route('step') === 'bestaetigen' && self::may($user, AccessAdministration::ASSIGNMENTS_CREATE) => $this->proposalProblem($request, $user),
            self::changesMapping($route, $request->route('step')) && AccessFunctions::pending() !== [] => 'Zuerst unter «Freigabe» die Rechte der Registry freigeben, danach die Zuordnung ändern.',
            $route === 'eduksx.access.mapping.store' => $this->mappingProblem($request),
            $route === 'eduksx.access.version.step' && $request->route('step') === 'freigeben' => $this->versionProblem($request, $user),
            default => null,
        };
        if ($problem !== null) {
            return redirect()->to(match ($route) {
                'eduksx.access.proposal.decide' => route('eduksx.access.proposals'),
                'eduksx.access.mapping.store', 'eduksx.access.mapping.reset' => route('eduksx.access.mapping'),
                'eduksx.access.version.step' => route('eduksx.access.version', ['id' => (string) $request->route('id')]),
                'eduksx.access.review.confirm' => route('eduksx.access.reviews'),
                default => route('eduksx.access.assignments'),
            })->withErrors(['schritt' => $problem]);
        }

        // Kontosperre erst aufheben, wenn das Konto in der Registry wieder aktiv ist
        if ($route === 'eduksx.access.assignments.lock' && $request->route('step') === 'entsperren'
            && self::may($user, AccessAdministration::ASSIGNMENTS_SUSPEND) && ! $this->active($request->input('konto'))) {
            return redirect()->route('eduksx.access.assignments')->withErrors(['schritt' => 'Zu dieser Kennung gibt es kein aktives Konto der Verwaltung. Zuerst das Konto unter Administration › Benutzer entsperren.']);
        }

        if ($route === 'eduksx.access.authority.unlock' && $this->refusesUnlock($request, $user)) {
            return redirect()->route('eduksx.access.authority')->with('status', __('eduksx::access.authority_unlock_done'));
        }

        return in_array($route, self::CHANGING, true) ? AssignmentNotice::around(fn (): Response => $next($request)) : $next($request);
    }

    /**
     * Ohne Freigabe rechnet der Core die Wirkung einer Zuordnung gegen leere Rollen und verlangte keine zweite Person;
     * mit der Freigabe erhielten die Funktionen dann ihre Rechte.
     */
    private static function changesMapping(?string $route, mixed $step): bool
    {
        return in_array($route, ['eduksx.access.mapping.store', 'eduksx.access.mapping.reset'], true)
            || ($route === 'eduksx.access.version.step' && $step !== 'ablehnen');
    }

    /** Ohne das Recht prüft die Registry nichts vorab: Der Core weist ab, für jede Eingabe gleich. */
    private static function may(User $user, string $right): bool
    {
        // in einer Sitzung über Ident zählt der Core die Rechte aus dem Token: vorab prüfen, sobald einer der beiden Wege das Recht gibt
        return AccessAdmin::allows(Organization::id(), $user->id, $right) || AccessAdmin::allowsAssignments(Organization::id(), $user->id, $right);
    }

    private function active(mixed $account): bool
    {
        $user = $this->account($account);

        return $user !== null && AccessFunctions::eligible($user);
    }

    private function account(mixed $id): ?User
    {
        return is_string($id) && Str::isUuid($id) ? User::query()->find(strtolower($id)) : null;
    }

    /**
     * «Schulpräsidium» › Entsperren: Auch hier muss das Konto in der Registry zuerst wieder aktiv sein, und Testpersonen öffnen nur
     * Testpersonen. Die Antwort bleibt jene des Core, für jede Eingabe gleich: Sie verrät nichts über das Konto.
     */
    private function refusesUnlock(Request $request, User $actor): bool
    {
        if (RoleModel::viaIdent($actor) || ! ApprovingAuthority::is(Organization::id(), $actor->id) || ! AccessLocks::validAccount($this->text($request, 'konto'))) {
            return false;   // der Core antwortet, weist ab oder nennt die Form der Kennung
        }
        $target = $this->account($this->text($request, 'konto'));
        if ($target !== null && AccessFunctions::eligible($target) && AssignmentApproval::testModeProblem($actor, $target) === null) {
            return false;
        }
        SecurityLog::step('access.authority.unlock_refused', null, 'denied', Organization::id(), [], null, new Actor('user', $actor->id));

        return true;
    }

    /** Testpersonen entziehen, sperren und bestätigen nur bei Testpersonen (Auflage 109). Vergeben und Genehmigen prüfen es selbst. */
    private function personaProblem(Request $request, User $actor): ?string
    {
        $id = (string) $request->route('id');

        return match ($request->route()?->getName()) {
            'eduksx.access.assignment.step', 'eduksx.access.review.confirm' => ($assignment = Assignments::find($id)) !== null
                ? AssignmentApproval::testModeProblem($actor, $this->account($assignment->subject)) : null,
            'eduksx.access.assignments.lock' => AssignmentApproval::testModeProblem($actor, $this->account($request->input('konto'))),
            default => null,
        };
    }

    /** Neue Zuweisung: Funktion, Geltungsbereich und Konto. */
    private function newProblem(Request $request, User $actor): ?string
    {
        if ($request->input('bereich_typ') !== AuditHoldArea::SCOPE) {
            return 'Diese Rolle oder dieser Geltungsbereich lässt sich in der Registry nicht zuweisen.';
        }
        $target = $this->account($request->input('konto'));
        $problem = AccessFunctions::problem($target, $this->text($request, 'rolle'), $this->text($request, 'gueltig_bis'), $this->text($request, 'grundlage'))
            ?? AssignmentApproval::testModeProblem($actor, $target);
        if ($problem === null) {
            $request->merge(['konto' => strtolower($this->text($request, 'konto'))]);
        }

        return $problem;
    }

    /** Antrag genehmigen: Konto noch aktiv, dieselben Regeln wie beim Antrag, unabhängige zweite Person. */
    private function approvalProblem(Request $request, User $actor): ?string
    {
        $id = (string) $request->route('id');
        $assignment = Assignments::find($id);
        if ($assignment === null) {
            return null;   // der Core antwortet mit 404
        }
        $target = $this->account($assignment->subject);
        if (! $this->active($assignment->subject)) {
            return 'Das Konto ist nicht mehr aktiv. Den Antrag bitte ablehnen.';
        }
        $unfinished = AccessFunctions::unfinishedReturn();
        if ($unfinished !== null) {
            return $unfinished;
        }
        // zurück auf «aus»: Die Stellen für den Halt wie bisher (#415), `org_admin` aus der Vorbereitung nach den neuen Regeln
        if (! AccessFunctions::open() && $assignment->functionRole !== Assignments::ORG_ADMIN) {
            return in_array($assignment->functionRole, AccessFunctions::assignable(), true) ? null : 'Diese Funktion lässt sich zurzeit nicht zuweisen.';
        }
        $requester = DB::table('access_assignments')->where('id', strtolower($id))->value('requested_by_id');

        return AccessFunctions::problem($target, (string) $assignment->functionRole, $assignment->validUntil?->format('Y-m-d'), $assignment->basis)
            ?? AssignmentApproval::testModeProblem($actor, $target)
            ?? AssignmentApproval::blockReason($actor, is_string($requester) ? $requester : null);
    }

    /** Vorschlag bestätigen: dieselben Regeln wie eine neue Zuweisung. */
    private function proposalProblem(Request $request, User $actor): ?string
    {
        $id = (string) $request->route('id');
        $proposal = Str::isUuid($id) && RoleProposals::installed()
            ? DB::table(RoleProposals::TABLE)->where('id', strtolower($id))->where('organization_id', Organization::id())->first(['subject', 'role', 'previous_role', 'state']) : null;
        if ($proposal === null || $proposal->state !== RoleProposals::OPEN) {
            return null;   // der Core antwortet
        }
        if ($request->input('bereich_typ') !== AuditHoldArea::SCOPE) {
            return 'Dieser Geltungsbereich lässt sich in der Registry nicht zuweisen.';
        }
        $target = $this->account($proposal->subject);
        $problem = $target !== null && ! in_array($proposal->previous_role, RoleTakeover::previous($target), true)
            ? 'Die bisherige Rolle hat sich seither geändert. Bitte den Vorschlag ablehnen und die Funktion unter «Zuweisungen» vergeben.'
            : AccessFunctions::problem($target, (string) $proposal->role, $this->text($request, 'gueltig_bis'), $this->text($request, 'grundlage'))
                ?? AssignmentApproval::testModeProblem($actor, $target);

        // die Seite zeigt viele Vorschläge: Die Meldung nennt, welcher gemeint ist (WCAG 3.3.1)
        return $problem !== null ? ($target->name ?? 'Gelöschtes Konto').', '.AccessFunctions::label((string) $proposal->role).': '.$problem : null;
    }

    private function mappingProblem(Request $request): ?string
    {
        foreach ((array) $request->input('lines') as $line) {
            if (! is_array($line) || ! is_string($line['role'] ?? null)) {
                continue;
            }
            $roles = match ($line['mode'] ?? null) {
                RoleMapping::INDIVIDUAL => array_values((array) ($line['roles'] ?? [])),
                RoleMapping::NONE => [],
                default => null,
            };
            $problem = AccessFunctions::mappingProblem($line['role'], $roles);
            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }

    /** Geänderte Zuordnung freigeben: unabhängige zweite Person. */
    private function versionProblem(Request $request, User $actor): ?string
    {
        $id = (string) $request->route('id');
        $by = Str::isUuid($id) ? DB::table('access_mappings')->where('organization_id', Organization::id())->where('id', strtolower($id))->value('created_by_id') : null;

        return is_string($by) ? AssignmentApproval::blockReason($actor, $by, AccessAdministration::MAPPINGS_UPDATE) : null;
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }
}
