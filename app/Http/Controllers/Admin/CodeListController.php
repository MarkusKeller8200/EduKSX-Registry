<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardSettings;
use App\Support\CodeList;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Länder und Sprachen (#965, Auflage 2366): Einträge ergänzen, Schreibweisen ändern, ausblenden, einzeln zurückstellen.
 * Recht `settings.write`, Änderungen mit frischem zweitem Faktor (Route). Gespeichert wird die ganze Liste als Einstellung; die ganze
 * Liste zurückstellen, vergleichen und weitergeben geht unter «Standardwerte».
 */
class CodeListController extends Controller
{
    /** Teil der Adresse → Einstellung */
    public const PATHS = ['laender' => CodeList::COUNTRIES, 'sprachen' => CodeList::LANGUAGES];

    public function index(Settings $settings): Response
    {
        $lists = [];
        foreach (self::PATHS as $path => $key) {
            $standard = CodeList::parse((string) $settings->definition($key)->defaultValue());
            $lists[] = [
                'path' => $path, 'label' => CodeList::LISTS[$key][0], 'form' => CodeList::LISTS[$key][3], 'locked' => $settings->locked($key) !== null, 'compare' => "/admin/standardwerte/vergleich/{$key}",
                'entries' => array_values(array_map(fn (array $entry): array => $entry + [
                    'state' => match (true) {
                        ! isset($standard[$entry['code']]) => 'own',
                        $standard[$entry['code']] !== $entry => 'changed',
                        default => 'standard',
                    },
                ], CodeList::entries($key))),
            ];
        }

        return Inertia::render('admin/listen', ['lists' => $lists, 'max' => ['name' => CodeList::MAX_NAME, 'also' => CodeList::MAX_ALSO]]);
    }

    public function store(Request $request, Settings $settings, StandardSettings $standards, string $list): RedirectResponse
    {
        /** @var array{code: string, name: string, also?: list<string>|null, hidden: bool, new: bool} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:'.CodeList::LISTS[self::PATHS[$list]][2]],
            'name' => ['required', 'string', 'max:'.CodeList::MAX_NAME, 'not_regex:/[,\n]|\(ausgeblendet\)$/'],
            'also' => ['nullable', 'array', 'list', 'max:'.CodeList::MAX_ALSO],
            'also.*' => ['required', 'string', 'distinct:ignore_case', 'max:'.CodeList::MAX_NAME, 'not_regex:/[,\n]|\(ausgeblendet\)$/'],
            'hidden' => ['required', 'boolean'],
            'new' => ['required', 'boolean'],
        ], [
            'code' => 'Kürzel: '.CodeList::LISTS[self::PATHS[$list]][3].'.', 'name' => 'Bitte einen Namen eingeben, höchstens '.CodeList::MAX_NAME.' Zeichen.',
            'also' => 'Höchstens '.CodeList::MAX_ALSO.' weitere Schreibweisen.', 'also.*' => 'Schreibweisen: je höchstens '.CodeList::MAX_NAME.' Zeichen, keine doppelt.',
        ]);
        $entries = CodeList::entries(self::PATHS[$list]);
        if ($request->boolean('new') === isset($entries[$data['code']])) {
            throw ValidationException::withMessages(['code' => $request->boolean('new') ? 'Dieses Kürzel gibt es schon.' : 'Diesen Eintrag gibt es nicht mehr. Bitte die Seite neu laden.']);
        }
        $entries[$data['code']] = ['code' => $data['code'], 'name' => trim($data['name']), 'also' => array_map(trim(...), $data['also'] ?? []), 'hidden' => $request->boolean('hidden')];

        return $this->save($request, $settings, $standards, self::PATHS[$list], $entries, 'Eintrag gespeichert.', $data['code']);
    }

    /** Einen Eintrag des Standards zurückstellen */
    public function reset(Request $request, Settings $settings, StandardSettings $standards, string $list, string $code): RedirectResponse
    {
        $key = self::PATHS[$list];
        $standard = CodeList::parse((string) $settings->definition($key)->defaultValue())[$code] ?? abort(404);

        return $this->save($request, $settings, $standards, $key, [$code => $standard] + CodeList::entries($key), 'Auf den Standard zurückgestellt.');
    }

    /** @param  array<string, array{code: string, name: string, also: list<string>, hidden: bool}>  $entries */
    private function save(Request $request, Settings $settings, StandardSettings $standards, string $key, array $entries, string $status, ?string $code = null): RedirectResponse
    {
        $text = CodeList::render($entries);
        $problem = CodeList::problem($key, $text) ?? ($settings->locked($key) !== null ? 'Der Server gibt den Wert vor.' : null);
        if ($problem !== null) {
            // liegt es an den Schreibweisen, steht die Meldung dort
            $alone = $code === null || CodeList::problem($key, CodeList::render([$code => ['also' => []] + $entries[$code]] + $entries)) !== null;
            throw ValidationException::withMessages([$alone ? 'name' : 'also' => $problem]);
        }
        $changed = $standards->set([$key => $text], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed]);
        }

        return back()->with('status', $changed === [] ? 'Keine Änderung.' : $status);
    }
}
