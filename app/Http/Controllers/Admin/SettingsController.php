<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Approvals\SchoolApprovals;
use App\Http\Controllers\Controller;
use App\Mail\MailSettingsChangedMail;
use App\Models\SchoolLogo;
use App\Standards\StandardSettings;
use App\Support\Appearance;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\LevelSubject;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\SchoolModel;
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
        foreach (self::groups() as $label) {
            if (isset($groups[$label])) {
                $result[] = ['id' => RegistrySettings::groupAnchor($label), 'label' => $label, 'settings' => $groups[$label]];
            }
        }

        return Inertia::render('admin/einstellungen/index', [
            'groups' => $result,
            // Logos für Briefe und Mail-Signatur (#578, #812), gezeigt in der Rubrik der Angaben der Schule
            'logo_group' => RegistrySettings::GROUP_SCHOOL,
            'logos' => SchoolLogo::describe(),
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
            // Domainlisten (#320, Auflage 1212): nie Freemail; die erlaubten Domains in Produktion nicht leeren
            if (in_array($key, [RegistrySettings::ALLOWED_DOMAINS, RegistrySettings::SECONDARY_TEACHER_DOMAINS], true)) {
                $freemail = array_intersect(TeacherEmailDomains::split((string) $value), AccountAdministration::FREEMAIL_DOMAINS);
                if ($freemail !== []) {
                    $errors[$key] = '«'.$definition->label.'»: keine Freemail-Domain ('.implode(', ', $freemail).').';

                    continue;
                }
                if ($key === RegistrySettings::ALLOWED_DOMAINS && trim((string) $value) === '' && app()->isProduction()
                    && AccountAdministration::allowedDomains() !== []) {
                    $errors[$key] = '«'.$definition->label.'»: in Produktion nicht leer lassen (leer = alle Domains).';

                    continue;
                }
            }
            // Digitale Unterschrift statt Papier nur im Umfang, den die Schule bestätigt hat (#780, Auflage 2180)
            if ($key === RegistrySettings::DIGITAL_SIGNATURE && $value !== RegistrySettings::digitalSignature() && ! SchoolApprovals::coversSignature((string) $value)) {
                $errors[$key] = SchoolApprovals::NOT_COVERED;

                continue;
            }
            // Platzhalter von DeepSign erst nach der Bestätigung von Vertrag, Ablage und Löschung (#847, Auflage 2196)
            if ($key === RegistrySettings::SIGNATURE_PLACEHOLDERS && (bool) $value && ! RegistrySettings::signaturePlaceholdersChosen()
                && SchoolApprovals::valid(SchoolApprovals::SIGNATURE_UPLOAD) === null) {
                $errors[$key] = SchoolApprovals::UPLOAD_NOT_CONFIRMED;

                continue;
            }
            $values[$key] = $value;
        }
        // Höchstens drei Niveaufächer (#826). Nur ein neu gewähltes Fach wird abgelehnt: Die Seite sendet immer alle Werte, und eine Vorgabe von
        // früher mit vier Fächern darf andere Änderungen nicht blockieren.
        $subjects = array_filter(
            array_map(fn (LevelSubject $s): string => RegistrySettings::LEVEL_SUBJECT_PREFIX.$s->value, LevelSubject::cases()),
            fn (string $key): bool => (bool) ($values[$key] ?? $settings->bool($key)),
        );
        $added = array_filter($subjects, fn (string $key): bool => ! $settings->bool($key));
        if (count($subjects) > SchoolModel::MAX_SUBJECTS && $added !== []) {
            $errors[(string) end($added)] = SchoolModel::TOO_MANY_SUBJECTS;
        }
        // E-Mail der Schule und Funktionsadressen nur aus den erlaubten Domains (Auflage 186, #320), mit der neuen Liste,
        // wenn sie im selben Speichern ändert
        $domains = array_key_exists(RegistrySettings::ALLOWED_DOMAINS, $values)
            ? TeacherEmailDomains::split((string) $values[RegistrySettings::ALLOWED_DOMAINS])
            : self::domains();
        foreach (['school.email', RegistrySettings::PRIVACY_CONTACT, RegistrySettings::OFFICE_EMAIL, RegistrySettings::SCHOOL_HEAD_EMAIL] as $key) {
            if (isset($values[$key]) && ! self::allowedDomain((string) $values[$key], $domains)) {
                $errors[$key] = '«'.$settings->definition($key)->label.'»: nur Adressen der Domains '.implode(', ', $domains).'.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Mitteilungen an die zweite Stelle brauchen im neuen Rollenmodell eine Adresse (#322, Auflage 1362)
        if (RoleModel::active() && array_key_exists(RegistrySettings::SCHOOL_HEAD_EMAIL, $values) && trim((string) $values[RegistrySettings::SCHOOL_HEAD_EMAIL]) === '') {
            throw ValidationException::withMessages([RegistrySettings::SCHOOL_HEAD_EMAIL => 'Die Funktionsadresse der Schulleitung darf nicht leer sein.']);
        }
        $previous = RoleRequests::schoolHeadAddress();

        $changed = app(StandardSettings::class)->set($values, (string) $request->user()?->getAuthIdentifier());
        if ($changed === []) {
            return redirect()->route('admin.einstellungen')->with('status', 'Keine Änderung.');
        }
        // Schalter «Provisorische Zuteilung im Elternzugang» aus: alle Freigaben der KLP erlöschen (#294, Auflage 1115);
        // ein erneutes Einschalten verlangt eine neue Freigabe
        if (in_array(RegistrySettings::PARENT_PROVISIONAL, $changed, true) && ! RegistrySettings::parentProvisional()) {
            ClassParentInfos::withdrawAll();
        }
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_sender_changed' => false,
            // erlaubte Domains der Schule bestimmen, wer ein Konto erhält (#320, Auflage 1212): eigens gekennzeichnet
            'allowed_domains_changed' => in_array(RegistrySettings::ALLOWED_DOMAINS, $changed, true)]);

        if (array_intersect([RegistrySettings::SCHOOL_HEAD_EMAIL, RegistrySettings::ALLOWED_DOMAINS, 'school.email'], $changed) !== []) {
            MailSettingsChangedMail::notify($previous);
        }

        return redirect()->route('admin.einstellungen')->with('status', 'Einstellungen gespeichert.');
    }

    /** @return list<string> */
    private static function domains(): array
    {
        return AccountAdministration::allowedDomains();
    }

    /**
     * Leere Liste = alle Domains (wie bei den Konten; in Produktion warnt die Benutzerliste).
     *
     * @param  list<string>  $domains
     */
    private static function allowedDomain(string $address, array $domains): bool
    {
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
            fn (string $key): bool => in_array($settings->definition($key)->group, self::groups(), true),
        ));
    }

    /**
     * Rubriken dieser Seite in fester Reihenfolge (#320: «Adressen und Domains» nach «Kontakt und Anschrift», auch wenn
     * eduksx/core den Schlüssel accounts.allowed_domains früher definiert).
     *
     * @return list<string>
     */
    private static function groups(): array
    {
        return [RegistrySettings::GROUP_ROUND, RegistrySettings::GROUP_SCHOOL, RegistrySettings::GROUP_ADDRESSES, RegistrySettings::GROUP_MUNICIPALITIES, RegistrySettings::GROUP_FORM, RegistrySettings::GROUP_MODEL, RegistrySettings::GROUP_SIGNATURE, RegistrySettings::GROUP_ESCOLA, RegistrySettings::GROUP_PARENTS, RegistrySettings::GROUP_PARENT_LANGUAGES, RegistrySettings::GROUP_SEARCH, Appearance::GROUP];
    }
}
