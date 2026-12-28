<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingSchool;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\HouseForecast;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use App\Transition\RoundLock;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schulhausregeln je Einschulung (#223, Kontrollpunkt 1.5, mit Prognose, Kapazität und Farben #709), gleiche Rechte wie die
 * Einteilung (class_assignments.write und placement_decisions.read_sensitive, Route). Von den Kindern nur Anzahlen je
 * Primarschulhaus, keine Namen. Ändern nur mit class_assignments.manage_houses (#439, H3).
 */
class SecondaryHouseRuleController extends Controller
{
    /** Höchste geplante Klassengrösse; fängt Tippfehler ab, keine rechtliche Vorgabe */
    private const MAX_CLASS_SIZE = 40;

    public function index(Request $request, TransitionRound $round): Response
    {
        /** @var User $user */
        $user = $request->user();
        // Schulleitung: fremde Schulhäuser nur mit Gesamtzahl, ohne Wünsche und ohne fehlende Plätze je Abteilung (#439)
        $sight = HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive');
        $rules = SecondaryHouseRules::map($round);
        $forecast = HouseForecast::bySchool($round, $sight);
        $classes = HouseForecast::classes($round);
        $previous = SecondaryHouseRules::previousRound($round);
        $shortages = array_filter(HouseForecast::shortages($round), fn (string $house): bool => $sight->houses === null || in_array($house, $sight->houses, true), ARRAY_FILTER_USE_KEY);
        $none = ['open' => 0, 'assigned' => [], 'wishes' => []];

        return Inertia::render('verwaltung/runden/schulhaus-regeln', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value, 'lock_version' => $round->lock_version],
            'schools' => SecondaryHouseRules::schools($round)->map(fn (SendingSchool $school): array => [
                'id' => $school->id,
                'name' => $school->name,
                'municipality' => $school->municipality->name,
                'house_id' => $rules[$school->id] ?? null,
                ...self::counts($forecast[$school->id] ?? $none),
            ])->values()->all(),
            // Kinder ohne Primarklasse: ohne Regel, nur in der Prognose
            'without_school' => self::counts($forecast[HouseForecast::NO_SCHOOL] ?? $none),
            'houses' => SecondarySchoolHouse::query()->ordered()->get()->map(fn (SecondarySchoolHouse $house): array => [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
                'color' => $house->color ?? SecondarySchoolHouse::COLORS[0],
                'lock_version' => $house->lock_version,
                'classes' => self::classCounts($classes[$house->id] ?? HouseForecast::NO_CLASSES),
                'shortages' => (object) ($shortages[$house->id] ?? []),
            ])->values()->all(),
            // Schulleitung: übrige Kinder nur als Gesamtzahl je Sek-Schulhaus (Auflage 2170)
            'elsewhere' => $sight->limited() ? (object) HouseForecast::elsewhere($round, $sight) : null,
            'divisions' => HouseForecast::divisions($round, $classes),
            'class_sizes' => (object) ($round->planned_class_sizes ?? []),
            'can_manage' => AccountRights::has($user, HouseScope::MANAGE),
            'previous' => $previous === null ? null : ['name' => $previous->name, 'rules' => (object) SecondaryHouseRules::map($previous)],
        ]);
    }

    /**
     * Leere Listen als Objekt, damit die Seite immer eine Zuordnung Schulhaus → Anzahl erhält.
     *
     * @param  array{open: int, assigned: array<string, int>, wishes: array<string, int>}  $counts
     * @return array{open: int, assigned: object, wishes: object}
     */
    private static function counts(array $counts): array
    {
        return ['open' => $counts['open'], 'assigned' => (object) $counts['assigned'], 'wishes' => (object) $counts['wishes']];
    }

    /** Geplante Klassengrösse je Abteilung (#709); leere Felder entfernen die Angabe. */
    public function classSizes(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'sizes');
        $keys = [...HouseForecast::divisions($round, HouseForecast::classes($round)), HouseForecast::MIXED];
        $data = $request->validate([
            'sizes' => ['present', 'array:'.implode(',', $keys)],
            'lock_version' => ['required', 'integer', 'min:0'],
            'sizes.*' => ['nullable', 'integer', 'between:1,'.self::MAX_CLASS_SIZE],
        ], ['sizes.*' => 'Bitte eine ganze Zahl von 1 bis '.self::MAX_CLASS_SIZE.' eingeben oder das Feld leer lassen.']);
        $sizes = [];
        foreach ($keys as $key) {
            if (isset($data['sizes'][$key])) {
                $sizes[$key] = (int) $data['sizes'][$key];
            }
        }
        try {
            $round->assertLockVersion($data['lock_version']);
            $round->forceFill(['planned_class_sizes' => $sizes === [] ? null : $sizes])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => SecondarySchoolController::STALE]);
        }

        return back()->with('status', 'Klassengrössen gespeichert.');
    }

    /** Farbe eines Schulhauses (#709); gilt für alle Einschulungen. */
    public function color(Request $request, SecondarySchoolHouse $house): RedirectResponse
    {
        $data = $request->validate([
            'color' => ['required', Rule::in(SecondarySchoolHouse::COLORS)],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        try {
            $house->assertLockVersion($data['lock_version']);
            $house->forceFill(['color' => $data['color']])->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => SecondarySchoolController::STALE]);
        }
        SecurityLog::record('class_assignment.house_updated', Organization::id(), ['house_id' => $house->id]);

        return back()->with('status', 'Farbe gespeichert.');
    }

    public function update(Request $request, TransitionRound $round, SecondaryHouseRules $service): RedirectResponse
    {
        $data = $request->validate([
            'rules' => ['present', 'array', 'max:500'],
            'rules.*' => ['nullable', 'uuid'],
        ]);
        $rules = [];
        foreach ((array) $data['rules'] as $key => $value) {
            if (! is_string($key) || preg_match('/^[0-9a-f-]{36}$/', $key) !== 1) {
                return back()->withErrors(['rules' => 'Ungültige Angaben.']);
            }
            $rules[$key] = is_string($value) ? $value : null;
        }
        $changed = $service->save($round, $rules);

        return back()->with('status', $changed === 0 ? 'Keine Änderung.' : ($changed === 1 ? '1 Regel geändert.' : $changed.' Regeln geändert.'));
    }

    /**
     * @param  array{count: int, own_seats: int, by_size: array<string, int>}  $classes
     * @return array{count: int, own_seats: int, by_size: object}
     */
    private static function classCounts(array $classes): array
    {
        return ['by_size' => (object) $classes['by_size']] + $classes;
    }
}
