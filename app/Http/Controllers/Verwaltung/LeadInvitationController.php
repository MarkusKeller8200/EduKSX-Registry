<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Access\LeadInvitations;
use App\Transition\Access\TransitionProposals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Leitungen abgebender Schulgemeinden zu einem Zugang über EduKSX-Ident einladen (#510 Paket 6h), auf der Seite «Vorgeschlagene Zugänge». Recht
 * primary_leads.invite. Ob ein Code eingelöst ist, steht hier nicht (Auflage 1538).
 */
class LeadInvitationController extends Controller
{
    public function store(Request $request, TransitionRound $round): RedirectResponse
    {
        abort_unless(TransitionProposals::visible(), 404);
        $data = $request->validate(['municipality_id' => ['required', 'uuid'], 'email' => ['required', 'string', 'email', 'max:254']]);
        $user = $request->user();
        LeadInvitations::invite($user instanceof User ? $user : abort(401), $round, (string) $data['municipality_id'], (string) $data['email']);

        return back()->with('status', 'Der Code liegt bei EduKSX-Ident, die Einladung ist unterwegs.');
    }

    public function renew(Request $request, TransitionLeadInvitation $invitation): RedirectResponse
    {
        // Stand der Seite: Klicken zwei Personen gleichzeitig, geht nur ein Code hinaus
        $seen = $request->validate(['codes_sent' => ['required', 'integer', 'min:0', 'max:'.TransitionProposals::MAX_CODES]]);
        LeadInvitations::renew($invitation, (int) $seen['codes_sent']);

        return back()->with('status', 'Der neue Code liegt bei EduKSX-Ident, die E-Mail ist unterwegs.');
    }

    public function withdraw(TransitionLeadInvitation $invitation): RedirectResponse
    {
        LeadInvitations::withdraw($invitation);

        return back()->with('status', 'Einladung zurückgezogen. Der Code gilt nicht mehr, sobald EduKSX-Ident ihn gelöscht hat; das dauert in der Regel eine Minute.');
    }

    /**
     * Einladungen und Gemeinden für die Seite.
     *
     * @return array{choices: list<array{id: string, name: string, free: int}>, open: list<array<string, mixed>>, max: int}
     */
    public static function props(TransitionRound $round): array
    {
        return [
            'choices' => LeadInvitations::choices($round),
            'open' => array_values(LeadInvitations::open($round)->map(fn (TransitionLeadInvitation $i): array => [
                'id' => $i->id,
                'municipality' => $i->municipality->municipality->name,
                'email' => $i->email,
                'invited_on' => $i->created_at->toDateString(),
                'expires_on' => $i->expires_at->toDateString(),
                'codes_sent' => $i->codes_sent,
                // bisheriger Code gelöscht oder zum Löschen vorgemerkt, neuer noch nicht versendet
                'without_code' => $i->claim?->next_attempt_at === null,
                'mailed_on' => $i->mail_sent_at?->toDateString(),
            ])->all()),
            'max' => LeadInvitations::MAX_LEADS,
        ];
    }
}
