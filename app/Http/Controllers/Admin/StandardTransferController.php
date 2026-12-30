<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Standards\StandardFile;
use App\Standards\StandardTransfer;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormExample;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Standardwerte, als Datei ausgeben und einlesen (#963, Auflagen 2358–2361). Recht `settings.write`, für
 * Übertrittsformulare zusätzlich `transition_rounds.write`; Ausgeben und Übernehmen mit frischem zweitem Faktor (Route). Der Browser
 * schickt die Datei zum Prüfen und nochmals zum Übernehmen: Auf dem Server bleibt sie nie liegen.
 */
class StandardTransferController extends Controller
{
    private const FILE = ['content' => ['required', 'string']];

    private const NO_FILE = ['content' => 'Bitte eine Datei wählen.'];

    public function export(Request $request, StandardTransfer $transfer): Response
    {
        return Inertia::render('admin/standardwerte-ausgeben', ['sections' => StandardTransfer::sections(), 'items' => $transfer->exportable(self::forms($request))]);
    }

    public function download(Request $request, StandardTransfer $transfer): HttpResponse
    {
        $data = $request->validate(self::choice('items') + ['confirmed' => ['boolean'], 'pictures_confirmed' => ['boolean']], ['items' => 'Bitte mindestens einen Eintrag wählen.']);
        $file = $transfer->export(array_column($data['items'], 'stamp', 'id'), self::forms($request), $request->boolean('confirmed'), $request->boolean('pictures_confirmed'));

        return new HttpResponse($file, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="standardwerte-'.now()->toDateString().'.json"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function import(): Response
    {
        return Inertia::render('admin/standardwerte-einlesen', ['sections' => StandardTransfer::sections(), 'max_bytes' => StandardFile::MAX_BYTES]);
    }

    /** Was die Datei bewirken würde; speichert nichts. */
    public function check(Request $request, StandardTransfer $transfer): JsonResponse
    {
        $data = $request->validate(self::FILE, self::NO_FILE);
        $preview = $transfer->preview($data['content'], self::forms($request));
        $preview['items'] = array_map(fn (array $entry): array => array_diff_key($entry, ['value' => true]), $preview['items']);

        return response()->json($preview)->header('Cache-Control', 'no-store, private');
    }

    /** Übertrittsformular aus der Datei mit erfundenen Angaben */
    public function preview(Request $request, StandardTransfer $transfer, FormsV8 $forms): HttpResponse
    {
        $data = $request->validate(self::FILE + ['item' => ['required', 'string', 'max:100']], self::NO_FILE);
        $entry = $transfer->preview($data['content'], self::forms($request), $data['item'])['items'][0] ?? null;
        abort_unless($entry !== null && $entry['section'] === StandardTransfer::FORMS && $entry['value'] !== null, 404);
        ['document' => $document, 'background' => $background, 'layout' => $layout] = $entry['value'];
        $layouts = FormLayout::layouts($document, $layout);

        return new HttpResponse($forms->exampleBytes($background === null ? $layouts : FormTemplates::onBackground($layouts, fn (): string => $background), FormExample::values($document), FormExample::CODE), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Vorschau.pdf"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, StandardTransfer $transfer): RedirectResponse
    {
        $data = $request->validate(self::FILE + self::choice('take') + ['pictures_confirmed' => ['boolean']], self::NO_FILE + ['take' => 'Bitte mindestens einen Eintrag wählen.']);
        ['changed' => $changed, 'drafts' => $drafts] = $transfer->import($data['content'], array_column($data['take'], 'stamp', 'id'), self::forms($request), (string) $request->user()?->getAuthIdentifier(), $request->boolean('pictures_confirmed'));
        $parts = array_filter([
            $changed > 0 ? ($changed === 1 ? '1 Eintrag übernommen.' : "{$changed} Einträge übernommen.") : null,
            $drafts > 0 ? ($drafts === 1 ? '1 Übertrittsformular als Entwurf übernommen.' : "{$drafts} Übertrittsformulare als Entwurf übernommen.").' Es gilt erst nach der Freigabe unter «Übertritt › Übertrittsformulare».' : null,
        ]);

        return redirect()->route('admin.standardwerte')->with('status', implode(' ', $parts) ?: 'Keine Änderung.');
    }

    /** @return array<string, list<string>> */
    private static function choice(string $field): array
    {
        return [$field => ['required', 'array', 'list'], $field.'.*.id' => ['required', 'string', 'distinct', 'max:100'], $field.'.*.stamp' => ['required', 'string', 'size:64']];
    }

    private static function forms(Request $request): bool
    {
        return AccountRights::granted($request->user(), 'transition_rounds.write');
    }
}
