<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionDepartures;
use App\Transition\Access\TransitionProposals;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Vorgeschlagene Zugänge» (#510 Paket 6e): Vorschläge der Leitungen abgebender Schulgemeinden prüfen, ablehnen, weiterverfolgen oder
 * zurückziehen, dazu die Einladungen der Leitungen ({@see LeadInvitationController}). Recht transition_proposals.decide. Ob ein Code schon eingelöst ist, steht hier nicht: Das sieht nur, wer Zugänge vergeben darf
 * (Auflage 1538).
 */
class TransitionProposalController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        abort_unless(TransitionProposals::visible(), 404);
        $user = $request->user();
        $proposals = TransitionProposals::inRound($round)->with(['transitionClass.school.municipality', 'teacher', 'lead.user', 'claim'])->orderBy('created_at')->orderBy('id')->get();
        $blocked = TransitionProposals::blocked(array_values(array_unique($proposals->pluck('transition_class_id')->all())));
        $leads = $user instanceof User && AccountRights::has($user, 'primary_leads.invite') ? LeadInvitationController::props($round) : null;
        SecurityLog::record('transition_access.proposals_read', Organization::id(), ['round_id' => $round->id, 'count' => $proposals->count(), 'invitations' => count($leads['open'] ?? [])]);

        return Inertia::render('verwaltung/runden/vorschlaege', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'rounds' => TransitionClassController::rounds(),
            'active' => TransitionCodes::active(),
            'can_invite' => $user instanceof User && AccountRights::has($user, 'invitations.write'),
            'max_codes' => TransitionProposals::MAX_CODES,
            'leads' => $leads,
            'departures' => self::departures($round),
            'proposals' => $proposals->map(fn (TransitionAssignmentProposal $p): array => self::row($p, $blocked[$p->transition_class_id.'|'.$p->transition_teacher_id] ?? null))->values()->all(),
        ]);
    }

    /** Gemeldeten Austritt aufheben (#1045): Beendete Zugänge leben nicht auf. */
    public function liftDeparture(TransitionTeacher $teacher): RedirectResponse
    {
        TransitionDepartures::lift($teacher);

        return back()->with('status', 'Austritt aufgehoben. Beendete Zugänge bleiben beendet.');
    }

    /** @return list<array{id: string, teacher: string, municipality: string|null, reported_on: string, other_rounds: bool}> */
    private static function departures(TransitionRound $round): array
    {
        $teachers = TransitionTeacher::query()->where('transition_round_id', $round->id)->whereNotNull('departed_at')->orderBy('departed_at')->orderBy('id')->get();
        $names = SendingMunicipality::query()->whereIn('id', $teachers->pluck('sending_municipality_id')->filter()->unique())->pluck('name', 'id');
        // dieselbe Person in einer anderen offenen Einschulung: Die Meldung gilt nur für diese
        $elsewhere = TransitionTeacher::query()->whereIn('email_normalized', $teachers->pluck('email_normalized'))->where('transition_round_id', '!=', $round->id)->whereNull('departed_at')
            ->whereIn('transition_round_id', TransitionRound::query()->where('status', 'open')->select('id'))->pluck('email_normalized')->flip();

        return array_values($teachers->map(fn (TransitionTeacher $t): array => [
            'id' => $t->id,
            'teacher' => trim($t->given_name.' '.$t->family_name),
            'municipality' => $names->get($t->sending_municipality_id),
            'reported_on' => $t->departed_at?->toDateString() ?? '',
            'other_rounds' => $elsewhere->has($t->email_normalized),
        ])->all());
    }

    public function reject(TransitionAssignmentProposal $proposal): RedirectResponse
    {
        TransitionProposals::reject($proposal);

        return back()->with('status', 'Vorschlag abgelehnt.');
    }

    public function withdraw(TransitionAssignmentProposal $proposal): RedirectResponse
    {
        TransitionProposals::withdraw($proposal);

        return back()->with('status', 'Vorschlag zurückgezogen. Der Code gilt nicht mehr, sobald EduKSX-Ident ihn gelöscht hat; das dauert in der Regel eine Minute.');
    }

    public function pursue(Request $request, TransitionAssignmentProposal $proposal): RedirectResponse
    {
        // Stand der Seite: Klicken zwei Personen gleichzeitig, geht nur ein Code hinaus
        $seen = $request->validate(['codes_sent' => ['required', 'integer', 'min:0', 'max:'.TransitionProposals::MAX_CODES]]);
        TransitionProposals::pursue($proposal, (int) $seen['codes_sent']);

        return back()->with('status', 'Der Code liegt bei EduKSX-Ident, die E-Mail an die Lehrperson ist unterwegs.');
    }

    /** @return array<string, mixed> */
    private static function row(TransitionAssignmentProposal $proposal, ?string $blocked): array
    {
        $class = $proposal->transitionClass;
        $teacher = $proposal->teacher;

        return [
            'id' => $proposal->id,
            'class_id' => $class->id,
            'class' => $class->name,
            'school' => $class->school->name,
            'municipality' => $class->school->municipality->name,
            'teacher_id' => $teacher->id,
            'teacher' => trim($teacher->given_name.' '.$teacher->family_name),
            'email' => $teacher->email,
            'proposed_by' => $proposal->lead->user?->name,
            'proposed_on' => $proposal->created_at->toDateString(),
            'expires_on' => $proposal->expires_at->toDateString(),
            'new' => $proposal->state === TransitionAssignmentProposal::NEW,
            'again_on' => $proposal->proposed_again_at?->toDateString(),
            'codes_sent' => $proposal->codes_sent,
            // bisheriger Code gelöscht oder zum Löschen vorgemerkt, neuer noch nicht versendet
            'without_code' => $proposal->state !== TransitionAssignmentProposal::NEW && $proposal->claim?->next_attempt_at === null,
            'mailed_on' => $proposal->mail_sent_at?->toDateString(),
            'blocked' => $blocked,
        ];
    }

    /** Offene Vorschläge für die Anzahl im Menü */
    public static function openCount(TransitionRound $round): int
    {
        return TransitionProposals::inRound($round)->where(fn ($q) => $q->where('state', TransitionAssignmentProposal::NEW)->orWhereNotNull('proposed_again_at'))->count();
    }
}
