<?php

namespace App\Http\Controllers;

use App\Access\AccessFunctions;
use App\Access\AssignmentApproval;
use App\Access\RoleModel;
use App\Http\Middleware\AuditHoldPages;
use App\Models\User;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\ManifestRelease;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\MappingRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Rechte der Registry freigeben (#322 M11, M14): Die Datenverantwortung beantragt, eine zweite Person bestätigt. Der Core
 * hat dafür keine eigene Seite. Die Regeln setzt {@see ManifestReleases} durch, Anmeldung und frischen zweiten Faktor
 * prüft {@see AuditHoldPages}. «Von selbst freigeben» gibt es in der Registry nicht.
 */
final class AccessReleaseController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private'];

    public function index(Request $request): Response
    {
        ['organization' => $organization, 'account' => $account] = AccessAdmin::require($request, [AccessAdministration::MAPPINGS_READ, AccessAdministration::APPROVALS_APPROVE]);
        $allows = fn (string $right): bool => AccessAdmin::allows($organization, $account, $right);
        $open = $this->open($organization);
        $functions = [];
        foreach (ManifestReleases::impact($organization) as $function => $change) {
            $functions[AccessFunctions::label($function)] = ['gained' => array_map($this->ability(...), $change['gained']), 'lost' => array_map($this->ability(...), $change['lost'])];
        }

        return response()->view('rechte.freigabe', [
            'installed' => ManifestReleases::installed($organization),
            'waiting' => AccessFunctions::pending() !== [],
            'functions' => $functions,
            'conditions' => RoleModel::openBeforeRelease(),
            'blocked' => RoleModel::releaseBlocked(),
            'open' => $open,
            'outdated' => $open !== null && ! $this->current($open),
            'requestable' => $allows(AccessAdministration::MAPPINGS_UPDATE),
            'decidable' => $open !== null && $open->requested_by_id !== $account && $allows(AccessAdministration::APPROVALS_APPROVE),
        ])->withHeaders(self::HEADERS);
    }

    public function store(Request $request): RedirectResponse
    {
        ['organization' => $organization, 'account' => $account] = AccessAdmin::require($request, [AccessAdministration::MAPPINGS_UPDATE]);
        if (RoleModel::releaseBlocked()) {
            return $this->back()->withErrors(['schritt' => 'Die Freigabe ist erst möglich, wenn die offenen Auflagen erfüllt sind.']);
        }
        try {
            $id = ManifestReleases::release($organization, $account, false);
        } catch (MappingRefused $e) {
            return $this->back()->withErrors(['schritt' => $e->problems]);
        }

        return $this->back()->with('status', ManifestReleases::state($organization, $id) === ManifestReleases::ACTIVE
            ? 'Die Rechte sind freigegeben.' : 'Die Freigabe ist beantragt. Eine zweite Person bestätigt sie.');
    }

    public function decide(Request $request, string $id, string $step): RedirectResponse
    {
        ['organization' => $organization, 'account' => $account] = AccessAdmin::require($request, [AccessAdministration::APPROVALS_APPROVE]);
        $open = $this->open($organization);
        abort_unless($open !== null && $open->id === strtolower($id), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if ($step === 'bestaetigen') {
            $problem = match (true) {
                RoleModel::releaseBlocked() => 'Die Freigabe ist erst möglich, wenn die offenen Auflagen erfüllt sind.',
                ! $this->current($open) => 'Die Rechte haben sich seit dem Antrag geändert. Bitte die Freigabe neu beantragen.',
                default => AssignmentApproval::blockReason($user, $open->requested_by_id, AccessAdministration::MAPPINGS_UPDATE),
            };
            if ($problem !== null) {
                return $this->back()->withErrors(['schritt' => $problem]);
            }
        }
        try {
            $step === 'bestaetigen' ? ManifestReleases::approve($open->id, $account) : ManifestReleases::reject($open->id, $account);
        } catch (MappingRefused $e) {
            return $this->back()->withErrors(['schritt' => $e->problems]);
        }

        return $this->back()->with('status', $step === 'bestaetigen' ? 'Die Rechte sind freigegeben.' : 'Der Antrag ist abgelehnt.');
    }

    private function open(string $organization): ?stdClass
    {
        return DB::table('access_manifest_releases')->where('organization_id', $organization)->where('state', ManifestReleases::REQUESTED)
            ->orderByDesc('created_at')->first(['id', 'requested_by_id', 'snapshot', 'created_at']);
    }

    /** Bestätigt wird genau der beantragte Stand; die Seite zeigt den jetzigen. Beide müssen gleich sein. */
    private function current(stdClass $open): bool
    {
        // über JSON wie beim Speichern; die Reihenfolge der Schlüssel zählt nicht. Weggefallene Rechte hält nur der Antrag fest
        $requested = (array) json_decode($open->snapshot, true);
        unset($requested[ManifestRelease::DROPPED]);

        return $requested == json_decode((string) json_encode((object) ManifestRelease::snapshot((array) config('eduksx.access'))), true);
    }

    private function ability(string $ability): string
    {
        $definition = ((array) config('eduksx.access.abilities'))[$ability] ?? [];   // Schlüssel mit Punkt

        return ($definition['label'] ?? $ability).(($definition['sensitive'] ?? false) === true ? ' (besonders schützenswert)' : '');
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('verwaltung.rechte.freigabe')->withHeaders(self::HEADERS);
    }
}
