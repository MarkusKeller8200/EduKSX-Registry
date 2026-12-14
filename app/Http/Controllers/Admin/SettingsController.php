<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Appearance;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Parents\Info\ClassParentInfos;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Rubrik «Stufenübertritt» (Stichtag Schuljahr,
 * Standardfristen als «TT.MM.», Erinnerung; #313) und Kontakt und Anschrift der Sekundarschule (#314). Recht `settings.write`. Werte über den Baustein
 * Settings (Historie `data_changes`), jede Änderung zusätzlich im Sicherheitsprotokoll (`settings.updated`, nur die
 * Schlüssel). Keine Personendaten.
 *
 * Alles rund um Mails (Verbindungen, Absender, Versand nach Mailart, Vorlagen) steht seit #315 unter
 * Administration › Mail - Kommunikation (`MailCommunicationController`).
 */
class SettingsController extends Controller
{
    private const SOURCE_LABELS = [
        'default' => 'Vorgabe',
        'administration' => 'in der Administration geändert',
        'environment' => 'aus der Umgebung (gesperrt)',
    ];

    public function show(Settings $settings): Response
    {
        $groups = [];
        foreach ($this->keys($settings) as $key) {
            $definition = $settings->definition($key);
            $source = $settings->source($key);
            // Tage im Jahr als «TT.MM.» (#313); gespeichert bleibt «MM-TT»
            $day = in_array($key, RegistrySettings::DAY_KEYS, true);
            $value = $settings->get($key);
            $default = $definition->defaultValue();
            $groups[$definition->group][] = [
                'key' => $key,
                'label' => $definition->label,
                'type' => $definition->type,
                'hint' => $definition->hint,
                'unit' => $definition->unit,
                'min' => $definition->min,
                'max' => $day ? 6 : $definition->max,
                'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($definition->options), array_values($definition->options)),
                'required' => RegistrySettings::required($key),
                'multiline' => RegistrySettings::multiline($key),
                'value' => $day && is_string($value) ? RegistrySettings::displayDay($value) : $value,
                'default' => $day && is_string($default) ? RegistrySettings::displayDay($default) : $default,
                'source' => $source->value,
                'source_label' => self::SOURCE_LABELS[$source->value],
                'locked' => $source === SettingSource::Environment,
            ];
        }

        $result = [];
        foreach ($groups as $label => $items) {
            $result[] = ['label' => $label, 'settings' => $items];
        }

        return Inertia::render('admin/einstellungen/index', [
            'groups' => $result,
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $input = $request->input('values');
        if (! is_array($input)) {
            throw ValidationException::withMessages(['values' => 'Keine Werte erhalten.']);
        }

        $values = [];
        $errors = [];
        foreach ($this->keys($settings) as $key) {
            if (! array_key_exists($key, $input) || $settings->locked($key) !== null) {
                continue;
            }
            $definition = $settings->definition($key);
            $value = is_scalar($input[$key]) || $input[$key] === null ? $input[$key] : '';
            if ($definition->type !== 'int') {
                $value = trim((string) $value);
            }
            if (RegistrySettings::required($key) && $value === '') {
                $errors[$key] = "«{$definition->label}» ist erforderlich.";

                continue;
            }
            // Tage im Jahr: Eingabe «TT.MM.», gespeichert «MM-TT» (#313)
            if (in_array($key, RegistrySettings::DAY_KEYS, true)) {
                $day = RegistrySettings::parseDay((string) $value);
                if ($day === null) {
                    $errors[$key] = "«{$definition->label}»: kein gültiger Kalendertag in der Form TT.MM., z. B. 31.03.";

                    continue;
                }
                $value = $day;
            }
            try {
                $value = $definition->validate($value);
            } catch (InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();

                continue;
            }
            // Absicherung: nach parseDay schon gültig, prüft zusätzlich die gespeicherte Form MM-TT
            if (in_array($key, RegistrySettings::DAY_KEYS, true)
                && $value !== '' && ! RegistrySettings::validDay((string) $value)) {
                $errors[$key] = "«{$definition->label}»: kein gültiger Kalendertag.";

                continue;
            }
            // E-Mail der Schule im Formular nur aus den erlaubten Domains (Auflage 186): Funktionsadresse
            if (in_array($key, ['school.email'], true) && ! self::allowedDomain((string) $value)) {
                $errors[$key] = '«'.$definition->label.'»: nur Adressen der Domains '.implode(', ', self::domains()).'.';

                continue;
            }
            $values[$key] = $value;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $changed = $settings->set($values, (string) $request->user()?->getAuthIdentifier());
        if ($changed === []) {
            return redirect()->route('admin.einstellungen')->with('status', 'Keine Änderung.');
        }
        // Schalter «Provisorische Zuteilung im Elternzugang» aus: alle Freigaben der KLP erlöschen (#294, Auflage 1115);
        // ein erneutes Einschalten verlangt eine neue Freigabe
        if (in_array(RegistrySettings::PARENT_PROVISIONAL, $changed, true) && ! RegistrySettings::parentProvisional()) {
            ClassParentInfos::withdrawAll();
        }
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_sender_changed' => false]);

        return redirect()->route('admin.einstellungen')->with('status', 'Einstellungen gespeichert.');
    }

    /** @return list<string> */
    private static function domains(): array
    {
        /** @var list<string> $domains */
        $domains = (array) config('registry.accounts.allowed_domains', []);

        return $domains;
    }

    /** Leere Liste = alle Domains (wie bei den Konten; in Produktion warnt die Benutzerliste). */
    private static function allowedDomain(string $address): bool
    {
        $domains = self::domains();
        if ($domains === [] || $address === '') {
            return true;
        }
        $domain = strtolower(substr((string) strrchr($address, '@'), 1));

        return in_array($domain, $domains, true);
    }

    /** @return list<string> Einstellungen dieser Seite (ohne die von eduksx/core, z. B. Debug) */
    private function keys(Settings $settings): array
    {
        return array_values(array_filter(
            array_keys($settings->definitions()),
            fn (string $key): bool => in_array($settings->definition($key)->group, [RegistrySettings::GROUP_ROUND, RegistrySettings::GROUP_SCHOOL, RegistrySettings::GROUP_FORM, RegistrySettings::GROUP_MODEL, RegistrySettings::GROUP_PARENTS, RegistrySettings::GROUP_SEARCH, Appearance::GROUP], true),
        ));
    }
}
