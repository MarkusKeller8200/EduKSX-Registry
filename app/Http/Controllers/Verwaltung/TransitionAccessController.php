<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\RoleModel;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\IdentAccessClient;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionHandovers;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * «Zugänge im Übertritt» (#510 Paket 6f): Die Rechteverwaltung bestätigt eingelöste Codes je Lehrperson oder Leitung bei EduKSX-Ident und beendet Zugänge. Recht
 * transition_assignments.grant; nur hier steht, ob ein Code eingelöst ist, und das Prüfkennzeichen (Auflage 1538).
 */
class TransitionAccessController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(TransitionHandovers::visible(), 404);
        TransitionHandovers::forgetExpired($request->session());
        $user = $request->user();
        $scopes = TransitionScope::query()->where('state', TransitionScope::OPEN)->whereNotNull('reported_at')->with('round')->orderByDesc('created_at')->get();
        $rows = [];
        $down = false;
        foreach ($scopes as $scope) {
            $rows[] = $row = self::scope($scope, $down);
            $down = $down || $row['error'] === IdentAccessClient::ERRORS['unreachable'];   // nicht für jeden Übertritt erneut warten
        }
        SecurityLog::record('transition_access.accesses_read', Organization::id(), ['proposals' => array_sum(array_map(fn (array $r): int => count($r['proposals']) + count($r['invitations']), $rows)),
            'accesses' => array_sum(array_map(fn (array $r): int => count($r['accesses']), $rows))]);

        return Inertia::render('verwaltung/uebertritt-zugaenge', [
            'active' => TransitionCodes::active(),
            'via_ident' => $user instanceof User && RoleModel::viaIdent($user),
            'portal_url' => IdentAccessClient::baseUrl(),
            'rounds' => $rows,
        ]);
    }

    public function handOver(Request $request, TransitionAssignmentProposal $proposal): HttpResponse
    {
        $data = $request->validate(['mark' => ['required', 'string', 'max:9'], 'compared' => ['accepted']],
            ['compared.accepted' => 'Bitte zuerst das Kennzeichen mit der Person vergleichen.']);

        // Adresse geprüft: nur beim eingetragenen Ident (UT16)
        return Inertia::location(TransitionHandovers::start($this->user($request), $proposal, (string) $data['mark'], $request->session()));
    }

    public function handOverLead(Request $request, TransitionLeadInvitation $invitation): HttpResponse
    {
        $data = $request->validate(['mark' => ['required', 'string', 'max:9'], 'compared' => ['accepted'], 'replaces' => ['nullable', 'string', 'max:36']],
            ['compared.accepted' => 'Bitte zuerst das Kennzeichen mit der Person vergleichen.']);

        return Inertia::location(TransitionHandovers::start($this->user($request), $invitation, (string) $data['mark'], $request->session(), $data['replaces'] ?? null));
    }

    /** Eingetragene Rücksprungadresse in Ident; die Kennung der Übergabe ist die einzige Angabe. */
    public function returned(Request $request): RedirectResponse
    {
        $result = TransitionHandovers::returned($request->session(), $request->query('transfer_id'));
        $back = redirect()->route('verwaltung.uebertritt-zugaenge.index');

        return $result['done'] ? $back->with('status', $result['text']) : $back->withErrors(['access' => $result['text']]);
    }

    public function end(string $access): RedirectResponse
    {
        TransitionHandovers::end(self::binding($access));

        return back()->with('status', 'Der Zugang ist beendet und gilt in der Registry nicht mehr. EduKSX-Ident beendet ihn mit dem nächsten Lauf, in der Regel in einer Minute.');
    }

    public function release(Request $request, string $access): RedirectResponse
    {
        TransitionHandovers::release($this->user($request), self::binding($access));

        return back()->with('status', 'Der Zugang gilt wieder.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(401);
    }

    private static function binding(string $id): TransitionAssignmentBinding|TransitionLeadBinding
    {
        return TransitionAssignmentBinding::query()->find($id) ?? TransitionLeadBinding::query()->findOrFail($id);
    }

    /** @return array{id: string, name: string, error: string|null, ready: bool, unknown: int, proposals: list<array<string, mixed>>, invitations: list<array<string, mixed>>, accesses: list<array<string, mixed>>} */
    private static function scope(TransitionScope $scope, bool $down): array
    {
        $classes = TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->select('id');
        $proposals = fn () => TransitionAssignmentProposal::query()->whereIn('transition_scope_class_id', $classes)->whereNotNull('transition_claim_id')->where('expires_at', '>', now());
        $teachers = fn () => TransitionAssignmentBinding::query()->whereIn('transition_scope_class_id', $classes);
        $municipalities = TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->select('id');
        $leads = fn () => TransitionLeadBinding::query()->whereIn('transition_scope_municipality_id', $municipalities);
        $invitations = fn () => TransitionLeadInvitation::query()->whereIn('transition_scope_municipality_id', $municipalities)->whereNotNull('transition_claim_id')->where('expires_at', '>', now());
        // zuerst lesen, was Ident weiss: Wer dort bestätigt hat und nicht zurückkam, hat den Zugang trotzdem (UT16)
        $compared = $proposals()->exists() || $invitations()->exists() || $teachers()->exists() || $leads()->exists()
            ? ($down ? 'unreachable' : TransitionCodes::reconcileScope($scope)) : ['claims' => [], 'origins' => []];
        $claims = is_string($compared) ? null : $compared['claims'];
        // dasselbe Kennzeichen wie im Portal von Ident, zum Erneuern ohne Organisation (UT17); nur gelesen, nie gespeichert
        $mark = fn (TransitionAssignmentBinding|TransitionLeadBinding $b): ?string => $b->anchored || is_string($compared) || ! isset($compared['origins'][$b->assignment_id])
            ? null : TransitionCodes::mark($scope->reference, $compared['origins'][$b->assignment_id]);

        $accesses = [
            ...$leads()->with(['municipality', 'user'])->orderBy('created_at')->orderBy('id')->get()->map(fn (TransitionLeadBinding $b): array => self::access($b, $mark($b), $b->user?->name,
                'Leitung der Schulverwaltung', SendingMunicipality::query()->find($b->municipality?->sending_municipality_id)?->name))->all(),
            ...$teachers()->with(['transitionClass.school.municipality'])->orderBy('created_at')->orderBy('id')->get()->map(function (TransitionAssignmentBinding $b) use ($mark): array {
                $teacher = TransitionTeacher::query()->find($b->transition_teacher_id);
                $school = $b->transitionClass->school;

                return self::access($b, $mark($b), $teacher === null ? null : trim($teacher->given_name.' '.$teacher->family_name), 'Klasse '.$b->transitionClass->name, $school->name.', '.$school->municipality->name);
            })->all(),
        ];

        return [
            'id' => $scope->id,
            'name' => $scope->round->name ?? '',
            'error' => is_string($compared) ? IdentAccessClient::ERRORS[$compared] : null,
            'ready' => TransitionCodes::ready($scope),
            'unknown' => (int) TransitionScope::query()->whereKey($scope->id)->value('access_unknown'),
            'proposals' => array_values($proposals()->with(['transitionClass.school.municipality', 'teacher', 'claim', 'lead.user'])->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (TransitionAssignmentProposal $p): array => self::proposal($p, $scope, $claims))->all()),
            'invitations' => array_values($invitations()->with(['municipality.municipality', 'claim'])->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (TransitionLeadInvitation $i): array => self::invitation($i, $scope, $claims))->all()),
            'accesses' => $accesses,
        ];
    }

    /**
     * @param  array<string, bool>|null  $claims
     * @return array<string, mixed>
     */
    private static function proposal(TransitionAssignmentProposal $proposal, TransitionScope $scope, ?array $claims): array
    {
        $claim = (string) $proposal->claim?->claim_id;
        $school = $proposal->transitionClass->school;
        // fehlt die Kennung bei Ident, gilt «offen»: Der Grund bleibt unbekannt (UT16)
        $redeemed = $claims === null ? null : ($claims[$claim] ?? false);

        return [
            'id' => $proposal->id,
            'teacher' => trim($proposal->teacher->given_name.' '.$proposal->teacher->family_name),
            'class' => $proposal->transitionClass->name,
            'school' => $school->name.', '.$school->municipality->name,
            'proposed_by' => $proposal->lead->user?->name,
            'expires_on' => $proposal->expires_at->toDateString(),
            'redeemed' => $redeemed,
            'mark' => $redeemed === true ? TransitionCodes::mark($scope->reference, $claim) : null,
            'handed_over' => $proposal->state === TransitionAssignmentProposal::HANDED_OVER,
        ];
    }

    /**
     * @param  array<string, bool>|null  $claims
     * @return array<string, mixed>
     */
    private static function invitation(TransitionLeadInvitation $invitation, TransitionScope $scope, ?array $claims): array
    {
        $claim = (string) $invitation->claim?->claim_id;
        $redeemed = $claims === null ? null : ($claims[$claim] ?? false);
        // bisherige Konten erst nennen, wenn es sie zum Bestätigen braucht (Auflage 1545)
        $accounts = $redeemed === true ? LeadAccounts::candidates($invitation->municipality->sending_municipality_id) : collect();

        return [
            'id' => $invitation->id,
            'municipality' => $invitation->municipality->municipality->name,
            'email' => $invitation->email,
            'expires_on' => $invitation->expires_at->toDateString(),
            'redeemed' => $redeemed,
            'mark' => $redeemed === true ? TransitionCodes::mark($scope->reference, $claim) : null,
            'handed_over' => $invitation->state === TransitionLeadInvitation::HANDED_OVER,
            'accounts' => array_values($accounts->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name.', '.$u->email.($u->isActive() ? '' : ' (gesperrt)')])->all()),
            'same' => $accounts->first(fn (User $u): bool => mb_strtolower($u->email) === $invitation->email)?->id,
        ];
    }

    /** @return array<string, mixed> */
    private static function access(TransitionAssignmentBinding|TransitionLeadBinding $binding, ?string $mark, ?string $name, string $what, ?string $where): array
    {
        return ['id' => $binding->id, 'name' => $name, 'what' => $what, 'where' => $where, 'since' => $binding->created_at->toDateString(), 'ends_on' => $binding->ends_on->toDateString(), 'held' => $binding->held_at !== null, 'anchored' => $binding->anchored, 'mark' => $mark];
    }
}
