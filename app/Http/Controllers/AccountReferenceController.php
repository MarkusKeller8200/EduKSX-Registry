<?php

namespace App\Http\Controllers;

use App\Access\AuditHoldArea;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Kennung eines Kontos nach der E-Mail-Adresse suchen (#415, Auflage 1292): für Personen, die einen Halt setzen oder die
 * Zuweisungen dafür führen. So erfährt die Administration nicht, wen ein Vorfall betrifft. Jede Suche steht im
 * Sicherheitsprotokoll, ohne die Adresse.
 */
final class AccountReferenceController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $links = AuditHoldArea::links($actor);
        abort_unless($links['audit_holds.open'] || $links['access_reviews.open'], 403);

        $email = $request->input('email');
        $user = is_string($email) && $email !== '' && strlen($email) <= 254
            ? User::query()->whereNull('emergency_no')->where('organization_id', Organization::id())->where('email', Str::lower(trim($email)))->first()
            : null;
        SecurityLog::step('audit_hold.account_reference_viewed', $user !== null ? ['type' => 'account', 'id' => $user->id] : null,
            $user !== null ? 'ok' : 'failed', Organization::id(), [], null, new Actor('user', $actor->id));
        $back = redirect()->route($links['audit_holds.open'] ? 'eduksx.access.holds' : 'eduksx.access.assignments');

        return $user !== null ? $back->with('kennung', $user->id) : $back->withErrors(['email' => 'Zu dieser Adresse gibt es kein Konto.']);
    }
}
