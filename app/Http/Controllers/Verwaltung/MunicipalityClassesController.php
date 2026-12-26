<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Manual\MunicipalityClasses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Abschnitt «Schulhäuser und 6. Klassen» auf der Seite der Schulgemeinde (#596, AD48): von Hand erfassen und ändern
 * durch die Sekundarschule. Recht `organizations.write` (Route); Regeln in MunicipalityClasses.
 */
class MunicipalityClassesController extends Controller
{
    public function __construct(private readonly MunicipalityClasses $classes) {}

    public function storeSchool(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $this->classes->createSchool($this->user($request), $municipality, $this->schoolInput($request));

        return back()->with('status', 'Schulhaus erfasst.');
    }

    public function updateSchool(Request $request, SendingMunicipality $municipality, string $school): RedirectResponse
    {
        $this->classes->updateSchool($this->user($request), $municipality, $school, $this->schoolInput($request), $request->input('lock_version'));

        return back()->with('status', 'Schulhaus geändert.');
    }

    public function destroySchool(Request $request, SendingMunicipality $municipality, string $school): RedirectResponse
    {
        $this->classes->deleteSchool($this->user($request), $municipality, $school);

        return back()->with('status', 'Schulhaus gelöscht.');
    }

    public function storeClass(Request $request, SendingMunicipality $municipality, TransitionRound $round): RedirectResponse
    {
        [$name, $school] = $this->classInput($request);
        $this->classes->createClass($this->user($request), $municipality, $round, $school, $name);

        return back()->with('status', 'Klasse '.$name.' erfasst.');
    }

    public function updateClass(Request $request, SendingMunicipality $municipality, string $class): RedirectResponse
    {
        [$name, $school] = $this->classInput($request);
        $this->classes->updateClass($this->user($request), $municipality, $class, $school, $name, $request->input('lock_version'));

        return back()->with('status', 'Klasse '.$name.' gespeichert.');
    }

    public function destroyClass(Request $request, SendingMunicipality $municipality, string $class): RedirectResponse
    {
        $this->classes->deleteClass($this->user($request), $municipality, $class);

        return back()->with('status', 'Klasse gelöscht.');
    }

    /** @return array{name: string, postal_street: string|null, postal_locality: string|null} */
    private function schoolInput(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->string('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'postal_street' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F]/'],
            'postal_locality' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F]/'],
        ], [
            'postal_street.not_regex' => 'Bitte nur eine Zeile angeben.',
            'postal_locality.not_regex' => 'Bitte nur eine Zeile angeben.',
            'name.required' => 'Bitte den Namen des Schulhauses angeben.',
            'name.max' => 'Der Name ist zu lang (höchstens 120 Zeichen).',
        ]);

        return ['name' => (string) $data['name'], 'postal_street' => self::nullable($data['postal_street'] ?? null), 'postal_locality' => self::nullable($data['postal_locality'] ?? null)];
    }

    private static function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    /** @return array{0: string, 1: string} */
    private function classInput(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->string('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'school_id' => ['required', 'string', 'uuid'],
        ], [
            'name.required' => 'Bitte die Bezeichnung der Klasse angeben.',
            'name.max' => 'Die Bezeichnung ist zu lang (höchstens 40 Zeichen).',
            'school_id.required' => 'Bitte ein Schulhaus wählen.',
            'school_id.uuid' => 'Bitte ein Schulhaus wählen.',
        ]);

        return [(string) $data['name'], (string) $data['school_id']];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
