<?php

namespace App\Http\Controllers\Admin;

use App\Auth\TwoFactor;
use App\Documents\DocumentDocx;
use App\Documents\OperatingContractDocument;
use App\Documents\OperatingContractFields;
use App\Http\Controllers\Controller;
use App\Mail\Templates\MailTemplates;
use App\Models\OperatingContract;
use App\Models\OperatingContractPerson;
use App\Support\Organization;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Betriebsvertrag (#1061, AD122, Auflagen 2660–2665): Angaben zum Vertrag über das Bearbeiten im Auftrag und das fertige
 * Dokument. Rechte `settings.write` und `users.manage` (nur die ganze Administration, nicht die Technik allein), Ändern mit frischem zweitem Faktor (Route); im Sicherheitsprotokoll nur Feldnamen.
 */
class OperatingContractController extends Controller
{
    private const STALE = 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden.';

    public function show(Request $request): Response
    {
        $contract = OperatingContractDocument::contract();
        $people = OperatingContractDocument::people();
        $school = MailTemplates::schoolValues();
        $fields = [];
        foreach (OperatingContractFields::FIELDS as $key => $field) {
            $fields[] = ['key' => $key, 'section' => $field['section'], 'label' => $field['label'], 'hint' => $field['hint'], 'type' => $field['type'], 'max' => $field['max'], 'example' => $field['example']];
        }

        return Inertia::render('admin/vertrag', [
            'sections' => OperatingContractFields::SECTIONS,
            'fields' => $fields,
            'values' => OperatingContractDocument::details($contract),
            'providers' => $contract->providers,
            'ends_on' => $contract->ends_on?->toDateString() ?? '',
            // -1 = noch nichts gespeichert; das erste Speichern legt Stand 0 an
            'lock_version' => $contract->exists ? $contract->lock_version : -1,
            'people' => array_map(fn (string $task): array => [
                'task' => $task,
                'label' => OperatingContractPerson::TASKS[$task][0],
                'hint' => OperatingContractPerson::TASKS[$task][1],
                'has_phone' => OperatingContractPerson::TASKS[$task][2],
                'name' => $people[$task]->name ?? '',
                'phone' => $people[$task]->phone ?? '',
            ], array_keys(OperatingContractPerson::TASKS)),
            'school' => ['name' => $school['schule'], 'street' => $school['strasse'], 'locality' => $school['plz_ort']],
            'problems' => OperatingContractDocument::problems(),
            'saved' => $contract->exists,
            'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
            'step_up_url' => route('admin.vertrag.step-up', absolute: false),
        ]);
    }

    /** Rückfall der erneuten Bestätigung: danach zurück zur Seite. */
    public function stepUp(): RedirectResponse
    {
        return redirect()->route('admin.vertrag');
    }

    public function update(Request $request): RedirectResponse
    {
        [$details, $people, $providers, $endsOn] = $this->validated($request);
        try {
            $changed = DB::transaction(fn (): array => $this->save($details, $people, $providers, $endsOn, $request->input('lock_version')));
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['contract' => self::STALE]);
        }
        if ($changed !== []) {
            SecurityLog::record('operating_contract.updated', Organization::id(), ['fields' => $changed]);
        }

        return redirect()->route('admin.vertrag')->with('status', $changed === [] ? 'Keine Änderung.' : 'Angaben gespeichert.');
    }

    public function document(Request $request, OperatingContractDocument $document, string $format): HttpResponse
    {
        $preview = $request->boolean('vorschau') && $format === 'pdf';
        $bytes = $document->bytes($format);
        SecurityLog::record('operating_contract.downloaded', Organization::id(), ['format' => $format, 'preview' => $preview]);

        return response($bytes, 200, [
            'Content-Type' => $format === 'docx' ? DocumentDocx::MIME : 'application/pdf',
            'Content-Disposition' => ($preview ? 'inline' : 'attachment').'; filename="'.OperatingContractDocument::filename($format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  array<string, string>  $details
     * @param  array<string, array{name: string, phone: string}>  $people
     * @return list<string> geänderte Felder, nie Werte
     */
    private function save(array $details, array $people, string $providers, ?string $endsOn, mixed $version): array
    {
        $contract = OperatingContractDocument::contract();
        if ($contract->exists) {
            $contract->assertLockVersion($version);
        } elseif ((int) $version !== -1) {
            throw new StaleModel($contract);
        }
        $changed = array_values(array_filter(array_keys($details), fn (string $key): bool => ($contract->details[$key] ?? '') !== $details[$key]));
        if (! $contract->exists || $contract->providers !== $providers) {
            $changed[] = 'providers';
        }
        if ($contract->ends_on?->toDateString() !== $endsOn) {
            $changed[] = 'ends_on';
        }
        $stored = OperatingContractDocument::people();
        foreach ($people as $task => $person) {
            $record = $stored[$task] ?? null;
            $phone = $person['phone'] !== '' ? $person['phone'] : null;
            if ($person['name'] === '') {
                if ($record !== null) {
                    $record->delete();
                    $changed[] = 'people.'.$task;
                }
            } elseif ($record === null) {
                OperatingContractPerson::query()->create(['task' => $task, 'name' => $person['name'], 'phone' => $phone]);
                $changed[] = 'people.'.$task;
            } elseif ($record->name !== $person['name'] || $record->phone !== $phone) {
                $record->fill(['name' => $person['name'], 'phone' => $phone])->save();
                $changed[] = 'people.'.$task;
            }
        }
        if ($changed !== []) {
            // auch nur geänderte Personen erhöhen den Stand: Ein zweites offenes Fenster überschreibt sie so nicht
            $contract->fill(['details' => $details, 'providers' => $providers, 'ends_on' => $endsOn]);
            if ($contract->exists && ! $contract->isDirty()) {
                $contract->lock_version++;
            }
            $contract->save();
        }

        return $changed;
    }

    /** @return array{0: array<string, string>, 1: array<string, array{name: string, phone: string}>, 2: string, 3: string|null} */
    private function validated(Request $request): array
    {
        $rules = ['providers' => ['required', Rule::in([OperatingContract::SCHOOL, OperatingContract::COMPANY])], 'ends_on' => ['nullable', 'date_format:Y-m-d'], 'lock_version' => ['required', 'integer', 'min:-1']];
        $names = ['providers' => 'Technische Dienstleister', 'ends_on' => 'Ende des Vertrags'];
        foreach (OperatingContractFields::FIELDS as $key => $field) {
            $rules['details.'.$key] = match ($field['type']) {
                OperatingContractFields::NUMBER => ['nullable', 'integer', 'between:1,365'],
                default => ['nullable', 'string', 'max:'.$field['max']],
            };
            $names['details.'.$key] = $field['label'];
        }
        foreach (OperatingContractPerson::TASKS as $task => [$label]) {
            $rules["people.{$task}.name"] = ['nullable', 'string', 'max:100', "required_with:people.{$task}.phone"];
            $rules["people.{$task}.phone"] = ['nullable', 'string', 'max:40'];
            $names["people.{$task}.name"] = $label;
            $names["people.{$task}.phone"] = $label.', Telefon';
        }
        $data = $request->validate($rules, [
            'max' => ':attribute: höchstens :max Zeichen.', 'between' => ':attribute: :min bis :max.', 'integer' => ':attribute: ganze Zahl.',
            'date_format' => 'Bitte ein gültiges Datum angeben.', 'required_with' => 'Zur Telefonnummer fehlt der Name.', 'required' => ':attribute fehlt.',
        ], $names);

        $details = [];
        $errors = [];
        foreach (OperatingContractFields::FIELDS as $key => $field) {
            $value = trim(str_replace(["\r\n", "\r"], "\n", (string) ($data['details'][$key] ?? '')));
            if ($field['type'] !== OperatingContractFields::LINES) {
                $value = (string) preg_replace('/\s+/u', ' ', $value);
            }
            if ($field['type'] === OperatingContractFields::MONEY && $value !== '') {
                $money = OperatingContractFields::money($value);
                if ($money === null) {
                    $errors['details.'.$key] = 'Bitte einen Betrag in Franken angeben, z. B. 1’500 oder 12.50.';
                }
                $value = (string) $money;
            }
            $details[$key] = $value;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $people = [];
        foreach (OperatingContractPerson::TASKS as $task => [, , $hasPhone]) {
            $people[$task] = [
                'name' => trim((string) preg_replace('/\s+/u', ' ', (string) ($data['people'][$task]['name'] ?? ''))),
                'phone' => $hasPhone ? trim((string) ($data['people'][$task]['phone'] ?? '')) : '',
            ];
        }

        return [$details, $people, (string) $data['providers'], ($data['ends_on'] ?? null) !== null ? (string) $data['ends_on'] : null];
    }
}
