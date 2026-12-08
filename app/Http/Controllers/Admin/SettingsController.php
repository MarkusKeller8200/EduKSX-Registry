<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Organization;
use App\Support\RegistrySettings;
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
 * Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Vorgaben einer neuen Einschulung (Stichtag
 * Schuljahr, Standardfristen, Erinnerung) und Absender der Mails. Recht `settings.write`. Werte über den Baustein
 * Settings (Historie `data_changes`), jede Änderung zusätzlich im Sicherheitsprotokoll (`settings.updated`, nur die
 * Schlüssel). Keine Personendaten.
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
            $groups[$definition->group][] = [
                'key' => $key,
                'label' => $definition->label,
                'type' => $definition->type,
                'hint' => $definition->hint,
                'unit' => $definition->unit,
                'min' => $definition->min,
                'max' => $definition->max,
                'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($definition->options), array_values($definition->options)),
                'required' => RegistrySettings::required($key),
                'value' => $settings->get($key),
                'default' => $definition->defaultValue(),
                'source' => $source->value,
                'source_label' => self::SOURCE_LABELS[$source->value],
                'locked' => $source === SettingSource::Environment,
            ];
        }

        $result = [];
        foreach ($groups as $label => $items) {
            $result[] = ['label' => $label, 'settings' => $items];
        }

        return Inertia::render('admin/einstellungen/index', ['groups' => $result]);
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
            try {
                $value = $definition->validate($value);
            } catch (InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();

                continue;
            }
            if (in_array($key, ['school_year.cutoff', ...array_values(RegistrySettings::DEADLINES)], true)
                && $value !== '' && ! RegistrySettings::validDay((string) $value)) {
                $errors[$key] = "«{$definition->label}»: kein gültiger Kalendertag.";

                continue;
            }
            // Absender nur aus den erlaubten Domains der Schule (REGISTRY_ALLOWED_EMAIL_DOMAINS, Auflage 186)
            // ebenso die E-Mail der Schule im Formular: Funktionsadresse, keine persönliche Adresse
            if (in_array($key, ['mail.from_address', 'school.email'], true) && ! self::allowedDomain((string) $value)) {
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
        // Änderung des Absenders eigens gekennzeichnet (Auflage 186)
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_sender_changed' => array_intersect($changed, ['mail.from_address', 'mail.from_name']) !== []]);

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
            fn (string $key): bool => in_array($settings->definition($key)->group, [RegistrySettings::GROUP_ROUND, RegistrySettings::GROUP_MAIL, RegistrySettings::GROUP_SCHOOL, RegistrySettings::GROUP_MODEL], true),
        ));
    }
}
