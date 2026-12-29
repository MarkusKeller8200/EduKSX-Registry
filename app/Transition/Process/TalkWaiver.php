<?php

namespace App\Transition\Process;

use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\DigitalSignature;
use App\Signature\PaperConfirmation;
use App\Support\Features;
use App\Transition\Form\DocumentCodes;

/**
 * Verzicht der Eltern auf das Übertrittsgespräch (#879, U135, löst U35 ab): Jede Schulgemeinde schaltet ihn selbst ein, ab Werk aus.
 * Wird verzichtet, unterschreiben alle erfassten Erziehungsberechtigten das Übertrittsformular mit Deepsign; Papier und Unterschrift vor
 * Ort genügen nicht. Wer digital nicht erreichbar ist, kommt zum Gespräch. Früher erfasste Einigungen auf dem Korrespondenzweg bleiben.
 */
final class TalkWaiver
{
    public const NOT_ALLOWED = 'Ein Verzicht auf das Gespräch ist hier nicht möglich. Bitte führen Sie das Gespräch und tragen Sie das Datum ein.';

    public const CORRESPONDENCE_ENDED = '«Auf dem Korrespondenzweg» gibt es nicht mehr. Bitte wählen Sie die Art des Gesprächs neu.';

    public const UNREACHABLE = 'Ohne Gespräch unterschreiben alle Eltern mit Deepsign. Nicht alle sind digital erreichbar. Bitte führen Sie ein Gespräch.';

    public const SAME_ADDRESS = 'Ohne Gespräch unterschreiben alle Eltern mit Deepsign. Dafür braucht jede Person eine eigene E-Mail-Adresse.';

    /** nach dem Abschluss: vor Ort und auf Papier geht hier nicht */
    public const REOPEN = 'Eine Person, deren Unterschrift es braucht, ist digital nicht erreichbar. Weil die Eltern auf das Gespräch verzichtet haben, gilt nur die digitale Unterschrift. Bitte die E-Mail-Adresse ergänzen oder das Formular wieder öffnen und ein Gespräch führen.';

    public const DIGITAL_ONLY = 'Dieses Dokument gilt nur mit der digitalen Unterschrift (Deepsign).';

    /** Die Schulgemeinde lässt den Verzicht zu, und die Sekundarschule lässt Deepsign ohne Papier gelten. */
    public static function allowed(TransitionStudent $student): bool
    {
        return self::ready() && ($student->municipality->talk_waiver_allowed ?? false);
    }

    public static function ready(): bool
    {
        return Features::deepsign() && DigitalSignature::deepsignSufficient();
    }

    public static function chosen(?PlacementDecision $first): bool
    {
        return $first?->conversation_mode === ConversationMode::Waived->value;
    }

    /**
     * Gilt für dieses Dokument nur die digitale Unterschrift? Übertrittsformular und ZE1. Ein ZE2 als eigenes Dokument und die Beilage nie;
     * steht der ZE2 im Formular der Sekundarschule, ist es ein Blatt mit einer Unterschrift.
     */
    public static function digitalOnly(TransitionStudent $student, string $document): bool
    {
        return self::chosen($student->placementDecisions->firstWhere('stage', 1))
            && ($document === DocumentCodes::FIRST_DECISION || PaperConfirmation::kindFor($student, $document) === SignatureRequest::KIND_FORM);
    }

    /** Warum sich ein Formular ohne Gespräch nicht abschliessen lässt; null = möglich. */
    public static function problem(TransitionStudent $student): ?string
    {
        $parents = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental());

        return match (true) {
            ! self::allowed($student) => self::NOT_ALLOWED,
            $parents->isEmpty() || ! $parents->every(fn (TransitionGuardian $g): bool => $g->receivesMail()) => self::UNREACHABLE,
            $parents->map(fn (TransitionGuardian $g): string => strtolower(trim((string) $g->email)))->unique()->count() !== $parents->count() => self::SAME_ADDRESS,
            default => null,
        };
    }
}
