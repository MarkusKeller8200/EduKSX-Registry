<?php

namespace App\Http\Controllers\Admin;

use App\Approvals\SchoolApprovals;
use App\Auth\TwoFactor;
use App\Documents\DocumentDocx;
use App\Documents\PriorCheckDocument;
use App\Documents\PriorCheckFields;
use App\Http\Controllers\Controller;
use App\Models\PriorCheck;
use App\Support\Organization;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Vorabkontrolle (#1070, AD123, Auflage 2670): Angaben zur Datenschutz-Folgenabschätzung und das fertige Dokument. Rechte und
 * zweiter Faktor wie beim Betriebsvertrag; im Sicherheitsprotokoll nur Feldnamen.
 */
class PriorCheckController extends Controller
{
    private const STALE = 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden.';

    public function show(Request $request): Response
    {
        $check = PriorCheck::current();
        $fields = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $options = PriorCheckFields::CHOICES[$field['type']] ?? [];
            $fields[] = [
                'key' => $key, 'section' => $field['section'], 'label' => $field['label'], 'hint' => $field['hint'], 'type' => $field['type'], 'max' => $field['max'],
                'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($options), $options),
            ];
        }
        $values = PriorCheckDocument::values();

        return Inertia::render('admin/vorabkontrolle', [
            'sections' => PriorCheckFields::SECTIONS,
            'fields' => $fields,
            'values' => PriorCheckDocument::details($check),
            'lock_version' => $check->lock_version,
            'known' => [
                ['label' => 'Schule', 'value' => $values['schule']],
                ['label' => 'Trägerschaft und Firma (Betriebsvertrag)', 'value' => implode(', ', array_filter([$values['traegerschaft'], $values['firma']]))],
                ['label' => 'Primarschulgemeinden', 'value' => $values['vk_gemeinden']],
            ],
            'problems' => PriorCheckDocument::problems(),
            'saved' => $check->details !== null,
            // gilt schon eine Bestätigung, verfällt sie mit einer anderen Auswahl
            'confirmed' => SchoolApprovals::valid(SchoolApprovals::PRIOR_CHECK) !== null || SchoolApprovals::valid(SchoolApprovals::CONDITIONS_MET) !== null,
            'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
            'step_up_url' => route('admin.vorabkontrolle.step-up', absolute: false),
        ]);
    }

    /** Rückfall der erneuten Bestätigung: danach zurück zur Seite. */
    public function stepUp(): RedirectResponse
    {
        return redirect()->route('admin.vorabkontrolle');
    }

    public function update(Request $request): RedirectResponse
    {
        $details = $this->validated($request);
        try {
            $changed = DB::transaction(function () use ($details, $request): array {
                $check = PriorCheck::current();
                $check->assertLockVersion($request->input('lock_version'));
                $changed = array_values(array_filter(array_keys($details), fn (string $key): bool => ($check->details[$key] ?? null) !== $details[$key]));
                if ($changed !== []) {
                    $check->fill(['details' => $details])->save();
                }

                return $changed;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['check' => self::STALE]);
        }
        if ($changed !== []) {
            SecurityLog::record('prior_check.updated', Organization::id(), ['fields' => $changed]);
        }

        return redirect()->route('admin.vorabkontrolle')->with('status', $changed === [] ? 'Keine Änderung.' : 'Angaben gespeichert.');
    }

    public function document(Request $request, PriorCheckDocument $document, string $format): HttpResponse
    {
        $preview = $request->boolean('vorschau') && $format === 'pdf';
        $bytes = $document->bytes($format);
        SecurityLog::record('prior_check.downloaded', Organization::id(), ['format' => $format, 'preview' => $preview]);

        return response($bytes, 200, [
            'Content-Type' => $format === 'docx' ? DocumentDocx::MIME : 'application/pdf',
            'Content-Disposition' => ($preview ? 'inline' : 'attachment').'; filename="'.PriorCheckDocument::filename($format).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @return array<string, string> */
    private function validated(Request $request): array
    {
        $rules = ['lock_version' => ['required', 'integer', 'min:0']];
        $names = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $choices = PriorCheckFields::CHOICES[$field['type']] ?? null;
            $rules['details.'.$key] = $choices !== null ? ['nullable', Rule::in(array_keys($choices))] : ['nullable', 'string', 'max:'.$field['max']];
            $names['details.'.$key] = $field['label'];
        }
        $data = $request->validate($rules, ['max' => ':attribute: höchstens :max Zeichen.', 'in' => ':attribute: Bitte eine Auswahl treffen.', 'required' => ':attribute fehlt.'], $names);
        $details = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $value = trim(str_replace(["\r\n", "\r"], "\n", (string) ($data['details'][$key] ?? '')));
            $details[$key] = $field['type'] === PriorCheckFields::LINES ? $value : (string) preg_replace('/\s+/u', ' ', $value);
        }

        return $details;
    }
}
