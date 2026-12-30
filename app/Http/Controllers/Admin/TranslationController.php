<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardSettings;
use App\Support\Organization;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Parents\ParentTranslations;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Übersetzungen (#968, Auflagen 2370, 2371): Übersetzungen des Elternzugangs korrigieren und zurückstellen. Recht
 * `settings.write`, Änderungen mit frischem zweitem Faktor (Route). Vergleichen und weitergeben geht unter «Standardwerte».
 */
class TranslationController extends Controller
{
    public function index(Settings $settings, ?string $language = null): Response
    {
        $language ??= array_key_first(ParentLanguages::NAMES);
        // ein inzwischen fester Text zeigt wieder den Standard, wie bei den Eltern
        $own = self::open(ParentTranslations::entries($language));
        $texts = [];
        foreach (ParentTranslations::standard($language) as $german => $standard) {
            $entry = $own[$german] ?? null;
            $texts[] = [
                'german' => $german, 'standard' => $standard, 'own' => $entry['own'] ?? null,
                'state' => match (true) {
                    ParentTranslations::isProtected($german) => 'protected',
                    $entry === null => 'standard',
                    // EduKSX hat die eigene Übersetzung seither geändert
                    $entry['standard'] !== $standard => 'news',
                    default => 'changed',
                },
            ];
        }
        // deutscher Text geändert oder entfallen: gilt nicht mehr
        foreach (array_diff_key($own, ParentTranslations::standard($language)) as $entry) {
            array_unshift($texts, $entry + ['state' => 'outdated']);
        }

        return Inertia::render('admin/uebersetzungen', [
            'language' => $language,
            'languages' => array_map(fn (string $code, string $label): array => [
                'code' => $code, 'label' => $label, 'own' => count(ParentTranslations::entries($code)), 'released' => in_array($code, ParentLanguages::released(), true),
            ], array_keys(ParentLanguages::NAMES), ParentLanguages::NAMES),
            'texts' => $texts,
            'locked' => $settings->locked(ParentTranslations::key($language)) !== null,
            'compare' => '/admin/standardwerte/vergleich/'.ParentTranslations::key($language),
            'max' => ParentTranslations::MAX_TEXT,
        ]);
    }

    public function store(Request $request, Settings $settings, StandardSettings $standards, string $language): RedirectResponse
    {
        /** @var array{german: string, own: string} $data */
        $data = $request->validate(['german' => ['required', 'string'], 'own' => ['required', 'string']], ['own' => 'Bitte eine Übersetzung eingeben.', 'german' => 'Diesen Text gibt es nicht mehr. Bitte die Seite neu laden.']);
        $standard = ParentTranslations::standard($language)[$data['german']] ?? null;
        $own = trim($data['own']);
        if ($standard === null) {
            throw ValidationException::withMessages(['own' => 'Diesen Text gibt es nicht mehr. Bitte die Seite neu laden.']);
        }
        if (($problem = ParentTranslations::ownProblem($data['german'], $own)) !== null) {
            throw ValidationException::withMessages(['own' => $problem]);
        }
        $entries = ParentTranslations::entries($language);
        unset($entries[$data['german']]);

        return $this->save($request, $settings, $standards, $language, $own === $standard ? $entries : $entries + [$data['german'] => ['german' => $data['german'], 'standard' => $standard, 'own' => $own]], 'Übersetzung gespeichert.');
    }

    /** Einen Text zurückstellen; bei einem veralteten die eigene Übersetzung entfernen */
    public function reset(Request $request, Settings $settings, StandardSettings $standards, string $language): RedirectResponse
    {
        $german = (string) $request->validate(['german' => ['required', 'string']])['german'];

        return $this->save($request, $settings, $standards, $language, array_diff_key(ParentTranslations::entries($language), [$german => true]), 'Auf den Standard zurückgestellt.');
    }

    /**
     * Ohne Texte, die inzwischen fest sind: Sie gelten nicht und dürfen das Speichern der übrigen nicht aufhalten.
     *
     * @param  array<string, array{german: string, standard: string, own: string}>  $entries
     * @return array<string, array{german: string, standard: string, own: string}>
     */
    private static function open(array $entries): array
    {
        return array_filter($entries, fn (array $entry): bool => ! ParentTranslations::isProtected($entry['german']));
    }

    /** @param  array<string, array{german: string, standard: string, own: string}>  $entries */
    private function save(Request $request, Settings $settings, StandardSettings $standards, string $language, array $entries, string $status): RedirectResponse
    {
        $key = ParentTranslations::key($language);
        $text = ParentTranslations::render(self::open($entries));
        $problem = $settings->locked($key) !== null ? 'Der Server gibt den Wert vor.' : ParentTranslations::problem($text);
        if ($problem !== null) {
            throw ValidationException::withMessages(['own' => $problem]);
        }
        $changed = $standards->set([$key => $text], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed]);
        }

        return back()->with('status', $changed === [] ? 'Keine Änderung.' : $status);
    }
}
