<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Support\Appearance;
use App\Support\MailRoutes;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Parents\Info\ClassParentInfos;
use EduKSX\Core\Mail\MailConnections;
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
 * Standardfristen als «TT.MM.», Erinnerung; #313), Kontakt und Anschrift der Sekundarschule (#314) und Absender der Mails. Recht `settings.write`. Werte über den Baustein
 * Settings (Historie `data_changes`), jede Änderung zusätzlich im Sicherheitsprotokoll (`settings.updated`, nur die
 * Schlüssel). Keine Personendaten.
 *
 * Darunter der Abschnitt «E-Mail-Versand» (#107, #108): Verbindungen über den Baustein von eduksx/core, eigene
 * Endpunkte (JSON, `admin.mail.*`). Versendet registry über eine geprüfte Standard-Verbindung (`MailRouting`), ist
 * deren Absender massgebend; `mail.from_*` sind dann schreibgeschützt (Entscheid 3, Auflage 283). `mail.from_*` bleiben
 * als Rückfall für den Versand über die Server-Einstellung (Entscheid Markus 10.12.2026, #131): Bis dahin gelten
 * Server-Einstellung (MAIL_*) und Absender aus den Einstellungen.
 */
class SettingsController extends Controller
{
    private const SOURCE_LABELS = [
        'default' => 'Vorgabe',
        'administration' => 'in der Administration geändert',
        'environment' => 'aus der Umgebung (gesperrt)',
    ];

    /** Schlüssel, die eine Standard-Verbindung des E-Mail-Versands ersetzt. */
    private const MAIL_SENDER_KEYS = ['mail.from_address', 'mail.from_name'];

    public function show(Request $request, Settings $settings): Response
    {
        $connection = RegistrySettings::senderFromSettings() ? null : MailRouting::activeConnection();
        $groups = [];
        foreach ($this->keys($settings) as $key) {
            $definition = $settings->definition($key);
            $source = $settings->source($key);
            if ($connection !== null && in_array($key, self::MAIL_SENDER_KEYS, true)) {
                $groups[$definition->group][] = [
                    'key' => $key,
                    'label' => $definition->label,
                    'type' => $definition->type,
                    'hint' => 'Massgebend ist der Absender der geprüften Standard-Verbindung «'.$connection->name.'»; ändern im Abschnitt «E-Mail-Versand».',
                    'unit' => $definition->unit,
                    'min' => $definition->min,
                    'max' => $definition->max,
                    'required' => false,
                    'value' => $key === 'mail.from_address' ? $connection->from_address : (string) ($connection->from_name ?? config('app.name')),
                    'default' => $definition->defaultValue(),
                    'source' => 'connection',
                    'source_label' => 'aus der Standard-Verbindung (schreibgeschützt)',
                    'locked' => true,
                ];

                continue;
            }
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
            // E-Mail-Versand (#107): Pfad, Sperre, Frische des zweiten Faktors (wie EnsureRecentTwoFactor), erlaubte Domains
            // und die eigene Adresse als Vorschlag für die Testmail; die Verbindungen lädt die Seite selbst (ohne
            // Zugangsdaten)
            'mail' => [
                'endpoint' => route('admin.mail.index', absolute: false),
                'locked' => MailConnections::locked(),
                'step_up_fresh' => TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10))),
                'step_up_url' => route('admin.einstellungen.step-up', absolute: false),
                'allowed_domains' => AccountAdministration::allowedDomains(),
                'test_recipient' => (string) $request->user()?->email,
                'sender_group' => RegistrySettings::GROUP_MAIL,
                // Versand nach Mailart (#131): Zuordnungen und wählbare Verbindungen (nur ID und Bezeichnung)
                'routes' => MailRoutes::overview(),
                'route_options' => MailRoutes::options(),
                'routes_url' => route('admin.einstellungen.mail-routes', absolute: false),
            ],
        ]);
    }

    /**
     * Zweiten Faktor vor Änderungen am E-Mail-Versand bestätigen: Die Route trägt `two-factor.fresh`; ist die Bestätigung
     * nicht frisch, führt die Middleware zur Bestätigungsseite und danach hierher zurück. Dann weiter zum Abschnitt.
     */
    public function stepUp(): RedirectResponse
    {
        return redirect()->to(route('admin.einstellungen', absolute: false).'#e-mail-versand');
    }

    /**
     * Versand nach Mailart speichern (#131, Auflagen 550–553): Recht `settings.write`, frischer zweiter Faktor (Route).
     */
    public function updateRoutes(Request $request): RedirectResponse
    {
        $input = $request->input('routes');
        if (! is_array($input)) {
            throw ValidationException::withMessages(['routes' => 'Keine Werte erhalten.']);
        }
        /** @var array<string, mixed> $input */
        $result = MailRoutes::save($input, (string) $request->user()?->getAuthIdentifier());
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $group): string => 'routes.'.$group, array_keys($result['errors'])),
                array_values($result['errors']),
            ));
        }

        return redirect()->to(route('admin.einstellungen', absolute: false).'#versand-nach-mailart')
            ->with('status', $result['changed'] === [] ? 'Keine Änderung.' : 'Versand nach Mailart gespeichert.');
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $input = $request->input('values');
        if (! is_array($input)) {
            throw ValidationException::withMessages(['values' => 'Keine Werte erhalten.']);
        }

        $values = [];
        $errors = [];
        $senderLocked = ! RegistrySettings::senderFromSettings();
        foreach ($this->keys($settings) as $key) {
            if (! array_key_exists($key, $input) || $settings->locked($key) !== null) {
                continue;
            }
            // Absender der Standard-Verbindung massgebend (Auflage 283): Felder schreibgeschützt, Eingaben übergangen
            if ($senderLocked && in_array($key, self::MAIL_SENDER_KEYS, true)) {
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
        // Schalter «Provisorische Zuteilung im Elternzugang» aus: alle Freigaben der KLP erlöschen (#294, Auflage 1115);
        // ein erneutes Einschalten verlangt eine neue Freigabe
        if (in_array(RegistrySettings::PARENT_PROVISIONAL, $changed, true) && ! RegistrySettings::parentProvisional()) {
            ClassParentInfos::withdrawAll();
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
            fn (string $key): bool => in_array($settings->definition($key)->group, [RegistrySettings::GROUP_ROUND, RegistrySettings::GROUP_MAIL, RegistrySettings::GROUP_SCHOOL, RegistrySettings::GROUP_FORM, RegistrySettings::GROUP_MODEL, RegistrySettings::GROUP_INVITATION, RegistrySettings::GROUP_PARENTS, RegistrySettings::GROUP_SEARCH, Appearance::GROUP], true),
        ));
    }
}
