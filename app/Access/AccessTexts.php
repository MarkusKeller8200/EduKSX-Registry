<?php

namespace App\Access;

use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Access\DescribesRights;
use EduKSX\Core\Access\RightsOverview;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Texte der Registry für die Übersicht «Rollen und Rechte» (#530, Core #506). Welche Rollen und Rechte erscheinen, bestimmt der
 * Core ({@see RightsOverview}); im bisherigen Modell {@see OwnRights}. Neue Rolle im Manifest: hier ergänzen (OwnRightsTest).
 */
final class AccessTexts implements DescribesRights
{
    /** @var array<string, array{string, string}> Rolle in config/access/core.php → Bezeichnung und Beschreibung */
    private const ROLES = [
        'reader' => ['Lesen', 'Sieht Einschulungen und den Stand der Zuteilung, ohne besondere Angaben.'],
        'editor' => ['Bearbeiten', 'Tägliche Arbeit am Übertritt, ohne AHV-Nummer und besondere Angaben.'],
        'secretariat' => ['Sekretariat', 'Wie «Bearbeiten», dazu AHV-Nummer und besondere Angaben der Gemeindeliste.'],
        'manager' => ['Leitung der Schülerverwaltung', 'Führt die Einschulung fachlich, mit Zuteilung, Klasseneinteilung und Weitergabe.'],
        'technician' => ['Technik', 'Betreut Einstellungen und System, ohne Daten von Lernenden.'],
        'developer' => ['Entwicklung', 'Entwicklermodus, ohne Daten von Lernenden und nicht in Produktion.'],
        'account_manager' => ['Kontoverwaltung', 'Verwaltet die Konten der Registry.'],
        'school_head' => ['Schulleitung Sek', 'Sieht und entscheidet Zuteilungen und sonderpädagogische Massnahmen.'],
        'special_needs' => ['Sonderpädagogik', 'Sieht und erfasst sonderpädagogische Massnahmen.'],
        'approver' => ['Zweite Person', 'Genehmigt heikle Schritte, die eine andere Person beantragt.'],
        'emergency' => ['Notfallkonto', 'Sieht nur den Zustand der Anbindung an EduKSX-Ident.'],
        'audit_hold' => ['Halt im Sicherheitsprotokoll', 'Setzt oder bestätigt einen Halt beim Löschen des Sicherheitsprotokolls.'],
        'subject_access' => ['Auskunft', 'Erstellt Auskünfte an betroffene Personen, soweit die eigenen Leserechte reichen.'],
        'primary_office_inviter' => ['Gemeinden einladen', 'Lädt die Schulverwaltungen der Primarschulgemeinden ein.'],
        'primary_office' => ['Schulverwaltung Primarschule', 'Liefert die Liste der eigenen Gemeinde.'],
        'primary_staff_manager' => ['Personen der eigenen Gemeinde', 'Erfasst Personen der eigenen Primarschulgemeinde.'],
    ];

    public function describeRole(string $role): ?array
    {
        $text = self::ROLES[$role] ?? null;

        return $text === null ? null : ['name' => $text[0], 'description' => $text[1]];
    }

    /** Bezeichnung aus dem Manifest, ohne die internen Kürzel der Datenklassen, z. B. «(K3)». */
    public function describeAbility(string $ability): ?string
    {
        $label = ((array) config('eduksx.access.abilities'))[$ability]['label'] ?? null;

        return is_string($label) ? self::plain($label) : null;
    }

    public static function plain(string $label): string
    {
        return (string) preg_replace(['/ \(K\d\)/', '/\bK\d–K\d\b/u'], ['', 'die weiteren Angaben'], $label);
    }

    public function basicRights(Authenticatable $account): array
    {
        return [
            'Eigene Rollen und Rechte ansehen',
            'Eigenes Passwort über die Anmeldeseite zurücksetzen',
            'Hilfe, Informationen zum Ablauf und Sitemap lesen',
        ];
    }

    public function organizationName(string $organizationId): ?string
    {
        return strtolower($organizationId) === Organization::id() ? RegistrySettings::school()['name'] : null;
    }

    /**
     * Noch keine Angabe: Die Adresse braucht eine eigene Einstellung, bei der die Schule bestätigt, dass es eine Funktionsadresse
     * ist (RU6). Sie erscheint erst zusammen mit `overview_roles`, also nach EduKSX-Ident auf Core 0.13.0.
     */
    public function assigningContact(string $organizationId): ?array
    {
        return null;
    }
}
