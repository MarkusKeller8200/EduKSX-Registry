<?php

namespace App\Signature;

use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Process\TalkWaiver;

/**
 * Ersetzt die digitale Unterschrift das Papier (#731, ergänzt Auflage 610)? Die Schule hält unter «Administration ›
 * Einstellungen» fest, für welchen Weg sie das rechtlich bestätigt hat; Vorgabe ist «nein», dann gilt wie bisher das
 * Papier. Betrifft Übertrittsformular, Zuteilungsentscheid 1 und 2, nie die Rückseite. Papier bleibt immer möglich, ausser die Eltern verzichten auf das Gespräch ({@see TalkWaiver}).
 *
 * Alle Hinweise auf den Papierausdruck stehen hier, damit Seiten, Elterninfo und Mails dasselbe sagen.
 */
final class DigitalSignature
{
    public const NONE = 'none';

    public const DEEPSIGN = 'deepsign';

    public const BOTH = 'both';

    public const CHOICES = [
        self::NONE => 'Nein, es gilt immer das Papier',
        self::DEEPSIGN => 'Ja, nur für Deepsign',
        self::BOTH => 'Ja, für Deepsign und die Unterschrift vor Ort',
    ];

    /** Genügt eine Unterschrift mit Deepsign ohne Papier? */
    public static function deepsignSufficient(): bool
    {
        return in_array(RegistrySettings::digitalSignature(), [self::DEEPSIGN, self::BOTH], true);
    }

    /** Genügt eine Unterschrift vor Ort ohne Papier? */
    public static function onsiteSufficient(): bool
    {
        return RegistrySettings::digitalSignature() === self::BOTH;
    }

    /**
     * Kinder, bei denen trotz Unterschrift noch das Blatt fehlt.
     *
     * @param  array<string, int>  $channels  Weg der Unterschrift (TeacherChecklist::CHANNELS) → Anzahl Kinder
     */
    public static function paperMissing(array $channels): int
    {
        return (self::deepsignSufficient() ? 0 : ($channels['digital'] ?? 0)) + (self::onsiteSufficient() ? 0 : ($channels['onsite'] ?? 0));
    }

    /** Hinweis für Klassenlehrpersonen und Verwaltung (auch Platzhalter {papierhinweis}). */
    public static function paperHint(): string
    {
        $choice = RegistrySettings::digitalSignature();

        return match ($choice === self::DEEPSIGN && ! Features::deepsign() ? self::NONE : $choice) {
            self::BOTH => 'Digital oder vor Ort unterschriebene Formulare brauchen keinen Papierausdruck.',
            self::DEEPSIGN => 'Mit Deepsign unterschriebene Formulare brauchen keinen Papierausdruck. Bei der Unterschrift vor Ort lassen Sie bitte zusätzlich den Papierausdruck unterschreiben.',
            default => 'Lassen Sie bitte in jedem Fall zusätzlich den Papierausdruck unterschreiben.',
        };
    }

    /**
     * Hinweis zur Rechtswirkung bei der Unterschrift vor Ort (Auflage 610); null = sie genügt. Die Rückseite nennt er nur,
     * wenn die Person sie hier ohnehin zum Unterschreiben sieht (Auflage 632).
     */
    public static function onsiteNote(bool $withSpecialNeeds): ?string
    {
        return match (true) {
            ! self::onsiteSufficient() => OnsiteSignatures::LEGAL_NOTE,
            $withSpecialNeeds => 'Die Unterschrift vor Ort genügt, ausser für die Beilage «Fördermassnahmen»: Lassen Sie diese bitte zusätzlich auf Papier unterschreiben.',
            default => null,
        };
    }
}
