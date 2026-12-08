<?php

namespace App\Transition\Assistant;

use Illuminate\Support\Carbon;

/**
 * Ein Schritt des Assistenten «Ablauf» je Einschulung (#110, Plan P1). Jeder Schritt ist eine eigene Klasse in
 * `Steps/` und wird dort per Verzeichnis-Scan gefunden ({@see StepRegistry}); spätere Pakete legen nur Dateien an oder
 * ersetzen sie. Der Stand wird nur berechnet, nie von Hand gesetzt (E2). Schritte speichern nichts und zeigen keine
 * Kindernamen (E8); Zahlen zu ZE2, Schulpflege und Rekurs nur mit placement_decisions.read_sensitive (Auflage 242).
 */
interface AssistantStep
{
    /** Eindeutiger, fester Schlüssel (z. B. «invitations»). */
    public function key(): string;

    /** Reihenfolge 10, 20, … 120; eindeutig. */
    public function order(): int;

    public function label(): string;

    /** Zuständige Stelle, z. B. «Verwaltung Sek». */
    public function office(): string;

    /** Schritt für diese Person sichtbar (Ansicht je Stelle). */
    public function visible(RoundSnapshot $snapshot): bool;

    public function state(RoundSnapshot $snapshot): StepState;

    /** Fortschritt in Worten, nur Zahlen (z. B. «3 von 5 Gemeinden»); null = keiner. */
    public function progress(RoundSnapshot $snapshot): ?string;

    /** Frist aus dem Terminplan (U28); null = keine. */
    public function deadline(RoundSnapshot $snapshot): ?Carbon;

    /**
     * Link auf die bestehende Funktion, nur mit dem Recht der Zielseite; null = kein Link (kein toter Link bei «folgt»).
     *
     * @return array{href: string, label: string}|null
     */
    public function link(RoundSnapshot $snapshot): ?array;

    /** Kurzer Hinweis, z. B. was mit einem späteren Paket folgt. */
    public function note(RoundSnapshot $snapshot): ?string;
}
