<?php

namespace App\Mail\Templates;

use App\Mail\ParentInvitationMail;
use App\Mail\ParentPersonCodeMail;
use App\Mail\ParentPersonInvitationMail;
use App\Mail\SecondTalkNoticeMail;

/**
 * Vorschau einer Mail vor dem Versand (#837): die geltende Vorlage mit Beispielwerten. Die Seite darf Werte ergänzen, die sie ohnehin
 * zeigt (Datum, Ort, Name). Es wird nichts gelesen, gespeichert, protokolliert oder verschickt; Link, Code und Schutzhinweis bleiben
 * immer Beispiele (Auflage 2199).
 *
 * @phpstan-import-type Block from MailMarkup
 */
final class MailPreview
{
    /** Höchstlänge eines Werts der Seite */
    public const MAX_VALUE = 2000;

    /** Vorlagen mit eigenem Betreff bzw. Text aus dem Versandfenster */
    private const OWN_SUBJECT = ['einladung-primar', 'eltern-einladung'];

    private const OWN_BODY = ['einladung-primar'];

    /** Beispielwert eines Platzhalters; Angaben der Schule und die Signatur sind die echten. */
    public static function example(string $name): string
    {
        $school = MailTemplates::schoolValues()[$name] ?? '';

        return match (true) {
            $name === 'signatur' => MailTemplates::secondarySignature(),
            $school !== '' => $school,
            default => MailTemplateCatalog::PLACEHOLDERS[$name][1] ?? '',
        };
    }

    /**
     * @param  array<array-key, mixed>  $given  Werte der Seite je Platzhalter
     * @return array{subject: string, blocks: list<Block>, municipality_signature: bool}|null null = Vorlage oder Fassung unbekannt
     */
    public static function of(string $key, string $variant, array $given = [], ?string $signature = null, string $subject = '', string $body = ''): ?array
    {
        $template = MailTemplateCatalog::get($key);
        if ($template === null || ! isset($template['variants'][$variant])) {
            return null;
        }
        if ($key === 'zweites-gespraech') {
            $given = self::secondTalk($variant, $given);
        }
        // ohne Brief (#745) schreibt die Klassenlehrperson weder Betreff noch Text
        $neutral = $key === 'eltern-einladung' && $variant === MailTemplateCatalog::WITHOUT_LETTER;
        if ($neutral) {
            $given = ['einladungstext' => ParentInvitationMail::NEUTRAL_INTRO, 'hinweis_provisorisch' => ''] + $given;
        }
        $values = [];
        foreach (MailTemplateCatalog::placeholders($key) as $name) {
            // ein leeres Feld kommt als null an (ConvertEmptyStringsToNull): Der Teil fehlt dann auch in der Mail
            $value = array_key_exists($name, $given) ? $given[$name] ?? '' : null;
            $values[$name] = is_string($value) && ! in_array($name, MailTemplateCatalog::REQUIRED, true) && ! in_array($name, MailTemplateCatalog::COMMON, true)
                ? mb_substr(str_replace(["\r\n", "\r"], "\n", $value), 0, self::MAX_VALUE)
                : self::example($name);
        }
        // fester Hinweis der Einladung einer zweiten Person (#846), wie ihn der Versand einsetzt
        $notice = match ($key) {
            'eltern-person-einladung' => ParentPersonInvitationMail::notice($values['gueltig_bis']),
            'eltern-person-code' => ParentPersonCodeMail::notice($values['gueltig_bis']),
            default => null,
        };
        if ($notice !== null) {
            $values['schutzhinweis'] = $notice;
        }
        if ($signature !== null) {
            $values['signatur'] = $signature;
        }
        $texts = MailTemplates::texts($key, $variant);
        // eigene Texte nur dort, wo sie auch der Versand annimmt
        if ($subject !== '' && ! $neutral && in_array($key, self::OWN_SUBJECT, true)) {
            $texts['subject'] = mb_substr($subject, 0, MailTemplates::MAX_SUBJECT);
        }
        if ($body !== '' && in_array($key, self::OWN_BODY, true)) {
            $texts['body'] = mb_substr(MailTemplates::unresolvedSignature($body, $values['signatur']), 0, MailTemplates::MAX_BODY);
        }

        return [
            'subject' => MailTemplates::renderSubject($texts['subject'], $values),
            'blocks' => MailMarkup::blocks(MailTemplates::compose($texts['body'], $template['required']), $values),
            'municipality_signature' => $signature === null && $template['signature'] === 'municipality',
        ];
    }

    /**
     * Sätze zum Zweitgespräch wie im Versand. `termin` leer = noch offen, fehlt er, bleibt der Termin ein Beispiel.
     *
     * @param  array<array-key, mixed>  $given
     * @return array<array-key, mixed>
     */
    private static function secondTalk(string $audience, array $given): array
    {
        $date = $given['termin'] ?? '';
        $place = $given['ort'] ?? '';
        $open = array_key_exists('termin', $given) && $date === '';
        $lines = is_string($date) && array_key_exists('termin', $given)
            ? ['termin_zeilen' => SecondTalkNoticeMail::appointmentLines($open ? null : $date, is_string($place) && $place !== '' ? $place : SecondTalkNoticeMail::PLACE_OPEN)]
            : [];

        return $lines + SecondTalkNoticeMail::phrases($audience, $open, ($given['geaendert'] ?? '') === 'ja', ($given['von_klassenlehrperson'] ?? '') === 'ja') + $given;
    }
}
