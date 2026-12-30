<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardCatalog;
use App\Standards\StandardPackages;
use App\Standards\Standards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Standardwerte (#960, #961, AD95): was EduKSX mitliefert, was die Schule angepasst hat, Vergleich mit dem aktuellen
 * Standard und zurück dazu. Recht `settings.write`, Änderungen mit frischem zweitem Faktor (Route); im Sicherheitsprotokoll nur die
 * Schlüssel (Auflage 2352).
 *
 * @phpstan-import-type StandardItem from StandardCatalog
 */
class StandardController extends Controller
{
    public function index(Standards $standards, StandardPackages $packages): Response
    {
        return Inertia::render('admin/standardwerte', ['sections' => $standards->overview(), 'urgent' => $packages->summary()['version'] ?? null]);
    }

    public function reset(Request $request, Standards $standards): RedirectResponse
    {
        $changed = $standards->reset(self::items($request), (string) $request->user()?->getAuthIdentifier());

        return redirect()->route('admin.standardwerte')->with('status', $changed === [] ? 'Keine Änderung.' : 'Auf den Standard zurückgestellt.');
    }

    /** Eigene Fassungen behalten; ändert keinen Wert, darum ohne zweiten Faktor. */
    public function keep(Request $request, Standards $standards): RedirectResponse
    {
        /** @var array{items: list<array{id: string, stamp: string}>} $data */
        $data = $request->validate([
            'items' => ['required', 'array', 'list'],
            'items.*.id' => ['required', 'string', 'distinct', Rule::in(array_keys(StandardCatalog::items()))],
            'items.*.stamp' => ['required', 'string', 'size:64'],
        ], ['items' => 'Bitte mindestens einen Wert wählen.', 'items.*' => 'Diesen Wert gibt es nicht mehr. Bitte die Seite neu laden.']);
        $count = $standards->keep(array_column($data['items'], 'stamp', 'id'));

        return redirect()->route('admin.standardwerte', ['reiter' => StandardCatalog::items()[$data['items'][0]['id']]['section']])->with('status', $count === 0 ? 'Keine Änderung.' : 'Eigene Fassung behalten. Der Hinweis erscheint erst wieder, wenn EduKSX den Standard erneut ändert.');
    }

    public function compare(Standards $standards, string $item): Response
    {
        $entry = StandardCatalog::items()[$item] ?? abort(404);

        return Inertia::render('admin/standardwert', [
            'item' => [
                'id' => $entry['id'], 'label' => $entry['label'], 'section' => $entry['section'], 'href' => $entry['href'], 'approval' => $entry['approval'],
                'preview' => self::preview($entry),
            ],
            'comparison' => $standards->compare($entry),
        ]);
    }

    /** Standard an den gewählten Stellen übernehmen. */
    public function take(Request $request, Standards $standards, string $item): RedirectResponse
    {
        $entry = StandardCatalog::items()[$item] ?? abort(404);
        /** @var array{stamp: string, take: list<array{key: string, places: list<int>}>} $data */
        $data = $request->validate([
            'stamp' => ['required', 'string', 'size:64'],
            'take' => ['required', 'array', 'list'],
            'take.*.key' => ['required', 'string', 'distinct', Rule::in($entry['keys'])],
            'take.*.places' => ['present', 'array', 'list'],
            'take.*.places.*' => ['required', 'integer', 'min:0'],
        ], ['take' => 'Bitte mindestens eine Stelle wählen.']);
        $changed = $standards->take($entry, array_column($data['take'], 'places', 'key'), $data['stamp'], (string) $request->user()?->getAuthIdentifier());

        return redirect()->route('admin.standardwerte', ['reiter' => $entry['section']])->with('status', $changed === [] ? 'Keine Änderung.' : 'Standard übernommen.');
    }

    /** @return list<string> */
    private static function items(Request $request): array
    {
        /** @var array{items: list<string>} $data */
        $data = $request->validate([
            'items' => ['required', 'array', 'list'],
            'items.*' => ['required', 'string', 'distinct', Rule::in(array_keys(StandardCatalog::items()))],
        ], ['items' => 'Bitte mindestens einen Wert wählen.', 'items.*' => 'Diesen Wert gibt es nicht mehr. Bitte die Seite neu laden.']);

        return $data['items'];
    }

    /**
     * Vorschau des zusammengesetzten Texts auf dem Weg der jeweiligen Vorlage; null = keine.
     *
     * @param  StandardItem  $item
     * @return array{url: string, fields: array<string, string>}|null Adresse und Feld je Schlüssel
     */
    private static function preview(array $item): ?array
    {
        if ($item['document'] !== null) {
            return ['url' => "/admin/mail/dokumente/{$item['document']}/vorschau", 'fields' => [$item['keys'][0] => 'body']];
        }
        [$kind, $key, $variant] = explode(':', $item['id'].'::');

        return $kind === 'mail' ? ['url' => "/admin/mail/vorlagen/{$key}/{$variant}/vorschau", 'fields' => array_combine($item['keys'], ['subject', 'body'])] : null;
    }
}
