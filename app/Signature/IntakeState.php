<?php

namespace App\Signature;

/** Status eines Blatts im Dokumenteneingang (#707), gleich für «Papier zuordnen» und «Scan einlesen». */
enum IntakeState: string
{
    /** Bestätigung und, beim Scan, verschlüsselte Ablage möglich */
    case Recognized = 'recognized';
    /** Auf dem Blatt kann die AHV-Nummer stehen: nur das Papier zählt (Auflage 1530) */
    case PaperOnly = 'paper_only';
    /** kein, falscher oder unbekannter Code, ohne Unterschied (Auflage 773) */
    case Unknown = 'unknown';
    /** Papier bestätigt und, wo möglich, Scan abgelegt */
    case Existing = 'existing';
    /** älterer Stand, noch nicht abgeschlossen oder kein Recht */
    case Invalid = 'invalid';
    /** in diesem Stapel verarbeitet */
    case Processed = 'processed';
}
