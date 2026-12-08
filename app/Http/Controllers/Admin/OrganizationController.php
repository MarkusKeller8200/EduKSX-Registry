<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Http\Controllers\Controller;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Statistics\SmallCounts;
use App\Support\Organization;
use App\Transition\CurrentRound;
use App\Transition\Import\ImportFields;
use App\Transition\MunicipalityCounts;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Primarschulgemeinden = Kreisgemeinden (AD15) (#44, Stories A12, A14; KONZEPT-ADMIN
 * AD14, AD15, Auflage 97). Lesen und Schreiben mit `organizations.write` (die Schulleitung braucht die Liste nicht).
 * Nur Funktionsadressen, Vereinbarung nur ja/nein mit Datum und Ablageort, Import-Profil nur Spaltennamen; Zahlen der
 * aktuellen Einschulung ohne Namen. Historie über data_changes (Modell). Löschen nur ohne Schulen und Importe.
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly AccountAdministration $accounts) {}

    public function index(): Response
    {
        $round = CurrentRound::find();
        $counts = $round !== null ? MunicipalityCounts::forRound($round) : ['classes' => [], 'students' => [], 'not_entering' => []];
        $lastImports = ImportRun::query()->selectRaw('sending_municipality_id, max(created_at) as last_at')
            ->groupBy('sending_municipality_id')->pluck('last_at', 'sending_municipality_id');

        $rows = SendingMunicipality::query()->withCount('schools')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (SendingMunicipality $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'schools_count' => (int) $m->getAttribute('schools_count'),
                'classes_count' => $counts['classes'][$m->id] ?? 0,
                // Kinder sind Personen: Kleinzahlregel (#55), kein Total auf dieser Seite
                'students_count' => SmallCounts::value($counts['students'][$m->id] ?? 0),
                'last_import_on' => isset($lastImports[$m->id]) ? substr((string) $lastImports[$m->id], 0, 10) : null,
                'has_agreement' => $m->has_agreement,
                'archived' => $m->archived_at !== null,
            ])->values()->all();

        return Inertia::render('admin/organisationen/index', [
            'municipalities' => $rows,
            'roundName' => $round?->name,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('sending_municipalities', 'name')->where('organization_id', Organization::id())],
        ], ['name.unique' => 'Diese Gemeinde besteht schon.']);
        $municipality = SendingMunicipality::query()->create(['name' => trim((string) $data['name'])]);

        return redirect()->route('admin.primarschulgemeinden.show', $municipality)->with('status', 'Gemeinde angelegt.');
    }

    public function show(SendingMunicipality $municipality): Response
    {
        $profile = $municipality->import_column_map ?? [];
        $fields = [];
        foreach (ImportFields::FIELDS as $key => $field) {
            $fields[] = [
                'key' => $key,
                'label' => $field['label'],
                'group' => ImportFields::GROUPS[$field['group']],
                'column' => isset($profile[$key]) ? (string) $profile[$key] : '',
            ];
        }

        return Inertia::render('admin/organisationen/show', [
            'municipality' => [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'contact_email' => $municipality->contact_email ?? '',
                'contact_phone' => $municipality->contact_phone ?? '',
                'has_agreement' => $municipality->has_agreement,
                'agreement_signed_on' => $municipality->agreement_signed_on?->toDateString() ?? '',
                'agreement_location' => $municipality->agreement_location ?? '',
                'platform_id' => $municipality->platform_id ?? '',
                'archived' => $municipality->archived_at !== null,
                'sort_order' => $municipality->sort_order,
                'lock_version' => $municipality->lock_version,
                'can_delete' => ! $this->inUse($municipality),
            ],
            'profile' => $fields,
        ]);
    }

    public function update(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('sending_municipalities', 'name')
                ->where('organization_id', Organization::id())->ignore($municipality->id)],
            'contact_email' => ['nullable', 'string', 'email', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\/.\-]{3,40}$/'],
            'has_agreement' => ['required', 'boolean'],
            'agreement_signed_on' => ['nullable', 'date', 'required_if:has_agreement,true,1', 'before_or_equal:today'],
            'agreement_location' => ['nullable', 'string', 'max:200'],
            'platform_id' => ['nullable', 'uuid'],
            'archived' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'between:0,9999'],
            'lock_version' => ['required', 'integer'],
        ], [
            'contact_phone.regex' => 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.',
            'agreement_signed_on.required_if' => 'Bitte das Datum der Vereinbarung angeben.',
        ]);
        $agreement = (bool) $data['has_agreement'];
        $archiving = (bool) $data['archived'] && $municipality->archived_at === null;

        $this->save($municipality, (int) $data['lock_version'], [
            'name' => trim((string) $data['name']),
            'contact_email' => self::nullable($data['contact_email'] ?? null),
            'contact_phone' => self::nullable($data['contact_phone'] ?? null),
            'has_agreement' => $agreement,
            'agreement_signed_on' => $agreement ? ($data['agreement_signed_on'] ?? null) : null,
            'agreement_location' => $agreement ? self::nullable($data['agreement_location'] ?? null) : null,
            'platform_id' => self::nullable($data['platform_id'] ?? null),
            'archived_at' => (bool) $data['archived'] ? ($municipality->archived_at ?? now()) : null,
            'sort_order' => (int) $data['sort_order'],
        ]);
        if ($archiving) {
            $this->disablePrimaryOffices($request, $municipality);
        }

        return back()->with('status', 'Gemeinde gespeichert.');
    }

    /** Import-Profil: nur bekannte Zielfelder und Spaltennamen (keine Werte, Auflage 97). */
    public function profile(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $data = $request->validate([
            'columns' => ['present', 'array'],
            'columns.*' => ['nullable', 'string', 'max:120'],
            'lock_version' => ['required', 'integer'],
        ]);
        $profile = [];
        foreach ((array) $data['columns'] as $key => $column) {
            $column = trim((string) $column);
            if ($column !== '' && isset(ImportFields::FIELDS[(string) $key])) {
                $profile[(string) $key] = $column;
            }
        }
        $this->save($municipality, (int) $data['lock_version'], ['import_column_map' => $profile === [] ? null : $profile]);

        return back()->with('status', 'Import-Profil gespeichert.');
    }

    public function destroy(SendingMunicipality $municipality): RedirectResponse
    {
        if ($this->inUse($municipality)) {
            throw ValidationException::withMessages(['municipality' => 'Die Gemeinde hat Schulen, Importe, Lieferaufträge oder Konten der Schulverwaltung und lässt sich nicht löschen. Archivieren Sie sie stattdessen.']);
        }
        $municipality->delete();

        return redirect()->route('admin.primarschulgemeinden.index')->with('status', 'Gemeinde gelöscht.');
    }

    private function inUse(SendingMunicipality $municipality): bool
    {
        return $municipality->schools()->exists() || $municipality->importRuns()->exists()
            || MunicipalityDelivery::query()->where('sending_municipality_id', $municipality->id)->exists()
            || User::query()->where('sending_municipality_id', $municipality->id)->exists();
    }

    /** Archivieren sperrt die Konten der Schulverwaltung der Gemeinde (#111, Auflage 258). */
    private function disablePrimaryOffices(Request $request, SendingMunicipality $municipality): void
    {
        $actor = $request->user();
        $users = User::query()->where('sending_municipality_id', $municipality->id)->whereNull('disabled_at')->get();
        foreach ($users as $user) {
            $user->forceFill(['disabled_at' => now()])->save();
            $this->accounts->endSessions($user);
            LocalLogin::log('account.disabled', $user->organization_id, new Actor('user', $actor instanceof User ? $actor->id : $user->id), [
                'user_id' => $user->id, 'via' => 'municipality_archived',
            ]);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function save(SendingMunicipality $municipality, int $lockVersion, array $values): void
    {
        try {
            $municipality->assertLockVersion($lockVersion);
            $municipality->forceFill($values)->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Gemeinde wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    private static function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
