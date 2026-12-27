<?php

namespace App\Transition\Process;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\ParentConsent;

/**
 * Berechneter Stand eines Kindes im Übertritt (#66, U30): keine Klartext-Statusspalte (Auflage 12), alles aus Formular
 * und Zuteilungsentscheiden. Ablauf: offen → in Arbeit → abgeschlossen (ZE1 bzw. ZE2 einverstanden) oder
 * Schulpflegeentscheid verlangt → an die Schulpflege überwiesen → von der Schulpflege entschieden → eröffnet →
 * Rekurs hängig → Rekurs entschieden. Jederzeit möglich: «tritt nicht ein» (#67, U31, geht allem vor).
 *
 * Ohne placement_decisions.read_sensitive nur der neutrale Stand (offen, in Arbeit, abgeschlossen): weder Ergebnis noch
 * Schulpflege noch «Rekurs hängig» (Datenschutz-Auflage 196). Die Relationen `form` und `placementDecisions` sollten
 * geladen sein (Listen).
 */
enum StudentStage: string
{
    case Open = 'open';
    case Draft = 'draft';
    case Submitted = 'submitted';
    case AgreedFirst = 'agreed_ze1';
    case AgreedSecond = 'agreed_ze2';
    case BoardRequested = 'school_board';
    case BoardReferred = 'board_referred';
    case BoardDecided = 'board_decided';
    case BoardNotified = 'board_notified';
    case AppealPending = 'appeal_pending';
    case AppealDecided = 'appeal_decided';
    case NotEntering = 'not_entering';

    public static function of(TransitionStudent $student, bool $withResult): self
    {
        // «nicht eintretend» (#67, U31): auch ohne read_sensitive sichtbar, kein Inhalt der Zuteilung
        if ($student->not_entering_at !== null) {
            return self::NotEntering;
        }
        $form = $student->form;
        /** @var array<int, PlacementDecision> $decisions */
        $decisions = $student->placementDecisions->keyBy('stage')->all();
        $first = $decisions[1] ?? null;
        if ($first === null && $form === null) {
            return self::Open;
        }
        if ($form?->submitted_at === null) {
            return self::Draft;
        }
        if (! $withResult) {
            return self::Submitted;
        }
        if ($first?->parent_consent === ParentConsent::Agreed->value) {
            return self::AgreedFirst;
        }
        if (($decisions[2] ?? null)?->parent_consent === ParentConsent::Agreed->value) {
            return self::AgreedSecond;
        }
        $board = $decisions[3] ?? null;

        return match (true) {
            $board?->appeal_decided_on !== null => self::AppealDecided,
            $board?->appeal_filed_on !== null => self::AppealPending,
            $board?->notified_on !== null => self::BoardNotified,
            $board?->decided_on !== null => self::BoardDecided,
            $board?->referred_on !== null => self::BoardReferred,
            default => self::BoardRequested,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Offen',
            self::Draft => 'In Arbeit',
            self::Submitted => 'Abgeschlossen',
            self::AgreedFirst => 'Abgeschlossen – einverstanden (ZE1)',
            self::AgreedSecond => 'Abgeschlossen – einverstanden (ZE2)',
            self::BoardRequested => 'Nicht einverstanden – Entscheid der Schulpflege verlangt',
            self::BoardReferred => 'An die Schulpflege überwiesen',
            self::BoardDecided => 'Von der Schulpflege entschieden',
            self::BoardNotified => 'Entscheid der Schulpflege eröffnet',
            self::AppealPending => 'Rekurs hängig',
            self::AppealDecided => 'Rekurs entschieden',
            self::NotEntering => 'Tritt nicht in die Sekundarschule ein',
        };
    }

    /** Schulpflege bzw. Rekurs betroffen: Stufe 3 darf erfasst werden (ZE2 «nicht einverstanden»). */
    public function needsBoard(): bool
    {
        return in_array($this, [self::BoardRequested, self::BoardReferred, self::BoardDecided, self::BoardNotified, self::AppealPending, self::AppealDecided], true);
    }
}
