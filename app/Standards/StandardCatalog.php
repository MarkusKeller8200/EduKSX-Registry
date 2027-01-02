<?php

namespace App\Standards;

use App\Approvals\SchoolApprovals;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\IdentHandoverMail;
use App\Mail\MailSettingsChangedMail;
use App\Mail\RoleModelMail;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Support\Appearance;
use App\Support\CodeList;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Support\TitlePictures;
use App\Transition\LevelSubject;
use App\Transition\Parents\ParentLanguages;
use App\Transition\Parents\ParentTranslations;
use EduKSX\Core\Settings\Settings;

/**
 * Welche Werte EduKSX als Standard ausliefert (#960). Feste Liste: Eine neue Einstellung gehört nur dazu, wenn sie hier steht,
 * sonst in {@see self::EXCLUDED} mit Grund (Auflage 2351, Test `StandardsTest`).
 *
 * @phpstan-type StandardItem array{id: string, section: string, group: string, label: string, keys: list<string>, href: string, document: string|null, approval: bool, held: bool}
 */
final class StandardCatalog
{
    public const MAILS = 'mails';

    public const DOCUMENTS = 'documents';

    public const DATES = 'dates';

    public const MORE = 'more';

    public const LISTS = 'lists';

    public const HOLIDAYS = 'holidays';

    public const PICTURES = 'pictures';

    public const TRANSLATIONS = 'translations';

    /** Bereiche in der Reihenfolge der Seite: Bezeichnung und was Zurückstellen bewirkt */
    public const SECTIONS = [
        self::MAILS => ['Mailvorlagen', 'Gilt ab der nächsten Mail. Zu Mailvorlagen und Signatur gibt es keine früheren Fassungen: Ihr eigener Text lässt sich danach nicht wiederherstellen.'],
        self::DOCUMENTS => ['Korrespondenz und Dokumente', 'Gilt für neu erzeugte Briefe. Der eigene Text einer Vorlage bleibt dort unter «Frühere Fassungen». Absender- und Fusszeile des Briefpapiers haben keine Fassungen und lassen sich danach nicht wiederherstellen. Schreiben mit Rechtsmitteln, Pflichten oder Datenschutzhinweis behalten nach einem Update den bisherigen Standard, bis Sie den neuen übernehmen.'],
        self::DATES => ['Termine und Fristen', 'Vorschläge für ein neues Schuljahr. Bestehende Schuljahre behalten ihre Termine.'],
        self::HOLIDAYS => ['Ferien', 'Gilt sofort für Terminplan, Kalender und neue Briefe. Eigene Abschnitte wie die Sportferien fallen weg.'],
        self::MORE => ['Abteilungen und Erscheinungsbild', 'Abteilungen und Niveaus gelten für neue Einschulungen, das Erscheinungsbild sofort für alle, die nichts anderes gewählt haben.'],
        self::PICTURES => ['Titelbilder', 'Gilt sofort für alle. Eigene Bilder bleiben gespeichert und lassen sich unter «Titelbilder» wieder wählen.'],
        self::LISTS => ['Länder und Sprachen', 'Gilt sofort für Import, Eingabe und neue Blätter. Eigene Einträge fallen weg: Bei Lernenden mit einem solchen Kürzel steht danach nur noch das Kürzel. Frühere Fassungen gibt es nicht.'],
        self::TRANSLATIONS => ['Übersetzungen des Elternzugangs', 'Gilt sofort für alle Eltern, die diese Sprache lesen. Eigene Übersetzungen fallen weg, frühere Fassungen gibt es nicht.'],
    ];

    /**
     * Dokumente mit Rechtsmitteln, vertraglichen Pflichten oder Datenschutzhinweis: Ein neuer Standard gilt erst, wenn die Schule
     * ihn übernimmt; bis dahin bleibt der bisherige (#961, Auflage 2354).
     */
    public const HELD = [
        DocumentTemplateCatalog::BOARD_DECISION, DocumentTemplateCatalog::CLASS_ASSIGNMENT, DocumentTemplateCatalog::AGREEMENT, DocumentTemplateCatalog::CONTRACT, DocumentTemplateCatalog::PRIOR_CHECK, 'vorinformation-primar',
    ];

    /** Dokumente, die einem neuen Standard ohne Weiteres folgen; jedes mitgelieferte steht hier oder in `HELD` (Test) */
    public const FOLLOWING = ['vorinformation-lehrpersonen', 'terminplan'];

    /** Texte, die Änderungen und Anmeldungen melden und fest sind */
    public const FIXED_MAILS = [MailSettingsChangedMail::TEMPLATE, RoleModelMail::TEMPLATE, IdentHandoverMail::TEMPLATE];

    /**
     * Kein Standard von EduKSX: Schlüssel oder Anfang eines Schlüssels (endet mit «.») → Grund.
     *
     * @var array<string, string>
     */
    public const EXCLUDED = [
        'auth.' => 'Sicherheit der Anmeldung',
        'eduksx.' => 'Betrieb',
        'accounts.allowed_domains' => 'Angabe der Schule',
        'teacher_email.secondary_domains' => 'Angabe der Schule',
        'notifications.office_email' => 'Angabe der Schule',
        'notifications.school_head_email' => 'Angabe der Schule',
        'school.name' => 'Angabe der Schule',
        'school.office' => 'Angabe der Schule',
        'school.street' => 'Angabe der Schule',
        'school.locality' => 'Angabe der Schule',
        'school.phone' => 'Angabe der Schule',
        'school.email' => 'Angabe der Schule',
        'school.website' => 'Angabe der Schule',
        'school.requests_address' => 'Angabe der Schule',
        'school.guide_url' => 'Angabe der Schule',
        'school.privacy_contact' => 'Angabe der Schule',
        'school.privacy_url' => 'Angabe der Schule',
        'school.processors' => 'Angabe der Schule',
        'school.district_council' => 'Angabe der Schule',
        'school.demo_url' => 'Angabe der Schule',
        'escola.gender_diverse' => 'Angabe der Schule',
        'school_year.cutoff' => 'wirkt sofort auf Zugänge und Löschfristen',
        'mail.from_name' => 'Absender',
        'mail.from_address' => 'Absender',
        'mail.route.' => 'Versand',
        'school_form.enabled' => 'Schalter der Schule',
        'special_needs.enabled' => 'Schalter der Schule (sonderpädagogische Angaben)',
        'municipalities.show_details' => 'Schalter der Schule',
        'signatures.' => 'braucht eine Bestätigung der Schule',
        'parents.' => 'Schalter der Schule (Elternzugang)',
        'search_index.enabled' => 'Schalter der Schule',
    ];

    /** @return array<string, StandardItem> nach ID */
    public static function items(): array
    {
        $items = [];
        $add = function (string $id, string $section, string $group, string $label, array $keys, string $href, ?string $document = null) use (&$items): void {
            $items[$id] = [
                'id' => $id, 'section' => $section, 'group' => $group, 'label' => $label, 'keys' => array_values($keys), 'href' => $href,
                'document' => $document, 'approval' => $document !== null && SchoolApprovals::needsApproval($document),
                'held' => in_array($document, self::HELD, true),
            ];
        };
        foreach (MailTemplateCatalog::all() as $key => $template) {
            if (in_array($key, self::FIXED_MAILS, true)) {
                continue;
            }
            $several = count($template['variants']) > 1;
            foreach ($template['variants'] as $variant => $texts) {
                $add("mail:{$key}:{$variant}", self::MAILS, $template['group']->label(), $template['label'].($several && $texts['label'] !== 'Standard' ? ' – '.$texts['label'] : ''),
                    MailTemplates::keys($key, $variant), "/admin/mail/vorlagen/{$key}".($several ? "/{$variant}" : ''));
            }
        }
        $single = function (string $section, string $group, string $key, string $label, string $href) use ($add): void {
            $add($key, $section, $group, $label, [$key], $href);
        };
        $single(self::MAILS, 'Signatur', MailTemplates::SIGNATURE_SECONDARY, 'Signatur der Schulverwaltung Sek', '/admin/mail/vorlagen#signatur');

        foreach (DocumentTemplateCatalog::all() as $key => $template) {
            $add("document:{$key}", self::DOCUMENTS, 'Vorlagen', $template['label'], [DocumentTemplates::key($key)], "/admin/mail/dokumente/{$key}", $key);
        }
        $letterhead = '/admin/mail/dokumente/briefpapier';
        $single(self::DOCUMENTS, 'Briefpapier', Letterhead::SENDER, 'Absenderzeile', $letterhead);
        $single(self::DOCUMENTS, 'Briefpapier', Letterhead::FOOTER, 'Fusszeile', $letterhead);
        foreach (Letterhead::MARGINS as $side => $margin) {
            $single(self::DOCUMENTS, 'Briefpapier', Letterhead::margin($side), $margin[0], $letterhead);
        }

        $settings = app(Settings::class);
        $setting = function (string $section, string $group, string $key, string $rubric) use ($single, $settings): void {
            $single($section, $group, $key, $settings->definition($key)->label, '/admin/einstellungen#'.RegistrySettings::groupAnchor($rubric));
        };
        foreach (RegistrySettings::DEADLINES as $key) {
            $setting(self::DATES, 'Termine eines Schuljahrs', $key, RegistrySettings::GROUP_ROUND);
        }
        $setting(self::DATES, 'Erinnerung', 'reminders.default_days_before', RegistrySettings::GROUP_ROUND);

        $single(self::HOLIDAYS, 'Ferien', SchoolHolidays::SETTING, 'Ferien der Schule', '/admin/ferien');

        $setting(self::MORE, 'Abteilungen und Niveaus', 'school_model.divisions', RegistrySettings::GROUP_MODEL);
        foreach (LevelSubject::cases() as $subject) {
            $setting(self::MORE, 'Abteilungen und Niveaus', RegistrySettings::LEVEL_SUBJECT_PREFIX.$subject->value, RegistrySettings::GROUP_MODEL);
        }
        $setting(self::MORE, 'Abteilungen und Niveaus', 'school_model.levels', RegistrySettings::GROUP_MODEL);
        foreach (Appearance::keys() as $key) {
            $setting(self::MORE, 'Erscheinungsbild', $key, Appearance::GROUP);
        }
        foreach (CodeList::LISTS as $key => [$label]) {
            $single(self::LISTS, 'Listen', $key, $label, '/admin/listen');
        }
        foreach (ParentLanguages::NAMES as $code => $label) {
            $single(self::TRANSLATIONS, 'Sprachen', ParentTranslations::key($code), 'Übersetzungen '.$label, "/admin/uebersetzungen/{$code}");
        }
        foreach (TitlePictures::items() as $key => ['area' => $area, 'label' => $label]) {
            $single(self::PICTURES, $area, $key, $label, '/admin/titelbilder');
        }

        return $items;
    }

    /** @return list<string> Schlüssel aller Einstellungen mit einem Standard von EduKSX */
    public static function keys(): array
    {
        return array_merge(...array_column(self::items(), 'keys'));
    }

    /** Gilt ein neuer Standard hier erst nach der Übernahme? */
    public static function held(string $key): bool
    {
        return in_array($key, array_map(DocumentTemplates::key(...), self::HELD), true);
    }

    /** Ausdrücklich kein Standard? Feste Mailtexte eingerechnet. */
    public static function excluded(string $key): bool
    {
        foreach (self::FIXED_MAILS as $template) {
            if (str_starts_with($key, MailTemplates::PREFIX.str_replace('-', '_', $template).'.')) {
                return true;
            }
        }

        return array_any(array_keys(self::EXCLUDED), fn (string $entry): bool => $entry === $key
            || (str_ends_with($entry, '.') && str_starts_with($key, $entry)));
    }
}
