<?php

namespace App\Transition\Assistant;

use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureWorkflow;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\ReviewState;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\ConversationMode;
use App\Transition\SchoolModel;

/**
 * Checkliste der Klassenlehrperson je Kind (#110, Schritte 6–7, Plan P1): Gespräch → Formular → Unterschrift →
 * Abschluss, dazu «Rückfrage der Verwaltung» (#113). Nur Ja/Nein-Stände der eigenen Klasse; keine Elternadressen,
 * keine Einzelheiten der digitalen Unterschrift, nichts von der Rückseite (Auflage 248). Abschluss = Formular
 * abgeschlossen und nicht in Rückfrage. Relationen `form`, `placementDecisions` und `signatureRequests` geladen.
 */
final class TeacherChecklist
{
    public const ITEMS = [
        'conversation' => 'Gespräch',
        'form' => 'Formular',
        'signature' => 'Unterschrift',
        'submitted' => 'Abschluss',
    ];

    /**
     * @param  bool  $protected  false = Zugang ohne besonders schützenswerte Angaben: Eine fehlende Rückseite steht auch nicht mittelbar darin (#510, Auflage 2138)
     * @return array{conversation: bool, form: bool, signature: bool, submitted: bool, query: bool}
     */
    public static function of(TransitionStudent $student, TransitionFormService $forms, bool $protected = true): array
    {
        $form = $student->form;
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $submitted = $form?->submitted_at !== null;

        return [
            'conversation' => $first !== null && ($first->conversation_held_on !== null || in_array($first->conversation_mode, ConversationMode::WITHOUT_TALK, true)),
            'form' => $submitted || ($form !== null && array_diff_key($forms->missing($student), $protected ? [] : ['special_needs' => true]) === []),
            // nur die Dokumente ohne Rückseite: «Rückseite auf Papier» zählt nicht als Unterschrift (Auflage 248, Z7, #202)
            'signature' => self::signed($student),
            'submitted' => $submitted,
            'query' => ReviewState::of($form) === ReviewState::Query,
        ];
    }

    /** Wege der Unterschrift, vom verbindlichsten an; ohne Bestätigung der Schule gilt in jedem Fall das Papier (U75, AD80). */
    public const CHANNELS = ['paper', 'digital', 'onsite'];

    /**
     * Alle nötigen Dokumente ausser der Rückseite (Auflage 248) unterschrieben: Formular bzw. Zuteilungsentscheid 1 und,
     * ohne Formular der Sekundarschule bei Nichteinigung, der Zuteilungsentscheid 2 als eigenes Dokument (#124). Digital
     * (Deepsign), auf Papier bestätigt (Papier zuordnen, Entscheid 11.12.2026) oder vor Ort unterschrieben (#201, U44).
     * Auch für die Erinnerung an fehlende Unterschriften (#326, Auflage 1240).
     */
    public static function signed(TransitionStudent $student): bool
    {
        return self::channel($student) !== null;
    }

    /**
     * Weg der Unterschrift eines Kindes (#673): genau einer, damit kein Kind doppelt zählt. Je Dokument gilt der
     * verbindlichste Weg, für das Kind der schwächste seiner Dokumente: «Papier» heisst, dass jedes Blatt vorliegt.
     *
     * @return 'paper'|'digital'|'onsite'|null null = mindestens eine Unterschrift fehlt
     */
    public static function channel(TransitionStudent $student): ?string
    {
        $kinds = array_diff(SignatureWorkflow::kinds($student), [SignatureRequest::KIND_SPECIAL_NEEDS]);
        $weakest = 0;
        foreach ($kinds as $kind) {
            $rank = match (true) {
                self::onPaper($student, $kind) => 0,
                $student->signatureRequests->contains(
                    fn (SignatureRequest $r): bool => $r->document_kind === $kind && in_array($r->status, ['completed', 'stored'], true),
                ) => 1,
                OnsiteSignatures::completedKind($student, $kind) => 2,
                default => null,
            };
            if ($rank === null) {
                return null;
            }
            $weakest = max($weakest, $rank);
        }

        return self::CHANNELS[$weakest];
    }

    /** Dokument des Auftrags auf Papier bestätigt? «Formular» = Formular der Sekundarschule bzw. sonst ZE1. */
    private static function onPaper(TransitionStudent $student, string $kind): bool
    {
        $document = match ($kind) {
            SignatureRequest::KIND_FORM => SchoolModel::schoolFormFor($student) ? DocumentCodes::FORM : DocumentCodes::FIRST_DECISION,
            SignatureRequest::KIND_SECOND_DECISION => DocumentCodes::SECOND_DECISION,
            default => null,
        };

        return $document !== null && PaperConfirmation::confirmedOn($student, $document) !== null;
    }
}
