<?php

namespace App\Transition\Process;

use App\Mail\DecisionPdfParentsMail;
use App\Models\EmailDispatch;
use App\Models\ParentMailRequest;
use App\Models\PlacementDecision;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Transition\Access\TeacherAccess;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\ContactProtection;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * PDF des Zuteilungsentscheids (ZE1 bzw. ZE2) auf Wunsch der Eltern per E-Mail (#205, Paket Z6 aus #189, Entscheid D6,
 * Auflagen 623–630). Die Prüfung «eigene Klasse» macht der Aufrufer (BOLA wie Uebertritt\StudentController).
 *
 * - Ganze Funktion hinter `registry.parent_mail.enabled` (Vorgabe aus; erst nach den Mail-Auflagen 286/287/558,
 *   Auflage 623). Aus: der Aufrufer antwortet 404.
 * - Nur mit Vermerk «Eltern wünschen Mail» (wann, von wem; Auflage 625), nur an erfasste Erziehungsberechtigte des
 *   Kindes mit gültiger Adresse, je Person eine eigene Mail (keine gegenseitige Sicht der Adressen; Auflage 626).
 * - PDF nur des Zuteilungsentscheids, ohne Unterschriften vor Ort (Auflage 607), nie die Rückseite (Auflage 629),
 *   verschlüsselt mit AES-256 und einem frisch erzeugten Passwort (Auflage 624). Das Passwort geht nie in eine Mail,
 *   wird nicht gespeichert, nicht protokolliert und nur einmal an die Oberfläche zurückgegeben; die Lehrperson gibt es
 *   den Eltern im Gespräch mündlich oder auf Papier. Versand sofort (nicht über die Warteschlange), damit weder PDF
 *   noch Passwort zwischengespeichert werden.
 * - Protokoll: Versandprotokoll `decision_pdf_parents` mit gekürzter Adresse, ohne Bezug zum Kind; Sicherheitsprotokoll
 *   `parent_mail.*` nur mit IDs, Dokument, Positionen und Anzahl (Auflage 628).
 */
final class ParentDecisionMail
{
    /** Dokumente und Stufe des Zuteilungsentscheids */
    public const DOCUMENTS = ['ze1' => 1, 'ze2' => 2];

    public const LABELS = ['ze1' => 'Zuteilungsentscheid 1', 'ze2' => 'Zuteilungsentscheid 2'];

    /** Mailart im Versandprotokoll */
    public const MESSAGE_TYPE = 'decision_pdf_parents';

    /** Zeichensatz des Passworts: Crockford (ohne I, L, O, U), gut vorzulesen */
    public const PASSWORD_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** 12 Zeichen aus 32 = 60 Bit */
    public const PASSWORD_LENGTH = 12;

    public function __construct(private readonly FormPdf $pdf) {}

    public static function enabled(): bool
    {
        return config('registry.parent_mail.enabled') === true;
    }

    /** Gibt es das Dokument für dieses Kind (ZE2 nur mit Stufe 2)? */
    public static function available(TransitionStudent $student, string $document): bool
    {
        if (! isset(self::DOCUMENTS[$document]) || $student->not_entering_at !== null) {
            return false;
        }

        return $document === 'ze1' || $student->placementDecisions->contains('stage', 2);
    }

    /** Ist der Entscheid mit Datum erfasst (Voraussetzung für den Versand)? */
    public static function decided(TransitionStudent $student, string $document): bool
    {
        /** @var PlacementDecision|null $decision */
        $decision = $student->placementDecisions->firstWhere('stage', self::DOCUMENTS[$document] ?? 0);

        return $decision?->decided_on !== null;
    }

    /** Vermerk «Eltern wünschen Mail» erfassen (wiederholt: unverändert). */
    public function request(TransitionStudent $student, TeacherAccess $access, string $document): void
    {
        $this->assertAvailable($student, $document);
        if (self::find($student, $document) !== null) {
            return;
        }
        $request = new ParentMailRequest;
        $request->forceFill([
            'transition_student_id' => $student->id,
            'document' => $document,
            'requested_at' => now(),
            'transition_teacher_id' => $access->teacherId(),
        ]);
        try {
            $request->save();
        } catch (UniqueConstraintViolationException) {
            return;   // gleichzeitig in einem zweiten Fenster erfasst
        }
        $this->log('parent_mail.requested', $student, $document, ['request_id' => $request->id]);
    }

    /** Vermerk zurücknehmen (z. B. versehentlich gesetzt). */
    public function withdraw(TransitionStudent $student, string $document): void
    {
        $this->assertAvailable($student, $document);
        $request = self::find($student, $document);
        if ($request === null) {
            return;
        }
        $request->delete();
        $this->log('parent_mail.request_deleted', $student, $document, ['request_id' => $request->id]);
    }

    /**
     * PDF verschlüsseln und an die gewählten Erziehungsberechtigten senden.
     *
     * @param  list<string>  $guardianIds
     * @return array{password: string|null, sent: int, failed: int}
     *
     * @throws ValidationException ohne Vermerk, ohne Entscheid oder mit ungültiger Auswahl
     */
    public function send(TransitionStudent $student, string $document, array $guardianIds): array
    {
        $this->assertAvailable($student, $document);
        RoundLock::assertNotHeld($student->round, 'parent_mail');
        $request = self::find($student, $document);
        if ($request === null) {
            throw ValidationException::withMessages(['parent_mail' => 'Bitte zuerst den Wunsch der Eltern vermerken.']);
        }
        if (! self::decided($student, $document)) {
            throw ValidationException::withMessages(['parent_mail' => 'Der Zuteilungsentscheid ist noch nicht mit Datum erfasst.']);
        }
        $guardians = self::recipients($student)->filter(fn (TransitionGuardian $g): bool => in_array($g->id, $guardianIds, true))->values();
        if ($guardianIds === [] || $guardians->count() !== count(array_unique($guardianIds))) {
            throw ValidationException::withMessages(['recipients' => 'Bitte mindestens eine erfasste erziehungsberechtigte Person mit E-Mail-Adresse wählen.']);
        }

        $password = self::password();
        // nie mit Unterschriften vor Ort (Auflage 607), nur der Zuteilungsentscheid (Auflage 629)
        $bytes = $this->pdf->placementDecisionBytes($student, self::DOCUMENTS[$document], false, $password);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        $sent = 0;
        $failed = 0;
        $positions = [];
        foreach ($guardians as $guardian) {
            $email = (string) $guardian->email;
            $mail = (new DecisionPdfParentsMail($bytes))->signedBy(ContactProtection::applies($student) ? null : $student->sending_municipality_id);
            try {
                Mail::to($email)->send($mail);
                $this->protocol($student, $email, 'sent', mailer: MailRouting::currentMailer($mail));
                $sent++;
                $positions[] = $guardian->position;
            } catch (Throwable $e) {
                // Meldung des Mailservers kann die Elternadresse enthalten: nur die Fehlerklasse ins Log
                report(new \RuntimeException('Mail an Eltern nicht versendet: '.$e::class));
                $this->protocol($student, $email, 'failed', Str::limit(class_basename($e), 60, ''));
                $failed++;
            }
        }
        unset($bytes);
        if ($sent > 0) {
            $request->forceFill(['last_sent_at' => now()])->save();
        }
        $this->log($sent > 0 ? 'parent_mail.sent' : 'parent_mail.failed', $student, $document, [
            'request_id' => $request->id,
            'guardian_positions' => $positions,
            'sent' => $sent,
            'failed' => $failed,
        ]);

        return ['password' => $sent > 0 ? $password : null, 'sent' => $sent, 'failed' => $failed];
    }

    /**
     * Angaben für die Seite des Kindes der Klassenlehrperson; null, wenn die Funktion aus ist.
     *
     * @return array{documents: list<array<string, mixed>>, recipients: list<array{id: string, label: string, email: string}>}|null
     */
    public static function props(TransitionStudent $student): ?array
    {
        if (! self::enabled() || $student->not_entering_at !== null) {
            return null;
        }
        $requests = ParentMailRequest::query()->where('transition_student_id', $student->id)->with('teacher')->get()->keyBy('document');
        $documents = [];
        foreach (array_keys(self::DOCUMENTS) as $document) {
            if (! self::available($student, $document)) {
                continue;
            }
            /** @var ParentMailRequest|null $request */
            $request = $requests->get($document);
            $documents[] = [
                'document' => $document,
                'label' => self::LABELS[$document],
                'requested' => $request !== null,
                'requested_on' => $request?->requested_at->copy()->setTimezone('Europe/Zurich')->toDateString(),
                'requested_by' => $request?->teacher !== null ? trim($request->teacher->given_name.' '.$request->teacher->family_name) : null,
                'decided' => self::decided($student, $document),
                'last_sent_on' => $request?->last_sent_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            ];
        }

        return [
            'documents' => $documents,
            'recipients' => array_values(self::recipients($student)->map(fn (TransitionGuardian $g): array => [
                'id' => $g->id,
                'label' => trim(($g->first_name ?? '').' '.$g->last_name),
                'email' => (string) $g->email,
            ])->all()),
        ];
    }

    /** Vermerke eines Kindes löschen («nicht eintretend»); Anzahl. */
    public static function forget(TransitionStudent $student): int
    {
        $count = 0;
        foreach (ParentMailRequest::query()->where('transition_student_id', $student->id)->get() as $request) {
            $request->delete();
            $count++;
        }

        return $count;
    }

    /** Neues Passwort (kryptografisch zufällig, nie gespeichert). */
    public static function password(): string
    {
        $password = '';
        for ($i = 0; $i < self::PASSWORD_LENGTH; $i++) {
            $password .= self::PASSWORD_ALPHABET[random_int(0, strlen(self::PASSWORD_ALPHABET) - 1)];
        }

        return $password;
    }

    /** Gekürzte Adresse fürs Versandprotokoll: erstes Zeichen, «…», Domain. */
    public static function maskedAddress(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '…';
        }

        return mb_substr($email, 0, 1).'…'.substr($email, $at);
    }

    /**
     * Erfasste Erziehungsberechtigte mit gültiger Adresse (keine freie Eingabe).
     *
     * @return Collection<int, TransitionGuardian>
     */
    private static function recipients(TransitionStudent $student): Collection
    {
        return $student->guardians->filter(
            // Vermerk «keine Zustellung» (#327, Auflage 1236)
            fn (TransitionGuardian $g): bool => $g->receivesMail() && filter_var($g->email, FILTER_VALIDATE_EMAIL) !== false,
        )->sortBy('position')->values()->toBase();
    }

    private static function find(TransitionStudent $student, string $document): ?ParentMailRequest
    {
        /** @var ParentMailRequest|null $request */
        $request = ParentMailRequest::query()->where('transition_student_id', $student->id)->where('document', $document)->first();

        return $request;
    }

    private function assertAvailable(TransitionStudent $student, string $document): void
    {
        if (! self::enabled() || ! self::available($student, $document)) {
            abort(404);
        }
    }

    /** Versandprotokoll: gekürzte Adresse, Zeit, Art, Status – kein Kind, kein Inhalt, kein Passwort (Auflage 628). */
    private function protocol(TransitionStudent $student, string $email, string $status, ?string $error = null, ?string $mailer = null): void
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'transition_round_id' => $student->transition_round_id,
            'access_link_id' => null,
            'message_type' => self::MESSAGE_TYPE,
            'recipient_email' => self::maskedAddress($email),
            'status' => $status,
            'mailer' => $status === 'sent' ? ($mailer ?? MailRouting::currentMailer()) : null,
            'sent_at' => $status === 'sent' ? now() : null,
            'error_code' => $error,
        ])->save();
    }

    /** @param  array<string, mixed>  $details */
    private function log(string $event, TransitionStudent $student, string $document, array $details): void
    {
        SecurityLog::record($event, Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'document' => $document,
        ] + $details);
    }
}
