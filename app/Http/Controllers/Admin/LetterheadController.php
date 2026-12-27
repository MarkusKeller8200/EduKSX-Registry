<?php

namespace App\Http\Controllers\Admin;

use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Documents\Letters;
use App\Documents\TemplateStore;
use App\Http\Controllers\Controller;
use App\Mail\MailSettingsChangedMail;
use App\Mail\Templates\MailTemplates;
use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Mail - Kommunikation › Dokumente › Briefpapier (#641, AD63): Absenderzeile, Fusszeile und Ränder aller
 * Dokumente. Recht `settings.write`, Ändern mit frischem zweitem Faktor (Route); im Sicherheitsprotokoll nur die Schlüssel.
 */
class LetterheadController extends Controller
{
    public function edit(Request $request, Settings $settings): Response
    {
        $margins = [];
        foreach (Letterhead::MARGINS as $side => [$label, $default, $min, $max]) {
            $margins[] = ['side' => $side, 'label' => $label, 'value' => $settings->int(Letterhead::margin($side)), 'default' => $default, 'min' => $min, 'max' => $max];
        }

        return Inertia::render('admin/mail/briefpapier', [
            // nicht «footer» auf oberster Ebene: so heisst die gemeinsame Fusszeile der Anwendung
            'texts' => ['sender' => $settings->string(Letterhead::SENDER), 'footer' => $settings->string(Letterhead::FOOTER)],
            'margins' => $margins,
            'max' => ['sender' => Letterhead::MAX_SENDER, 'footer' => Letterhead::MAX_FOOTER, 'lines' => Letterhead::FOOTER_LINES],
            'placeholders' => array_map(function (string $name): array {
                [$label, $example] = DocumentTemplateCatalog::describe($name);

                return ['name' => $name, 'label' => $label, 'example' => $example, 'required' => false, 'bodyOnly' => false, 'group' => 'Schule'];
            }, DocumentTemplateCatalog::COMMON),
            'logo_url' => route('admin.einstellungen', [], false).'#'.RegistrySettings::groupAnchor(RegistrySettings::GROUP_SCHOOL),
            'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => 'briefpapier'], absolute: false),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $rules = ['sender' => ['nullable', 'string', 'max:'.Letterhead::MAX_SENDER], 'footer' => ['nullable', 'string', 'max:'.Letterhead::MAX_FOOTER]];
        $names = ['sender' => 'Absenderzeile', 'footer' => 'Fusszeile'];
        foreach (Letterhead::MARGINS as $side => [$label, , $min, $max]) {
            $rules[$side] = ['required', 'integer', 'between:'.$min.','.$max];
            $names[$side] = $label;
        }
        $data = $request->validate($rules, [
            'between' => ':attribute: :min bis :max mm.', 'integer' => ':attribute: ganze Zahl in mm.', 'required' => ':attribute fehlt.', 'max' => ':attribute: höchstens :max Zeichen.',
        ], $names);
        $values = [];
        $errors = [];
        foreach (['sender' => [Letterhead::SENDER, 1], 'footer' => [Letterhead::FOOTER, Letterhead::FOOTER_LINES]] as $field => [$key, $lines]) {
            $text = trim(str_replace(["\r\n", "\r"], "\n", (string) ($data[$field] ?? '')));
            $unknown = MailTemplates::unknown($text, DocumentTemplateCatalog::COMMON);
            $error = match (true) {
                substr_count($text, "\n") >= $lines => $names[$field].': höchstens '.($lines === 1 ? 'eine Zeile.' : $lines.' Zeilen.'),
                $unknown !== [] => 'Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)).'.',
                DocumentTemplates::looseBraces($text) => 'Geschweifte Klammern sind nur für Platzhalter erlaubt.',
                default => null,
            };
            if ($error !== null) {
                $errors[$field] = $error;
            }
            $values[$key] = $text;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        foreach (array_keys(Letterhead::MARGINS) as $side) {
            $values[Letterhead::margin($side)] = (int) $data[$side];
        }
        $changed = DB::transaction(function () use ($settings, $values, $request): array {
            $changed = $settings->set($values, (string) $request->user()?->getAuthIdentifier());
            foreach (array_intersect($changed, [Letterhead::SENDER, Letterhead::FOOTER]) as $key) {
                TemplateStore::withoutText($key);
            }

            return $changed;
        });
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed]);
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.briefpapier')->with('status', $changed === [] ? 'Keine Änderung.' : 'Briefpapier gespeichert.');
    }

    /** Muster mit dem gespeicherten Briefpapier und erfundenen Angaben. */
    public function sample(Letters $letters): HttpResponse
    {
        return response($letters->example('terminplan'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="muster-briefpapier.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
