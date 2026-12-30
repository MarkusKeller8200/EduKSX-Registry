<?php

namespace App\Mail\Templates;

use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mail-Vorlagen (#315): Betreff und Text aus den Einstellungen (Vorgabe aus `MailTemplateCatalog`), Platzhalter
 * ersetzen, Pflicht-Platzhalter und Signatur sicherstellen.
 *
 * Ersetzt wird in einem Durchgang (`strtr`): Ein Wert, der selbst geschweifte Klammern enthält (z. B. ein Name), wird
 * nicht noch einmal ersetzt. Pflicht-Platzhalter (Link, Code, Zugang, Signatur) folgen am Schluss, wenn sie im Text
 * fehlen; im Betreff werden sie nie eingesetzt. So lässt sich ein Link weder entfernen noch verschieben.
 */
final class MailTemplates
{
    public const GROUP = 'Mail-Vorlagen';

    public const MAX_SUBJECT = 150;

    public const MAX_BODY = 4000;

    public const PREFIX = 'mail.template.';

    /** Platzhalter `{name}` in Mail- und Dokumentvorlagen. */
    public const TOKEN_PATTERN = '/\{([a-z_]+)\}/';

    /** Signatur der Schulverwaltung Sek (Entscheid Markus 14.12.2026). */
    public const SIGNATURE_SECONDARY = 'mail.signature.secondary';

    public const MAX_SIGNATURE = 1000;

    /** Platzhalter der Signatur der Sek (Angaben aus «Kontakt und Anschrift Sekundarschule»). */
    public const SIGNATURE_PLACEHOLDERS = ['schule', 'kontaktstelle', 'strasse', 'plz_ort', 'adresse', 'telefon', 'email_schule', 'kontakt'];

    public const DEFAULT_SIGNATURE = "{kontaktstelle}\n{schule}\n{strasse}\n{plz_ort}\n{telefon}\n{email_schule}";

    /**
     * Einstellungen der Vorlagen definieren (Gruppe «Mail-Vorlagen», nicht auf der Seite Einstellungen). Die Einladung
     * der Schulverwaltung Primar behält ihre bisherigen Schlüssel (`invitation.primary_*`, #157), damit gespeicherte
     * Texte gelten.
     */
    public static function define(Settings $settings): void
    {
        foreach (MailTemplateCatalog::all() as $key => $template) {
            foreach ($template['variants'] as $variant => $default) {
                [$subjectKey, $bodyKey] = self::keys($key, $variant);
                if ($subjectKey === RegistrySettings::INVITATION_SUBJECT) {
                    continue;   // in RegistrySettings definiert
                }
                $label = $template['label'].(count($template['variants']) > 1 ? ' – '.$default['label'] : '');
                $settings->define($subjectKey, [
                    'type' => 'text', 'label' => $label.': Betreff', 'max' => self::MAX_SUBJECT,
                    'default' => $default['subject'], 'group' => self::GROUP, 'hint' => '',
                ]);
                $settings->define($bodyKey, [
                    'type' => 'text', 'label' => $label.': Text', 'max' => self::MAX_BODY,
                    'default' => $default['body'], 'group' => self::GROUP, 'hint' => '',
                ]);
            }
        }
        $settings->define(self::SIGNATURE_SECONDARY, [
            'type' => 'text', 'label' => 'Signatur der Schulverwaltung Sek', 'max' => self::MAX_SIGNATURE,
            'default' => self::DEFAULT_SIGNATURE, 'group' => self::GROUP, 'hint' => '',
        ]);
    }

    /**
     * Schlüssel der Einstellungen für Betreff und Text.
     *
     * @return array{0: string, 1: string}
     */
    public static function keys(string $key, string $variant): array
    {
        if ($key === 'einladung-primar') {
            return [RegistrySettings::INVITATION_SUBJECT, RegistrySettings::INVITATION_TEXT];
        }

        // Schlüssel der Einstellungen ohne Bindestrich (eduksx/core: Kleinbuchstaben, Ziffern, _ und Punkte)
        $base = self::PREFIX.str_replace('-', '_', $key).'.'.$variant;

        return [$base.'.subject', $base.'.body'];
    }

    /**
     * Gespeicherter Betreff und Text (oder Vorgabe); bei unlesbaren Einstellungen die Vorgabe.
     *
     * @return array{subject: string, body: string}
     */
    public static function texts(string $key, string $variant): array
    {
        $default = MailTemplateCatalog::get($key)['variants'][$variant] ?? null;
        if ($default === null) {
            throw new \InvalidArgumentException("Unbekannte Mail-Vorlage «{$key}.{$variant}».");
        }
        [$subjectKey, $bodyKey] = self::keys($key, $variant);
        try {
            $settings = app(Settings::class);
            // eine leere Fassung gilt als Standard, auch jenem aus einer Eildatei (#969)
            $subject = trim($settings->string($subjectKey)) ?: trim((string) $settings->definition($subjectKey)->defaultValue());
            $body = trim($settings->string($bodyKey)) ?: trim((string) $settings->definition($bodyKey)->defaultValue());
        } catch (Throwable $e) {
            Log::warning('Mail-Vorlage nicht lesbar, Vorgabe verwendet', ['template' => $key, 'exception' => $e::class]);
            $subject = $body = '';
        }

        return [
            'subject' => $subject !== '' ? $subject : $default['subject'],
            'body' => $body !== '' ? $body : $default['body'],
        ];
    }

    /**
     * Betreff: eine Zeile, Platzhalter ersetzt, Pflicht-Platzhalter entfernt (nie Links im Betreff).
     *
     * @param  array<string, string>  $values
     */
    public static function renderSubject(string $subject, array $values): string
    {
        $replace = [];
        foreach ($values as $name => $value) {
            // Pflichtteile und Namen nie im Betreff (Auflage 1200), auch wenn eine Einstellung anders gesetzt wurde
            $replace['{'.$name.'}'] = in_array($name, MailTemplateCatalog::NOT_IN_SUBJECT, true) ? '' : (string) preg_replace('/\s+/', ' ', $value);
        }

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', strtr($subject, $replace))), 0, 200);
    }

    /**
     * Textfassung: Vorlage mit Pflichtteilen (`compose`), ohne die Sternchen für fett, mit allen Werten.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $required
     */
    public static function renderBody(string $body, array $values, array $required): string
    {
        return self::text(self::compose($body, $required), $values);
    }

    /**
     * Textfassung einer bereits zusammengestellten Vorlage.
     *
     * @param  array<string, string>  $values
     */
    public static function text(string $source, array $values): string
    {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", self::replace(MailMarkup::plain($source), $values)));
    }

    /**
     * Fehlende Pflicht-Platzhalter anfügen (die Signatur zuletzt); Platzhalter bleiben stehen. Daraus entstehen Text- und
     * HTML-Fassung.
     *
     * @param  list<string>  $required
     */
    public static function compose(string $body, array $required): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $body);
        $missing = array_values(array_filter($required, fn (string $name): bool => ! str_contains($text, '{'.$name.'}')));
        // fehlende Pflichtteile vor dem Absatz mit der Signatur (Gruss), sonst am Schluss; die Signatur zuletzt
        $parts = implode('', array_map(fn (string $name): string => '{'.$name."}\n\n", array_diff($missing, ['signatur'])));
        $signature = strrpos($text, '{signatur}');
        if ($parts !== '' && $signature !== false) {
            $paragraph = strrpos(substr($text, 0, $signature), "\n\n");
            $at = $paragraph === false ? 0 : $paragraph + 2;
            $text = substr($text, 0, $at).$parts.substr($text, $at);
        } elseif ($parts !== '') {
            $text = rtrim($text)."\n\n".rtrim($parts);
        }
        if (in_array('signatur', $missing, true)) {
            $text = rtrim($text)."\n\n{signatur}";
        }

        return $text;
    }

    /**
     * «der Primarschulgemeinde {gemeinde}»: Beginnt der Name selbst mit «Primarschulgemeinde», «Primarschule» oder
     * «Schulgemeinde», entfällt das Wort davor.
     *
     * @param  array<string, string>  $values
     */
    public static function withoutDoubleKind(string $source, array $values): string
    {
        return preg_match('/^(Primarschul|Schul)/u', $values['gemeinde'] ?? '') === 1 ? str_replace('Primarschulgemeinde {gemeinde}', '{gemeinde}', $source) : $source;
    }

    /**
     * Platzhalter in einem Durchgang ersetzen; auch für Dokumentvorlagen (#585).
     *
     * @param  array<string, string>  $values
     */
    public static function replace(string $text, array $values): string
    {
        $replace = [];
        foreach ($values as $name => $value) {
            $replace['{'.$name.'}'] = $value;
        }

        return strtr($text, $replace);
    }

    /**
     * Betreff und Text einer Vorlage mit Werten.
     *
     * @param  array<string, string>  $values  eigene Werte der Mail (ohne schule, kontakt, signatur)
     * @return array{subject: string, body: string, source: string, values: array<string, string>} `source` und `values` für die
     *                                                                                             HTML-Fassung (`MailMarkup`)
     */
    public static function render(string $key, string $variant, array $values, ?string $signature = null): array
    {
        $template = MailTemplateCatalog::get($key) ?? throw new \InvalidArgumentException("Unbekannte Mail-Vorlage «{$key}».");
        $texts = self::texts($key, $variant);
        $all = self::commonValues($signature) + $values;

        $source = self::withoutDoubleKind(self::compose($texts['body'], $template['required']), $all);

        return [
            'subject' => self::renderSubject($texts['subject'], $all),
            'body' => self::text($source, $all),
            'source' => $source,
            'values' => $all,
        ];
    }

    /**
     * Adresse einer Website im Text (Auflage 1203): Links setzt nur Registry über Platzhalter ein; Vorlagen und Signaturen
     * enthalten keine eigenen.
     */
    public static function containsUrl(string $text): bool
    {
        return preg_match('~(https?:|ftp:|mailto:|www\.|\b[a-z0-9-]+\.(ch|com|net|org|info|li|de|at|io|app|example)(/|\b(?!@)))~iu', self::withoutEmails($text)) === 1;
    }

    private static function withoutEmails(string $text): string
    {
        return (string) preg_replace('/[^\s@]+@[^\s@]+/u', '', $text);
    }

    /**
     * Werte, die jede Vorlage kennt: Schule, Kontakt und Signatur (ohne Signatur der Gemeinde: die der Sek).
     *
     * @return array<string, string>
     */
    public static function commonValues(?string $signature = null): array
    {
        $signature = trim((string) $signature);

        return self::schoolValues() + ['signatur' => $signature !== '' ? $signature : self::secondarySignature()];
    }

    /** Signatur der Schulverwaltung Sek: Vorlage mit den Angaben der Schule, leere Zeilen entfallen. */
    public static function secondarySignature(?string $template = null): string
    {
        if ($template === null) {
            try {
                $settings = app(Settings::class);
                $template = trim($settings->string(self::SIGNATURE_SECONDARY)) ?: trim((string) $settings->definition(self::SIGNATURE_SECONDARY)->defaultValue());
            } catch (Throwable) {
                $template = '';
            }
            $template = $template !== '' ? $template : self::DEFAULT_SIGNATURE;
        }
        $replace = [];
        foreach (self::schoolValues() as $name => $value) {
            $replace['{'.$name.'}'] = $value;
        }
        $lines = array_filter(
            array_map('rtrim', explode("\n", strtr(str_replace(["\r\n", "\r"], "\n", $template), $replace))),
            fn (string $line): bool => trim($line) !== '',
        );

        return implode("\n", $lines);
    }

    /**
     * Angaben der Sekundarschule für Platzhalter (aus «Kontakt und Anschrift Sekundarschule»).
     *
     * @return array{schule: string, kontakt: string, kontaktstelle: string, strasse: string, plz_ort: string, adresse: string, telefon: string, email_schule: string}
     */
    public static function schoolValues(): array
    {
        // Angaben aus «Kontakt und Anschrift Sekundarschule» (#314); ohne Website (Auflage 1203: keine Links)
        $values = RegistrySettings::contactPlaceholders();
        unset($values['website']);

        return $values;
    }

    /**
     * Platzhalter im Text, die die Vorlage nicht kennt.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    public static function unknown(string $text, array $known): array
    {
        preg_match_all(self::TOKEN_PATTERN, $text, $matches);

        return array_values(array_diff(array_unique($matches[1]), $known));
    }

    /**
     * Der Dialog setzt die Signatur schon im Text ein. Ohne diesen Schritt gälte der Pflicht-Platzhalter als fehlend und die
     * Signatur stünde ein zweites Mal am Schluss.
     */
    public static function unresolvedSignature(string $body, string $signature): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $signature = trim(str_replace(["\r\n", "\r"], "\n", $signature));
        $at = $signature === '' || str_contains($body, '{signatur}') ? false : strrpos($body, $signature);

        return $at === false ? $body : substr_replace($body, '{signatur}', $at, strlen($signature));
    }
}
