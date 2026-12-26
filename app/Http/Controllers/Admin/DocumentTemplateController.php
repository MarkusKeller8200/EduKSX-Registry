<?php

namespace App\Http\Controllers\Admin;

use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letters;
use App\Documents\MunicipalityAgreement;
use App\Http\Controllers\Controller;
use App\Mail\MailSettingsChangedMail;
use App\Mail\Templates\MailTemplates;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Mail - Kommunikation › Dokumente (#585, #579, AD46): Text der Dokumentvorlagen bearbeiten, Vorschau des
 * ungespeicherten Texts und als PDF, beides mit erfundenen Werten. Recht `settings.write`; Ändern mit frischem zweitem Faktor (Route), im Sicherheitsprotokoll nur
 * der Schlüssel (wie Mail-Vorlagen, Auflage 553).
 */
class DocumentTemplateController extends Controller
{
    public function index(Settings $settings): Response
    {
        $documents = [];
        foreach (DocumentTemplateCatalog::all() as $key => $template) {
            $documents[] = [
                'key' => $key,
                'label' => $template['label'],
                'recipients' => $template['recipients'],
                'usage' => $template['usage'],
                'customized' => $this->customized($settings, $key),
                'open' => count(DocumentTemplates::openPoints(DocumentTemplates::text($key))),
            ];
        }

        return Inertia::render('admin/mail/dokumente', ['documents' => $documents]);
    }

    public function edit(Request $request, Settings $settings, string $key): Response
    {
        $template = DocumentTemplateCatalog::get($key) ?? abort(404);
        $school = MailTemplates::schoolValues();
        $letter = ! $template['signatures'];

        return Inertia::render('admin/mail/dokument', [
            'template' => [
                'key' => $key,
                'label' => $template['label'],
                'usage' => $template['usage'],
                'body' => DocumentTemplates::text($key),
                'default_body' => $template['body'],
                'customized' => $this->customized($settings, $key),
                'max_body' => DocumentTemplates::MAX_BODY,
                'open' => DocumentTemplates::openPoints(DocumentTemplates::text($key)),
                'letter' => $letter,
            ],
            'placeholders' => array_map(function (string $name) use ($school, $letter): array {
                [$label, $example] = DocumentTemplateCatalog::describe($name, $letter);

                return [
                    'name' => $name, 'label' => $label, 'example' => ($school[$name] ?? '') !== '' ? $school[$name] : $example,
                    'required' => ! $letter && $name === DocumentTemplateCatalog::SIGNATURES, 'bodyOnly' => false,
                    'group' => DocumentTemplateCatalog::group($name, $letter),
                ];
            }, DocumentTemplateCatalog::placeholders($key)),
            'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => 'dokumente', 'vorlage' => $key], absolute: false),
        ]);
    }

    public function update(Request $request, Settings $settings, string $key): RedirectResponse
    {
        $template = DocumentTemplateCatalog::get($key) ?? abort(404);
        $body = trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('body', '')));
        $unknown = MailTemplates::unknown($body, DocumentTemplateCatalog::placeholders($key));
        $signatures = '{'.DocumentTemplateCatalog::SIGNATURES.'}';
        $error = match (true) {
            $body === '' => 'Der Text fehlt.',
            mb_strlen($body) > DocumentTemplates::MAX_BODY => 'Der Text ist zu lang (höchstens '.DocumentTemplates::MAX_BODY.' Zeichen).',
            $unknown !== [] => 'Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)).'.',
            DocumentTemplates::looseBraces($body) => 'Geschweifte Klammern gelten nur für Platzhalter aus der Liste, klein geschrieben.',
            DocumentTemplates::looseBrackets($body) => 'Eckige Klammern gelten nur für offene Punkte in der Form «[OFFEN: …]», jeweils mit Schlussklammer.',
            $template['signatures'] && (substr_count($body, $signatures) > 1 || (str_contains($body, $signatures) && preg_match('/^[ \t]*'.preg_quote($signatures, '/').'[ \t]*$/m', $body) !== 1)) => $signatures.' darf nur einmal vorkommen und muss allein auf einer Zeile stehen.',
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages(['body' => $error]);
        }
        $changed = $settings->set([DocumentTemplates::key($key) => $body], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'document_template_changed' => true]);
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.dokument', ['key' => $key])->with('status', $changed === [] ? 'Keine Änderung.' : 'Vorlage gespeichert.');
    }

    /**
     * Vorschau des ungespeicherten Texts als Blöcke mit erfundenen Werten; die Oberfläche setzt daraus nur Text, nie HTML.
     */
    public function draft(Request $request, string $key): JsonResponse
    {
        $template = DocumentTemplateCatalog::get($key) ?? abort(404);
        $body = mb_substr((string) $request->input('body', ''), 0, DocumentTemplates::MAX_BODY);

        return response()->json(['blocks' => DocumentTemplates::blocks($body, DocumentTemplates::exampleValues($key), $template['signatures'])])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Vorschau der gespeicherten Fassung als PDF. */
    public function preview(MunicipalityAgreement $agreement, Letters $letters, string $key): HttpResponse
    {
        DocumentTemplateCatalog::get($key) ?? abort(404);

        return response($key === DocumentTemplateCatalog::AGREEMENT ? $agreement->example() : $letters->example($key), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vorschau.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function customized(Settings $settings, string $key): bool
    {
        return $settings->source(DocumentTemplates::key($key)) === SettingSource::Administration;
    }
}
