<?php

namespace App\Signature;

use App\Http\Controllers\Verwaltung\SignatureController as AdminSignatureController;
use App\Models\AccessLink;
use App\Models\OnsiteSignature;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Deadline;
use App\Transition\Form\DocumentCodes;
use App\Transition\ParentConsent;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44, Auflagen 606–613): einfache elektronische Unterschrift
 * der Erziehungsberechtigten (1–2, wie im Formular erfasst) und der Klassenlehrperson im Gespräch, auf dem Gerät der
 * Schule bzw. der Klassenlehrperson. Dritter Weg neben Deepsign (AES) und Papier mit Code.
 *
 * - Dokumente wie bei Deepsign (SignatureWorkflow::kinds): Formular der Sekundarschule bzw. ZE1, ZE2 als eigenes
 *   Dokument, Rückseite (nur mit frischem Code wie die Rückseite selbst, TransitionSession::specialNeedsAllowed). Die
 *   Lehrperson der Sekundarschule und die Schulleitung unterschreiben nicht vor Ort (nur KLP und Eltern); das Kind nur,
 *   wenn eine Vorlage es verlangt – keine der heutigen Vorlagen hat ein Feld dafür (Auflage 609).
 * - Erst nach dem Abschluss des Formulars (dann ist es für die KLP ohnehin gesperrt) und vor Ablauf der Frist. Haben
 *   alle nötigen Personen eines Dokuments unterschrieben, gilt es als «vor Ort unterschrieben»; danach lässt sich keine
 *   Unterschrift dieses Dokuments mehr ersetzen (Änderung nur über das Wiederöffnen durch die Verwaltung).
 * - Die erste Unterschrift vor Ort zieht einen laufenden Deepsign-Auftrag desselben Dokuments zurück (wie Papier).
 * - Bild (PNG, neu kodiert, SignatureImage) oder eingetippter Name, verschlüsselt (OnsiteSignature, Auflage 607); nie
 *   in Protokollen, Exporten, Mails, der API oder der Historie (Datenklasse S, nur «changed»).
 * - Gelöscht mit dem Kind (cascade), beim Wiederöffnen und bei «nicht eintretend» (forget, Auflage 608).
 * - Rechtswirkung ZU PRÜFEN (Auflage 610): bis zur Klärung massgebend bleibt das unterschriebene Blatt bzw. Deepsign.
 */
final class OnsiteSignatures
{
    public const GUARDIAN_1 = 'guardian_1';

    public const GUARDIAN_2 = 'guardian_2';

    public const TEACHER = 'teacher';

    public const ROLES = [self::GUARDIAN_1, self::GUARDIAN_2, self::TEACHER];

    /** Spalten ohne Inhalt (Bild, Name) für Listen und Stände */
    public const LIST_COLUMNS = ['id', 'organization_id', 'transition_student_id', 'document', 'signer_role', 'signed_at', 'lock_version'];

    /** Hinweis zur Rechtswirkung (Auflage 610) */
    public const LEGAL_NOTE = 'Die Unterschrift vor Ort ersetzt bis zur Klärung der Rechtswirkung nicht das unterschriebene Blatt bzw. die Unterschrift mit Deepsign.';

    /** Information für die Eltern (Auflage 611) */
    public const PARENT_INFO = 'Die Unterschrift wird nur gespeichert, um sie in dieses Dokument zu setzen. Sie liegt verschlüsselt bei der Sekundarschule und wird gelöscht, sobald das Formular wieder geöffnet wird, das Kind nicht in die Sekundarschule eintritt oder die Übertrittsdaten gelöscht werden.';

    public const DONE = 'Unterschrift übernommen.';

    public const COMPLETE = 'Dieses Dokument ist vor Ort unterschrieben. Änderungen sind nur über die Verwaltung (Wiederöffnen) möglich.';

    public const ALREADY_SIGNED = 'Dieses Dokument ist bereits mit Deepsign oder auf Papier unterschrieben.';

    public const STALE = 'Die Unterschrift wurde inzwischen geändert. Bitte die Seite neu laden.';

    public function __construct(private readonly SignatureWorkflow $workflow) {}

    /**
     * Dokumente mit Unterschrift vor Ort: Dokument (DocumentCodes) → Auftragsart (SignatureWorkflow::kinds).
     *
     * @return array<string, string>
     */
    public static function documents(TransitionStudent $student): array
    {
        $documents = [];
        foreach (SignatureWorkflow::kinds($student) as $kind) {
            $documents[self::documentFor($student, $kind)] = $kind;
        }

        return $documents;
    }

    /** Dokument zu einer Auftragsart: «Formular» ist ohne Formular der Sekundarschule der ZE1 (#124, M6). */
    public static function documentFor(TransitionStudent $student, string $kind): string
    {
        return match ($kind) {
            SignatureRequest::KIND_SECOND_DECISION => DocumentCodes::SECOND_DECISION,
            SignatureRequest::KIND_SPECIAL_NEEDS => DocumentCodes::SPECIAL_NEEDS,
            default => SchoolModel::schoolFormFor($student) ? DocumentCodes::FORM : DocumentCodes::FIRST_DECISION,
        };
    }

    /**
     * Nötige Personen: Erziehungsberechtigte an Position 1 und 2 (wie im Formular erfasst) und die Klassenlehrperson.
     *
     * @return array<string, string> Rolle → Bezeichnung (ohne Namen)
     */
    public static function signers(TransitionStudent $student): array
    {
        $signers = [];
        foreach ([1 => self::GUARDIAN_1, 2 => self::GUARDIAN_2] as $position => $role) {
            $guardian = self::guardian($student, $position);
            if ($guardian !== null) {
                $signers[$role] = $guardian->relationship_type->label();
            }
        }
        $signers[self::TEACHER] = 'Klassenlehrperson';

        return $signers;
    }

    /** Erziehungsberechtigte Person an Position 1 bzw. 2 mit Namen, sonst null. */
    public static function guardian(TransitionStudent $student, int $position): ?TransitionGuardian
    {
        $guardian = $student->guardians->firstWhere('position', $position);

        return $guardian !== null && trim($guardian->first_name.' '.$guardian->last_name) !== '' ? $guardian : null;
    }

    /**
     * Unterschriften eines Kindes je Dokument und Rolle; ohne $withContent ohne Bild und Name (Stand).
     *
     * @return array<string, array<string, OnsiteSignature>>
     */
    public static function of(TransitionStudent $student, bool $withContent = false): array
    {
        $rows = $student->relationLoaded('onsiteSignatures')
            ? $student->onsiteSignatures
            : OnsiteSignature::query()->where('transition_student_id', $student->id)->get($withContent ? ['*'] : self::LIST_COLUMNS);
        $out = [];
        foreach ($rows as $row) {
            $out[$row->document][$row->signer_role] = $row;
        }

        return $out;
    }

    /** Zeitpunkt der letzten Unterschrift, wenn alle nötigen Personen des Dokuments vor Ort unterschrieben haben; sonst null. */
    public static function completedAt(TransitionStudent $student, string $document): ?Carbon
    {
        $rows = self::of($student)[$document] ?? [];
        $last = null;
        foreach (array_keys(self::signers($student)) as $role) {
            $row = $rows[$role] ?? null;
            if ($row === null) {
                return null;
            }
            $last = $last === null || $row->signed_at->greaterThan($last) ? $row->signed_at : $last;
        }

        return $last;
    }

    /** Ist die Auftragsart (SignatureWorkflow::kinds) vor Ort vollständig unterschrieben? */
    public static function completedKind(TransitionStudent $student, string $kind): bool
    {
        return self::completedAt($student, self::documentFor($student, $kind)) !== null;
    }

    /**
     * Unterschrift einer Person für ein Dokument speichern (neu oder «neu unterschreiben» mit lock_version).
     *
     * @param  string|null  $png  bereits mit SignatureImage geprüft und neu kodiert
     *
     * @throws ValidationException mit Meldung unter «onsite»
     * @throws NotFoundHttpException Dokument oder Rolle gibt es für dieses Kind nicht
     */
    public function sign(TransitionStudent $student, AccessLink $link, string $document, string $role, ?string $png, ?string $typed, ?int $lockVersion): void
    {
        $student->loadMissing(['form', 'guardians', 'placementDecisions', 'round']);
        RoundLock::assertWritable($student->round, 'onsite');
        $documents = self::documents($student);
        $kind = $documents[$document] ?? throw new NotFoundHttpException;
        if (! isset(self::signers($student)[$role])) {
            throw new NotFoundHttpException;
        }
        $form = $student->form;
        if ($form === null || $form->submitted_at === null) {
            throw ValidationException::withMessages(['onsite' => 'Bitte zuerst das Formular abschliessen.']);
        }
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['onsite' => Deadline::lockedMessage($deadline)]);
        }
        if ($document === DocumentCodes::SPECIAL_NEEDS && $form->special_needs_completed_at === null) {
            throw ValidationException::withMessages(['onsite' => 'Die Rückseite ist noch nicht ausgefüllt.']);
        }
        if ($document === DocumentCodes::SECOND_DECISION
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent !== ParentConsent::Disagreed->value) {
            throw new NotFoundHttpException;
        }
        if (self::signedElsewhere($student, $document, $kind)) {
            throw ValidationException::withMessages(['onsite' => self::ALREADY_SIGNED]);
        }
        if (self::completedAt($student, $document) !== null) {
            throw ValidationException::withMessages(['onsite' => self::COMPLETE]);
        }
        $this->withdrawRunning($student, $kind);

        try {
            DB::transaction(function () use ($student, $document, $role, $png, $typed, $lockVersion): void {
                $row = OnsiteSignature::query()->where('transition_student_id', $student->id)
                    ->where('document', $document)->where('signer_role', $role)->lockForUpdate()->first();
                if ($row === null) {
                    if ($lockVersion !== null) {
                        throw ValidationException::withMessages(['onsite' => self::STALE]);
                    }
                    $row = new OnsiteSignature(['transition_student_id' => $student->id, 'document' => $document, 'signer_role' => $role]);
                } else {
                    $row->assertLockVersion($lockVersion ?? -1);
                }
                $png !== null ? $row->setImage($png) : $row->setTypedName((string) $typed);
                $row->signed_at = now();
                $row->save();
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['onsite' => self::STALE]);
        }
        $student->unsetRelation('onsiteSignatures');
        // Protokoll nur mit IDs, Dokument, Rolle und Art; nie Bild oder Name (Auflage 607)
        SecurityLog::record('signatures.onsite_signed', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'access_link_id' => $link->id,
            'document' => $document,
            'role' => $role,
            'method' => $png !== null ? 'image' : 'typed',
            'complete' => self::completedAt($student, $document) !== null,
        ]);
    }

    /** Alle Unterschriften vor Ort eines Kindes löschen (Wiederöffnen, «nicht eintretend», Auflage 608); Anzahl. */
    public static function forget(TransitionStudent $student): int
    {
        $count = 0;
        // einzeln, damit die Historie «deleted» ohne Werte festhält
        foreach (OnsiteSignature::query()->where('transition_student_id', $student->id)->get() as $row) {
            $row->delete();
            $count++;
        }
        $student->unsetRelation('onsiteSignatures');

        return $count;
    }

    /**
     * Unterschriften für das PDF eines Dokuments: je unterschreibende Person das Feld der Vorlage (wie bei Deepsign
     * SignatureFields; zwei Erziehungsberechtigte teilen sich ein Feld) mit Bild oder Name.
     *
     * @return list<array{x: float, y: float, width: float, height: float, image: string|null, text: string|null}>
     */
    public static function marks(TransitionStudent $student, string $document): array
    {
        $student->unsetRelation('onsiteSignatures');
        $rows = self::of($student, true)[$document] ?? [];
        if ($rows === []) {
            return [];
        }
        $kind = self::documents($student)[$document] ?? null;
        if ($kind === null) {
            return [];
        }
        $schoolForm = SchoolModel::schoolFormFor($student);
        $second = $kind === SignatureRequest::KIND_FORM && $schoolForm
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value
            && $student->placementDecisions->firstWhere('stage', 2) !== null;
        $roles = [];
        $fields = [];
        foreach (array_keys(self::signers($student)) as $role) {
            $field = SignatureFields::field($kind, $role === self::TEACHER ? 'teacher' : 'guardian', $second, $schoolForm);
            if ($field !== null) {
                $roles[] = $role;
                $fields[] = $field;
            }
        }
        $positions = SignatureFields::positions($kind, $fields, $second, $schoolForm);
        $marks = [];
        foreach ($roles as $index => $role) {
            $row = $rows[$role] ?? null;
            if ($row === null) {
                continue;
            }
            $position = $positions[$index];
            $marks[] = [
                'x' => (float) $position->x,
                'y' => (float) $position->y,
                'width' => (float) $position->width,
                'height' => (float) $position->height,
                'image' => $row->imageBytes(),
                'text' => $row->typedName(),
            ];
        }

        return $marks;
    }

    /** Dokument schon mit Deepsign (unterschrieben bzw. abgelegt) oder auf Papier unterschrieben? */
    private static function signedElsewhere(TransitionStudent $student, string $document, string $kind): bool
    {
        if (PaperConfirmation::confirmedOn($student, $document) !== null) {
            return true;
        }

        return SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', $kind)
            ->whereIn('status', ['completed', 'stored'])->exists();
    }

    /** Laufenden Deepsign-Auftrag desselben Dokuments zurückziehen (wie Papier, PaperConfirmation::withdrawRunning). */
    private function withdrawRunning(TransitionStudent $student, string $kind): void
    {
        $running = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', $kind)->whereIn('status', SignatureRequest::WITHDRAWABLE)->first();
        if ($running === null) {
            return;
        }
        try {
            $this->workflow->withdraw($running, null, 'onsite');
        } catch (SignatureException|InvalidArgumentException) {
            throw ValidationException::withMessages(['onsite' => 'Die laufende digitale Unterschrift liess sich nicht zurückziehen. Bitte später erneut versuchen.']);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['onsite' => AdminSignatureController::STALE]);
        }
    }
}
