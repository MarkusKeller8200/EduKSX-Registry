<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Support\Organization;
use App\Transition\Access\IdentAccessClient;
use App\Transition\Access\IdentOrganizationsClient;
use App\Transition\Access\TransitionCodes;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Organisation einer abgebenden Schulgemeinde in EduKSX-Ident wählen (#1045, KONZEPT-IDENT UT17, IA17): nur aus der Liste von Ident, nie von Hand,
 * und nur beim Ändern abgerufen. Gespeichert wird allein die Kennung (Auflage 2656). Die Wahl gilt für neue Zugänge.
 */
class IdentOrganizationController extends Controller
{
    /** @return array{state: 'none'|'own'|'chosen', available: bool}|null null = ohne Zugänge über EduKSX-Ident */
    public static function props(SendingMunicipality $municipality): ?array
    {
        return TransitionCodes::wanted() ? [
            'state' => match ($municipality->ident_organization_id) {
                null => 'none',
                Organization::id() => 'own',
                default => 'chosen',
            },
            'available' => IdentOrganizationsClient::configured(),
        ] : null;
    }

    public function index(SendingMunicipality $municipality): JsonResponse
    {
        abort_unless(TransitionCodes::wanted(), 404);
        $list = IdentOrganizationsClient::all();

        return response()->json(is_string($list) ? ['error' => IdentAccessClient::ERRORS[$list]] : [
            'organizations' => array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($list), $list),
            // fehlt die bisherige Wahl, gilt sie trotzdem weiter: Zustimmung widerrufen oder Organisation gesperrt
            'current' => $municipality->ident_organization_id !== null && isset($list[$municipality->ident_organization_id]) ? $municipality->ident_organization_id : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        abort_unless(TransitionCodes::wanted(), 404);
        $data = $request->validate([
            'choice' => ['required', 'in:none,own,listed'],
            'organization' => ['required_if:choice,listed', 'nullable', 'string', 'uuid'],
            'lock_version' => ['required', 'integer'],
        ], ['organization' => 'Bitte eine Schulgemeinde aus der Liste wählen.']);
        $id = match ($data['choice']) {
            'none' => null,
            'own' => Organization::id(),
            default => self::listed(strtolower((string) $data['organization'])),
        };
        DB::transaction(function () use ($municipality, $id, $data): void {
            try {
                $municipality->assertLockVersion((int) $data['lock_version']);
                $municipality->forceFill(['ident_organization_id' => $id])->save();
            } catch (StaleModel) {
                throw ValidationException::withMessages(['organization' => 'Die Schulgemeinde wurde inzwischen geändert. Bitte die Seite neu laden.']);
            }
            if ($municipality->wasChanged('ident_organization_id')) {
                SecurityLog::record('municipality.ident_organization_changed', $municipality->organization_id, ['municipality_id' => $municipality->id]);
            }
        });

        return back()->with('status', $id === null ? 'Organisation entfernt. Neue Zugänge gelten höchstens 90 Tage.' : 'Organisation gespeichert. Sie gilt für neue Zugänge.');
    }

    /** Erneut abgerufen: Nur was Ident jetzt nennt, lässt sich wählen. */
    private static function listed(string $id): string
    {
        $list = IdentOrganizationsClient::all();
        if (is_string($list)) {
            throw ValidationException::withMessages(['organization' => 'Die Liste liess sich nicht abrufen: '.IdentAccessClient::ERRORS[$list].'. Die bisherige Wahl bleibt. Bitte später erneut versuchen.']);
        }
        if (! isset($list[$id])) {
            throw ValidationException::withMessages(['organization' => 'Diese Schulgemeinde steht nicht mehr in der Liste von EduKSX-Ident.']);
        }

        return $id;
    }
}
