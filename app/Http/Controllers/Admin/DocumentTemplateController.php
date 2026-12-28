<?php

namespace App\Http\Controllers\Admin;

use App\Approvals\SchoolApprovals;
use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letters;
use App\Documents\MunicipalityAgreement;
use App\Documents\TemplateStore;
use App\Http\Controllers\Controller;
use App\Mail\MailSettingsChangedMail;
use App\Mail\Templates\MailTemplates;
use App\Models\DocumentTemplateVersion;
use App\Models\LetterTemplate;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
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
 * der Schlüssel (wie Mail-Vorlagen, Auflage 553). Dazu eigene Vorlagen anlegen, umbenennen und löschen (#640) und frühere
 * Fassungen ansehen, übernehmen und löschen (#642).
 */
class DocumentTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $documents = [];
        foreach (DocumentTemplateCatalog::all() as $key => $template) {
            $documents[] = [
                'key' => $key,
                'label' => $template['label'],
                'recipients' => $template['recipients'],
                'usage' => $template['usage'],
                'customized' => DocumentTemplates::customized($key),
                'open' => count(DocumentTemplates::openPoints(DocumentTemplates::text($key))),
                'own' => false,
                'letter' => DocumentTemplateCatalog::isLetter($key),
            ];
        }
        foreach (LetterTemplate::query()->orderBy('label')->get() as $own) {
            $documents[] = [
                'key' => $own->key(),
                'label' => $own->label,
                'recipients' => $own->recipients,
                'usage' => 'Übertritt › Korrespondenzvorlagen',
                'customized' => false,
                'open' => $own->openCount(),
                'own' => true,
                'letter' => true,
            ];
        }

        return Inertia::render('admin/mail/dokumente', [
            'documents' => $documents,
            'max' => ['label' => LetterTemplate::MAX_LABEL, 'recipients' => LetterTemplate::MAX_RECIPIENTS],
            'create' => $request->boolean('neu'),
        ]);
    }

    /** Eigene Vorlage anlegen (#640), leer oder als Kopie eines Briefs; danach geht es in den Vorlagen-Designer. */
    public function store(Request $request, TemplateStore $store): RedirectResponse
    {
        [$label, $recipients] = self::description($request);
        $source = (string) $request->input('source', '');
        if ($source !== '' && ! DocumentTemplateCatalog::isLetter($source)) {
            throw ValidationException::withMessages(['source' => 'Diese Vorlage lässt sich nicht kopieren.']);
        }
        $body = $source !== '' ? DocumentTemplates::text($source) : "{ort}, {datum}\n\n# {$label}\n\n[OFFEN: Text der Vorlage schreiben]\n\n{schule}";
        $template = $store->create($label, $recipients, $body);
        self::log($template, 'created');

        return redirect()->route('admin.mail.dokument', ['key' => $template->key()])->with('status', 'Vorlage angelegt.');
    }

    public function describe(Request $request, TemplateStore $store, string $key): RedirectResponse
    {
        $template = LetterTemplate::findByKey($key) ?? abort(404);
        [$label, $recipients] = self::description($request);
        $changed = $store->describe($template, $label, $recipients);
        if ($changed) {
            self::log($template, 'updated');
        }

        return redirect()->route('admin.mail.dokument', ['key' => $key])->with('status', $changed ? 'Angaben gespeichert.' : 'Keine Änderung.');
    }

    /** Nur eigene Vorlagen; die mitgelieferten gibt es hier nicht (404). */
    public function destroy(TemplateStore $store, string $key): RedirectResponse
    {
        $template = LetterTemplate::findByKey($key) ?? abort(404);
        $store->delete($template);
        self::log($template, 'deleted');

        return redirect()->route('admin.mail.dokumente')->with('status', 'Vorlage gelöscht.');
    }

    /** Text einer früheren Fassung und ihre Vorschau mit erfundenen Werten (#642). */
    public function version(string $key, string $version): JsonResponse
    {
        $template = DocumentTemplateCatalog::get($key) ?? abort(404);
        $body = self::findVersion($key, $version)->body;

        return response()->json(['body' => $body, 'blocks' => DocumentTemplates::blocks($body, DocumentTemplates::exampleValues($key), $template['signatures'])])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Frühere Fassung löschen, z. B. wenn versehentlich ein Name darin steht. Die geltende bleibt. */
    public function destroyVersion(TemplateStore $store, string $key, string $version): RedirectResponse
    {
        $entry = self::findVersion($key, $version);
        if ($entry->is($store->versions($key)->first())) {
            throw ValidationException::withMessages(['version' => 'Die geltende Fassung lässt sich nicht löschen.']);
        }
        $entry->delete();
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['document.template.version'], 'template' => $key, 'change' => 'deleted']);

        return redirect()->route('admin.mail.dokument', ['key' => $key])->with('status', 'Fassung gelöscht.');
    }

    private static function findVersion(string $key, string $version): DocumentTemplateVersion
    {
        return DocumentTemplateVersion::query()->where('template_key', $key)->find($version) ?? abort(404);
    }

    /** @return array{0: string, 1: string} Bezeichnung und Empfänger */
    private static function description(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:'.LetterTemplate::MAX_LABEL, 'not_regex:/[{}\[\]\r\n]/'],
            'recipients' => ['nullable', 'string', 'max:'.LetterTemplate::MAX_RECIPIENTS, 'not_regex:/[\r\n]/'],
        ], [
            'label.required' => 'Der Name fehlt.', 'label.max' => 'Höchstens :max Zeichen.', 'label.not_regex' => 'Ohne Klammern und Zeilenumbruch.',
            'recipients.max' => 'Höchstens :max Zeichen.', 'recipients.not_regex' => 'Ohne Zeilenumbruch.',
        ]);

        return [trim($data['label']), trim((string) ($data['recipients'] ?? ''))];
    }

    /** Nachweis ohne Text und Bezeichnung (Auflage 1753). */
    private static function log(LetterTemplate $template, string $change): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['document.template.own'], 'template' => $template->key(), 'change' => $change]);
        MailSettingsChangedMail::notify();
    }

    public function edit(Request $request, TemplateStore $store, string $key): Response
    {
        $template = DocumentTemplateCatalog::get($key) ?? abort(404);
        $letter = ! $template['signatures'];
        $own = LetterTemplate::findByKey($key) !== null;
        $body = DocumentTemplates::text($key);
        $versions = $store->versions($key);

        return Inertia::render('admin/mail/dokument', [
            'template' => [
                'key' => $key,
                'label' => $template['label'],
                'usage' => $template['usage'],
                'recipients' => $template['recipients'],
                'own' => $own,
                'body' => $body,
                'stamp' => TemplateStore::stamp($body),
                // eine eigene Vorlage hat kein mitgeliefertes Original
                'default_body' => $own ? null : $template['body'],
                'customized' => DocumentTemplates::customized($key),
                'max_body' => DocumentTemplates::MAX_BODY,
                'open' => DocumentTemplates::openPoints($body),
                'letter' => DocumentTemplateCatalog::isLetter($key),
                'sendable' => $template['signatures'],
                // Wortlaut braucht eine Bestätigung (#780): null = nein
                'approved' => SchoolApprovals::needsApproval($key) ? SchoolApprovals::templateApproved($key) : null,
            ],
            // ohne Person (Auflage 1756); die erste ist die geltende, wenn seither niemand am Weg vorbei gespeichert hat
            'versions' => array_values($versions->map(fn (DocumentTemplateVersion $version, int $index): array => [
                'id' => $version->id,
                'saved_at' => $version->created_at->toIso8601String(),
                'current' => $index === 0 && $version->body === $body,
            ])->all()),
            'keep_versions' => TemplateStore::KEEP_VERSIONS,
            'max' => ['label' => LetterTemplate::MAX_LABEL, 'recipients' => LetterTemplate::MAX_RECIPIENTS],
            'placeholders' => array_map(function (string $name) use ($letter): array {
                [$label, $example] = DocumentTemplateCatalog::describe($name, $letter);

                return [
                    'name' => $name, 'label' => $label, 'example' => $example,
                    'required' => ! $letter && $name === DocumentTemplateCatalog::SIGNATURES, 'bodyOnly' => false,
                    'group' => DocumentTemplateCatalog::group($name, $letter),
                ];
            }, DocumentTemplateCatalog::placeholders($key)),
            'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => 'dokumente', 'vorlage' => $key], absolute: false),
        ]);
    }

    public function update(Request $request, TemplateStore $store, string $key): RedirectResponse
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
        $stamp = $request->input('stamp');
        $changed = $store->save($key, $body, is_string($stamp) ? $stamp : null, (string) $request->user()?->getAuthIdentifier());
        $own = LetterTemplate::findByKey($key);
        if ($changed && $own !== null) {
            self::log($own, 'updated');
        } elseif ($changed) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => [DocumentTemplates::key($key)], 'document_template_changed' => true]);
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.dokument', ['key' => $key])->with('status', $changed ? 'Vorlage gespeichert.' : 'Keine Änderung.');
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
}
