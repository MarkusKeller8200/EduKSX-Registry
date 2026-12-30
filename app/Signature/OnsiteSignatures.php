<?php

namespace App\Signature;

use App\Models\FormTemplate;
use App\Models\OnsiteSignature;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Access\TeacherAccess;
use App\Transition\Deadline;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormsV8;
use App\Transition\ParentConsent;
use App\Transition\Process\TalkWaiver;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44, Auflagen 606–613): einfache elektronische Unterschrift
 * der Erziehungsberechtigten (wer am Gespräch dabei war, Attendance, #831) und der Klassenlehrperson im Gespräch, auf dem Gerät der
 * Schule bzw. der Klassenlehrperson. Dritter Weg neben Deepsign (AES) und Papier mit Code.
 *
 * - Dokumente wie bei Deepsign (SignatureWorkflow::kinds): Formular der Sekundarschule bzw. ZE1, ZE2 als eigenes
 *   Dokument, Rückseite (nur mit frischem Code wie die Rückseite selbst, TransitionSession::specialNeedsAllowed). Am
 *   Zweitgespräch unterschreiben alle Beteiligten (#217, U53): beim ZE2 bzw. beim Formular mit ZE2 auch die Lehrperson
 *   der Sekundarschule und die Schulleitung (Namen aus dem ZE2, Auflagen 685–687), nie bei der Rückseite; das Kind nur,
 *   wenn eine Vorlage es verlangt – keine der heutigen Vorlagen hat ein Feld dafür (Auflage 609).
 * - Erst nach dem Abschluss des Formulars (dann ist es für die KLP ohnehin gesperrt) und vor Ablauf der Frist. Haben
 *   alle nötigen Personen eines Dokuments unterschrieben, gilt es als «vor Ort unterschrieben»; danach lässt sich keine
 *   Unterschrift dieses Dokuments mehr ersetzen (Änderung nur über das Wiederöffnen durch die Verwaltung).
 * - Bis zur Klärung der Rechtswirkung (Auflage 610) ergänzt die Unterschrift vor Ort Deepsign bzw. Papier und ersetzt
 *   sie nicht: kein Rückzug laufender Deepsign-Aufträge, Deepsign bleibt auch nach vollständiger Unterschrift vor Ort
 *   versendbar. Ist ein Dokument schon mit Deepsign oder auf Papier unterschrieben, geht «vor Ort» nicht mehr.
 * - Bild (PNG, neu kodiert, SignatureImage) oder eingetippter Name, verschlüsselt (OnsiteSignature, Auflage 607); nie
 *   in Protokollen, Exporten, Mails, der API oder der Historie (Datenklasse S, nur «changed»).
 * - Ist das Dokument fertig unterschrieben, liegt es im Original vor (SignedOriginals, #833).
 * - Bild und Name gelöscht mit dem Kind (cascade), beim Wiederöffnen und bei «nicht eintretend» (forget, Auflage 608).
 * - Rechtswirkung ZU PRÜFEN (Auflage 610): bis zur Klärung massgebend bleibt das unterschriebene Blatt bzw. Deepsign.
 */
final class OnsiteSignatures
{
    public const GUARDIAN_1 = 'guardian_1';

    public const GUARDIAN_2 = 'guardian_2';

    public const TEACHER = 'teacher';

    /** Lehrperson der Sekundarschule am Zweitgespräch (#217), nur ZE2 bzw. Formular mit ZE2 */
    public const SECONDARY_TEACHER = 'secondary_teacher';

    /** Schulleitung am Zweitgespräch (#217), nur ZE2 bzw. Formular mit ZE2 */
    public const SCHOOL_HEAD = 'school_head';

    public const ROLES = [self::GUARDIAN_1, self::GUARDIAN_2, self::TEACHER, self::SECONDARY_TEACHER, self::SCHOOL_HEAD];

    /** Spalten ohne Inhalt (Bild, Name) für Listen und Stände */
    public const LIST_COLUMNS = ['id', 'organization_id', 'transition_student_id', 'document', 'signer_role', 'signed_at', 'keep_sheet', 'lock_version'];

    /** Hinweis zur Rechtswirkung (Auflage 610) */
    public const LEGAL_NOTE = 'Die Unterschrift vor Ort ersetzt das unterschriebene Blatt nicht: Die Unterschrift auf Papier gilt in jedem Fall.';

    /** Information für die Eltern (Auflage 611) */
    public const PARENT_INFO = 'Die Unterschrift wird nur gespeichert, um sie in dieses Dokument zu setzen. Das unterschriebene Dokument liegt verschlüsselt bei der Sekundarschule. Wird es später korrigiert, bleibt die alte Fassung als «Ersetzt» erhalten, ausser bei der Beilage «Fördermassnahmen». Alles wird gelöscht, sobald das Kind nicht in die Sekundarschule eintritt, spätestens mit den Übertrittsdaten.';

    /** Information für Schulleitung und Lehrperson der Sekundarschule (#217, Auflage 688) */
    public const SECOND_TALK_INFO = 'Schulleitung und Lehrperson der Sekundarschule unterschreiben den Zuteilungsentscheid 2 wie die Eltern: Die Unterschrift wird verschlüsselt gespeichert und nur in dieses Dokument gesetzt. Wird das Dokument später korrigiert, bleibt die alte Fassung als «Ersetzt» erhalten. Alles wird spätestens mit den Übertrittsdaten gelöscht.';

    public const DONE = 'Unterschrift übernommen.';

    public const COMPLETE = 'Dieses Dokument ist vor Ort unterschrieben. Änderungen sind nur über die Verwaltung (Wiederöffnen) möglich.';

    public const ALREADY_SIGNED = 'Dieses Dokument ist bereits auf einem anderen Weg unterschrieben.';

    public const STALE = 'Die Unterschrift wurde inzwischen geändert. Bitte die Seite neu laden.';

    public const OTHER_VERSION = 'Für dieses Formular gilt inzwischen eine neue Fassung. Bitte laden Sie die Seite neu und sehen Sie das Formular noch einmal an.';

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
     * Nötige Personen: die erfassten Personen, die am Gespräch waren (unbekannt: alle erfassten, #831), und die Klassenlehrperson; beim
     * ZE2 bzw. beim Formular mit ZE2 zusätzlich Lehrperson der Sekundarschule und Schulleitung der Primarschule (#217, Auflage 685).
     *
     * @param  string|null  $document  Dokument (DocumentCodes); ohne: alle erfassten Personen und die Klassenlehrperson
     * @return array<string, string> Rolle → Bezeichnung (ohne Namen)
     */
    public static function signers(TransitionStudent $student, ?string $document = null): array
    {
        $signers = [];
        $required = $document !== null ? Attendance::required($student, $document) : null;
        foreach ([1 => self::GUARDIAN_1, 2 => self::GUARDIAN_2] as $position => $role) {
            $guardian = self::guardian($student, $position);
            if ($guardian !== null && ($required === null || in_array($position, $required, true))) {
                $signers[$role] = $guardian->relationship_type->label();
            }
        }
        $signers[self::TEACHER] = 'Klassenlehrperson';
        if ($document !== null && self::withSecondTalk($student, $document)) {
            $signers[self::SECONDARY_TEACHER] = 'Lehrperson Sekundarschule';
            $signers[self::SCHOOL_HEAD] = 'Schulleitung Primarschule';
        }

        return $signers;
    }

    /**
     * Unterschreiben Lehrperson Sek und Schulleitung dieses Dokument (#217)? ZE2 als eigenes Dokument, oder das Formular der
     * Sekundarschule, wenn es den ZE2 enthält (ZE1 «nicht einverstanden» und ZE2 erfasst). Nie die Rückseite (685).
     */
    public static function withSecondTalk(TransitionStudent $student, string $document): bool
    {
        if ($document === DocumentCodes::SECOND_DECISION) {
            return true;
        }

        return $document === DocumentCodes::FORM && SchoolModel::schoolFormFor($student)
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value
            && $student->placementDecisions->firstWhere('stage', 2) !== null;
    }

    /** Name einer Person am Zweitgespräch aus dem ZE2 (Auflage 687), sonst leer. */
    public static function secondTalkName(TransitionStudent $student, string $role): string
    {
        $second = $student->placementDecisions->firstWhere('stage', 2);

        return trim((string) match ($role) {
            self::SECONDARY_TEACHER => $second?->secondary_teacher_name,
            self::SCHOOL_HEAD => $second?->school_head_name,
            default => '',
        });
    }

    /** Erziehungsberechtigte Person an Position 1 bzw. 2 mit Namen, sonst null. */
    public static function guardian(TransitionStudent $student, int $position): ?TransitionGuardian
    {
        $guardian = $student->guardians->firstWhere('position', $position);

        // nur informationsberechtigte Personen unterschreiben nicht (#877)
        return $guardian !== null && $guardian->parental() && trim($guardian->first_name.' '.$guardian->last_name) !== '' ? $guardian : null;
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
        // niemand erziehungsberechtigt erfasst: ohne diese Unterschrift ist kein Dokument vollständig (#877, #887)
        if (Attendance::recorded($student) === []) {
            return null;
        }
        foreach (array_keys(self::signers($student, $document)) as $role) {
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
    public function sign(TransitionStudent $student, TeacherAccess $access, string $document, string $role, ?string $png, ?string $typed, ?int $lockVersion, ?string $shown = null): void
    {
        $student->loadMissing(['form', 'guardians', 'placementDecisions', 'round']);
        RoundLock::assertWritable($student->round, 'onsite');
        $documents = self::documents($student);
        $kind = $documents[$document] ?? throw new NotFoundHttpException;
        if (! isset(self::signers($student, $document)[$role])) {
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
            throw ValidationException::withMessages(['onsite' => 'Die Beilage «Fördermassnahmen» ist noch nicht ausgefüllt.']);
        }
        if ($document === DocumentCodes::SECOND_DECISION
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent !== ParentConsent::Disagreed->value) {
            throw new NotFoundHttpException;
        }
        if (TalkWaiver::digitalOnly($student, $document)) {
            throw ValidationException::withMessages(['onsite' => TalkWaiver::DIGITAL_ONLY]);
        }
        if (self::signedElsewhere($student, $document, $kind)) {
            throw ValidationException::withMessages(['onsite' => self::ALREADY_SIGNED]);
        }
        if (self::completedAt($student, $document) !== null) {
            throw ValidationException::withMessages(['onsite' => self::COMPLETE]);
        }
        try {
            DB::transaction(function () use ($student, $document, $kind, $role, $png, $typed, $lockVersion, $shown): void {
                // nacheinander: Nur die letzte Unterschrift sieht das Blatt vollständig, und ein Wiederöffnen kommt nicht dazwischen (#833)
                TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
                if (! TransitionForm::query()->where('transition_student_id', $student->id)->whereNotNull('submitted_at')->exists()) {
                    throw ValidationException::withMessages(['onsite' => 'Bitte zuerst das Formular abschliessen.']);
                }
                // unter der Sperre noch einmal: Eine andere Anfrage könnte die letzte Unterschrift eben gespeichert haben
                $student->load(['form', 'guardians', 'placementDecisions'])->unsetRelation('onsiteSignatures');
                if (! isset(self::signers($student, $document)[$role])) {
                    throw ValidationException::withMessages(['onsite' => self::STALE]);
                }
                if (self::signedElsewhere($student, $document, $kind)) {
                    throw ValidationException::withMessages(['onsite' => self::ALREADY_SIGNED]);
                }
                if (self::completedAt($student, $document) !== null) {
                    throw ValidationException::withMessages(['onsite' => self::COMPLETE]);
                }
                if (SchoolModel::v8For($student)) {
                    // Fassung des Formulars festhalten; ist inzwischen eine andere freigegeben, zuerst neu ansehen (#933, Auflage 2340). Seiten von vor #933 nennen keine, sie zeigten den Standard
                    $forms = new FormsV8;
                    $forms->pin($student, $document);
                    if (($shown ?? self::version(null)) !== $forms->shown($student, $document)) {
                        throw ValidationException::withMessages(['onsite' => self::OTHER_VERSION]);
                    }
                }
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
                $row->keep_sheet = true;
                $row->save();
                $student->unsetRelation('onsiteSignatures');
                app(SignedOriginals::class)->storeOnsite($student, $document);
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['onsite' => self::STALE]);
        }
        $student->unsetRelation('onsiteSignatures');
        // Protokoll nur mit IDs, Dokument, Rolle und Art; nie Bild oder Name (Auflage 607)
        SecurityLog::record('signatures.onsite_signed', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            ...$access->reference(),
            'document' => $document,
            'role' => $role,
            // ohne «vollständig»: daraus liesse sich ableiten, wer am Gespräch fehlte (Auflage 2244)
            'method' => $png !== null ? 'image' : 'typed',
        ]);
    }

    /** Kennzeichen der gezeigten Fassung, geht mit der Unterschrift zurück. */
    public static function version(?FormTemplate $template): string
    {
        return $template === null ? 'standard' : $template->id;
    }

    /** Unterschriften vor Ort eines Kindes löschen (Wiederöffnen, «nicht eintretend», Auflage 608; mit $document nur dieses Dokument, Z7); Anzahl. */
    public static function forget(TransitionStudent $student, ?string $document = null): int
    {
        $count = 0;
        // einzeln, damit die Historie «deleted» ohne Werte festhält
        $rows = OnsiteSignature::query()->where('transition_student_id', $student->id)
            ->when($document !== null, fn ($q) => $q->where('document', $document))->get();
        foreach ($rows as $row) {
            $row->delete();
            $count++;
        }
        $student->unsetRelation('onsiteSignatures');

        return $count;
    }

    /**
     * Unterschriften einer Person löschen, die ersetzt oder entfernt wird (#887, Auflage 2250): Sie gelten nur für sie, nicht für die
     * nächste Person an der gleichen Position. Ein fertig unterschriebenes Blatt gilt damit nicht mehr (#833).
     */
    public static function forgetGuardian(string $studentId, int $position): void
    {
        OnsiteSignature::query()->where('transition_student_id', $studentId)->where('signer_role', $position === 1 ? self::GUARDIAN_1 : self::GUARDIAN_2)
            ->get(self::LIST_COLUMNS)->each(function (OnsiteSignature $row): void {
                $row->delete();
                SignedOriginals::supersede($row->transition_student_id, $row->document);
            });
    }

    /**
     * Steht nach einer Änderung des Namens eine andere Person da? Als Korrektur gelten nur ein Schreibfehler, ein weiterer Vorname,
     * vertauschte Namen, ein nachgetragener Vorname und ein neuer Nachname bei gleichem Vornamen. Im Zweifel gilt es als andere Person,
     * dann unterschreibt sie noch einmal: Andreas und Andrea oder Daniel und Daniela sind nicht dieselbe.
     */
    public static function otherPerson(string $oldFirst, string $oldLast, string $newFirst, string $newLast): bool
    {
        $words = fn (string $name): array => preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        [$before, $after] = [$words($oldFirst), $words($newFirst)];
        [$lastBefore, $lastAfter] = [$words($oldLast), $words($newLast)];
        // ein Zeichen verschieden, gleicher letzter Buchstabe: Schreibfehler, nicht die andere Form des Vornamens
        $typo = fn (string $a, string $b): bool => $a !== '' && $b !== '' && levenshtein($a, $b) <= 1 && substr($a, -1) === substr($b, -1);
        $sameLast = array_intersect($lastBefore, $lastAfter) !== [] || $typo(implode(' ', $lastBefore), implode(' ', $lastAfter));
        if ($before === [] || $after === []) {
            // nachgetragener Vorname: gleiche Person, wenn der Nachname bleibt; ein entfernter Vorname sagt nicht mehr, wer es ist
            return $after === [] && $before !== [] || ! $sameLast;
        }
        if ($before === $after || ($before === $lastAfter && $after === $lastBefore)) {
            return false;
        }

        // nur ergänzt oder weggelassen; wechselt ein Vorname, genügt ein gemeinsamer weiterer nicht (#939)
        $extended = array_diff($before, $after) === [] || array_diff($after, $before) === [];

        return ! $sameLast || (! $extended && ! $typo(implode(' ', $before), implode(' ', $after)));
    }

    /**
     * Unterschriften für das PDF eines Dokuments: je unterschreibende Person das Feld der Vorlage (wie bei Deepsign
     * SignatureFields; zwei Erziehungsberechtigte teilen sich ein Feld) mit Bild oder Name.
     *
     * @return list<array{page: int, x: float, y: float, width: float, height: float, image: string|null, text: string|null}>
     */
    public static function marks(TransitionStudent $student, string $document, ?FormTemplate $template = null): array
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
        $v8 = SchoolModel::v8For($student);
        $second = $kind === SignatureRequest::KIND_FORM && $schoolForm
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value
            && $student->placementDecisions->firstWhere('stage', 2) !== null;
        $roles = [];
        $fields = [];
        foreach (array_keys(self::signers($student, $document)) as $role) {
            $fieldRole = match ($role) {
                self::TEACHER => 'teacher',
                self::SECONDARY_TEACHER => 'secondary_teacher',
                self::SCHOOL_HEAD => 'school_head',
                default => 'guardian',
            };
            $field = SignatureFields::field($kind, $fieldRole, $second, $schoolForm, $v8, $role === self::GUARDIAN_2 ? 2 : 1);
            if ($field !== null) {
                $roles[] = $role;
                $fields[] = $field;
            }
        }
        $positions = SignatureFields::positions($kind, $fields, $second, $schoolForm, $v8, $template);
        $marks = [];
        foreach ($roles as $index => $role) {
            $row = $rows[$role] ?? null;
            if ($row === null) {
                continue;
            }
            $position = $positions[$index];
            $marks[] = [
                'page' => $position->page,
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
    public static function signedElsewhere(TransitionStudent $student, string $document, string $kind): bool
    {
        if (PaperConfirmation::confirmedOn($student, $document) !== null) {
            return true;
        }

        return SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', $kind)
            ->whereIn('status', ['completed', 'stored'])->exists();
    }
}
