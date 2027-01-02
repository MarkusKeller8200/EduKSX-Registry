<?php

namespace App\Escola;

use App\Access\AccountRights;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\SignatureWorkflow;
use App\Support\Organization;
use App\Transition\Handover\HandoverConsent;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Übertragung signierter Dokumente ins Escola-Dossier (#17, KONZEPT-UEBERTRITT U20/U24, Plan #16/#17 mit Nachtrag,
 * Auflagen 150, 158–161):
 *
 * - Zuordnung Kind → Escola-ID nur nach Bestätigung durch eine Person (nie per AHV-Nummer); Treffer werden nur
 *   angezeigt, nicht gespeichert; die Bestätigung steht mit Akteur im Sicherheitsprotokoll (Auflage 158).
 * - Ziel je Dokument: Formular in den Ordner registry.escola.folder_transition, Rückseite (K4) nur in den Ordner
 *   registry.escola.folder_special_needs (Schulleitung/SHP). Vor jedem Upload werden Ordner und Sichtbarkeit geprüft:
 *   fehlt der Ordner oder ist er (bzw. ein Ordner auf dem Weg) für Eltern oder Schüler:innen sichtbar bzw. ist die
 *   Sichtbarkeit unbekannt, bricht der Ablauf ab (Auflage 159).
 * - Zuerst Probelauf (nichts wird in Escola geschrieben), danach Übertragen; neutraler Dateiname (Auflage 160).
 * - Protokoll escola_transfers nur mit festen Codes; signed_documents.transferred_at über
 *   SignatureWorkflow::markTransferred (Löschfrist, Auflage 154); Rückgängig per DELETE in Escola.
 * - Die Rückseite wird nur serverseitig entschlüsselt und weitergegeben; die übertragende Person (admin, E4) sieht
 *   weder Inhalt noch Download (U15, Abweichung zu Auflage 161 offen in #45).
 */
final class EscolaTransfers
{
    /** Sitzung: gelungene Probeläufe je Kind (nur IDs und Zeitpunkt). */
    public const SESSION_DRY_RUNS = 'escola.dry_runs';

    /** Neutraler Dateiname in Escola (ohne Namen des Kindes, Auflage 160). */
    public const FILE_NAMES = [
        SignatureRequest::KIND_FORM => 'Uebertritt-Formular-signiert.pdf',
        SignatureRequest::KIND_SECOND_DECISION => 'Uebertritt-ZE2-signiert.pdf',
        SignatureRequest::KIND_SPECIAL_NEEDS => 'Uebertritt-Rueckseite-signiert.pdf',
    ];

    public const KIND_LABELS = [
        SignatureRequest::KIND_FORM => 'Übertrittsformular bzw. Zuteilungsentscheid 1 (signiert)',
        SignatureRequest::KIND_SECOND_DECISION => 'Zuteilungsentscheid 2 (signiert)',
        SignatureRequest::KIND_SPECIAL_NEEDS => 'Beilage «Fördermassnahmen» (signiert)',
    ];

    /** Meldungen je festem Code (Oberfläche). */
    public const ERROR_LABELS = [
        'not_configured' => 'Die Escola-Anbindung ist nicht eingerichtet.',
        'not_allowed' => 'Diese Escola-ID ist nicht freigegeben (Allowlist).',
        'login_failed' => 'Die Anmeldung bei Escola ist fehlgeschlagen.',
        'login_not_possible' => 'Die Anmeldung bei Escola ist im Moment nicht möglich (zweiter Faktor oder Passwort in Escola einrichten).',
        'code_invalid' => 'Der Code stimmt nicht oder ist abgelaufen.',
        'session_expired' => 'Die Escola-Anmeldung ist abgelaufen. Bitte neu anmelden.',
        'forbidden' => 'Escola erlaubt diesen Zugriff nicht (Dokumente bzw. Schreiben in der Connectors-API ausgeschaltet).',
        'not_found' => 'In Escola nicht gefunden.',
        'invalid_request' => 'Escola hat die Anfrage abgelehnt (z. B. Datei mit gleichem Namen vorhanden).',
        'rate_limited' => 'Zu viele Anfragen an Escola. Bitte später erneut versuchen.',
        'provider_error' => 'Escola hat mit einem Fehler geantwortet.',
        'unreachable' => 'Escola ist im Moment nicht erreichbar.',
        'invalid_response' => 'Die Antwort von Escola war unvollständig.',
        'folder_not_configured' => 'Der Zielordner in Escola ist nicht eingerichtet.',
        'folder_missing' => 'Der Zielordner fehlt im Escola-Dossier.',
        'folder_visible' => 'Der Zielordner ist für Eltern oder Schüler:innen sichtbar – abgebrochen.',
        'folder_visibility_unknown' => 'Die Sichtbarkeit des Zielordners ist unbekannt – abgebrochen.',
        'file_exists' => 'Im Zielordner liegt bereits eine Datei mit diesem Namen.',
        'document_invalid' => 'Das signierte Dokument lässt sich nicht lesen.',
        'not_recorded' => 'Die Datei liegt in Escola, die Übertragung liess sich in registry aber nicht vermerken. Bitte die Datei in Escola prüfen.',
    ];

    public function __construct(
        private readonly EscolaClient $client,
        private readonly SignatureWorkflow $workflow,
    ) {}

    /**
     * Abgelegte signierte Dokumente eines Kindes, ohne Inhalt.
     *
     * @return array<string, SignedDocument> Dokumentart → Dokument
     */
    public function documents(TransitionStudent $student): array
    {
        // neueste abgelegte Anfrage je Art (firstWhere unten nimmt die erste)
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)->where('status', 'stored')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'organization_id', 'document_kind', 'transition_student_id']);
        $documents = [];
        foreach (SignatureRequest::KINDS as $kind) {
            // Beilage «Fördermassnahmen» nur mit Einwilligung der Eltern (#1081)
            if ($kind === SignatureRequest::KIND_SPECIAL_NEEDS && ! HandoverConsent::allows($student)) {
                continue;
            }
            $request = $requests->firstWhere('document_kind', $kind);
            $document = $request !== null
                ? SignedDocument::query()->withoutContent()->where('signature_request_id', $request->id)->first()
                : null;
            if ($document !== null) {
                $document->setRelation('request', $request);
                $documents[$kind] = $document;
            }
        }

        return $documents;
    }

    /**
     * Treffer für die Zuordnung: nach Escola-ID oder Nachname (Vorgabe: Nachname des Kindes). Nie per AHV-Nummer.
     *
     * @return list<EscolaStudent>
     *
     * @throws EscolaException
     */
    public function candidates(string $token, TransitionStudent $student, ?string $name, ?int $escolaId): array
    {
        if ($escolaId !== null) {
            try {
                return [$this->client->student($token, $escolaId)];
            } catch (EscolaException $e) {
                if ($e->code() === 'not_found') {
                    return [];
                }

                throw $e;
            }
        }
        $found = [];
        foreach (array_slice($this->client->searchStudents($token, $name ?? $student->family_name), 0, 5) as $hit) {
            // Geburtsdatum nur für die Anzeige nachlesen (Auflage 158: minimal, nicht gespeichert)
            try {
                $detail = $this->client->student($token, $hit->id);
                $found[] = new EscolaStudent($hit->id, $hit->familyName, $hit->givenName, $detail->bornOn, $hit->className);
            } catch (EscolaException $e) {
                if (! in_array($e->code(), ['not_found', 'not_allowed'], true)) {
                    throw $e;
                }
            }
        }

        return $found;
    }

    /**
     * Zuordnung bestätigen (Auflage 158). Liest die Escola-ID erneut (Allowlist, vorhanden) und protokolliert mit Akteur.
     *
     * @throws EscolaException
     * @throws InvalidArgumentException mit Meldung für die Oberfläche
     */
    public function confirmLink(string $token, TransitionStudent $student, int $escolaId, User $user): void
    {
        self::assertEntering($student);
        if ($student->escola_student_id !== null && $student->escola_student_id !== $escolaId && $this->hasActiveTransfers($student)) {
            throw new InvalidArgumentException('Es sind Dokumente zur bisherigen Escola-ID übertragen. Zuerst die Übertragungen rückgängig machen.');
        }
        if (TransitionStudent::query()->where('escola_student_id', $escolaId)->whereKeyNot($student->id)->exists()) {
            throw new InvalidArgumentException('Diese Escola-ID ist bereits einem anderen Kind zugeordnet.');
        }
        $this->client->student($token, $escolaId);
        try {
            // eigene Transaktion (Savepoint): ein Konflikt bricht in PostgreSQL keine umgebende Transaktion ab
            DB::transaction(fn (): bool => $student->forceFill([
                'escola_student_id' => $escolaId,
                'escola_link_confirmed_at' => now(),
                'escola_link_confirmed_by_id' => $user->id,
            ])->save());
        } catch (UniqueConstraintViolationException) {
            // gleichzeitig einem anderen Kind zugeordnet (eindeutiger Index transition_students_escola_unique)
            throw new InvalidArgumentException('Diese Escola-ID ist bereits einem anderen Kind zugeordnet.');
        }
        SecurityLog::record('escola.link_confirmed', Organization::id(), [
            'student_id' => $student->id,
            'escola_student_id' => $escolaId,
        ]);
    }

    /**
     * Probelauf ($dryRun) bzw. Übertragung aller noch nicht übertragenen Dokumente. Bricht beim ersten Fehler ab
     * (Auflage 159); jeder Versuch steht in escola_transfers, im Sammellauf (#116) mit $batchId. «partial»: bei der
     * Übertragung ist ein Dokument übertragen und ein späteres gescheitert (Auflage 272).
     *
     * @return array{ok: bool, partial: bool, error: string|null, items: list<array{kind: string, label: string, folder: string|null, file_name: string, size: int, status: string, error: string|null}>}
     *
     * @throws InvalidArgumentException ohne Zuordnung oder ohne Dokumente
     */
    public function run(string $token, TransitionStudent $student, User $user, bool $dryRun, ?string $batchId = null): array
    {
        self::assertEntering($student);
        // Unbestätigter Stand nach dem Zurückspielen einer Sicherung geht nicht an Escola (Auflage 1534)
        if ($student->round->isHeld()) {
            throw new InvalidArgumentException(RoundLock::HELD);
        }
        $escolaId = $student->escola_student_id;
        if ($escolaId === null || $student->escola_link_confirmed_at === null) {
            throw new InvalidArgumentException('Zuerst die Zuordnung zu Escola bestätigen.');
        }
        $documents = array_filter($this->documents($student), fn (SignedDocument $d): bool => $d->transferred_at === null);
        if ($documents === []) {
            throw new InvalidArgumentException('Es gibt keine signierten Dokumente, die noch zu übertragen sind.');
        }
        // das Formular zeigt Nationalität und Erstsprache: eigenes Recht, Eintrag mit dem Kind (#322, Auflage 1357);
        // auch im Probelauf, denn schon er schickt das Dokument an die Connectors-API
        if (isset($documents[SignatureRequest::KIND_FORM]) && ! AccountRights::grantedOrFail($user, 'transition_students.read_protected', [$student->id])) {
            throw new FormRightMissingException;
        }
        $items = [];
        foreach ($documents as $kind => $document) {
            $fileName = self::FILE_NAMES[$kind];
            $folder = null;
            try {
                $folder = $this->resolveFolder($token, $escolaId, $kind);
                if (in_array(Str::lower($fileName), array_map(Str::lower(...), $folder->fileNames), true)) {
                    throw new EscolaException('file_exists');
                }
                $upload = $this->client->upload($token, $escolaId, $folder->id, $fileName, $this->pdf($document), $dryRun);
                try {
                    DB::transaction(function () use ($student, $document, $kind, $escolaId, $upload, $dryRun, $user, $batchId): void {
                        $this->record($student, $document, $kind, $escolaId, $dryRun, $user, 'succeeded', null, $upload->fileId, $batchId);
                        if (! $dryRun) {
                            $this->workflow->markTransferred($document);
                        }
                    });
                } catch (Throwable $e) {
                    $this->compensate($token, $student, $document, $kind, $escolaId, $dryRun, $user, $upload->fileId, $batchId);

                    throw $e;
                }
                $items[] = $this->item($kind, $folder, $fileName, $upload->size, 'succeeded', null);
            } catch (EscolaException $e) {
                $this->record($student, $document, $kind, $escolaId, $dryRun, $user, 'failed', $e->code(), null, $batchId);
                $items[] = $this->item($kind, $folder, $fileName, (int) $document->size_bytes, 'failed', $e->code());
                $partial = ! $dryRun && array_filter($items, fn (array $i): bool => $i['status'] === 'succeeded') !== [];
                if ($partial) {
                    SecurityLog::record('escola.transferred', Organization::id(), array_filter([
                        'student_id' => $student->id,
                        'escola_student_id' => $escolaId,
                        'kinds' => array_values(array_map(fn (array $i): string => $i['kind'], array_filter($items, fn (array $i): bool => $i['status'] === 'succeeded'))),
                        'batch_id' => $batchId,
                        'partial' => true,
                    ], fn (mixed $v): bool => $v !== null));
                }

                return ['ok' => false, 'partial' => $partial, 'error' => $e->code(), 'items' => $items];
            }
        }
        if (! $dryRun) {
            SecurityLog::record('escola.transferred', Organization::id(), array_filter([
                'student_id' => $student->id,
                'escola_student_id' => $escolaId,
                'kinds' => array_keys($documents),
                'batch_id' => $batchId,
            ], fn (mixed $v): bool => $v !== null));
        }

        return ['ok' => true, 'partial' => false, 'error' => null, 'items' => $items];
    }

    /**
     * Echte Übertragung rückgängig machen: Datei in Escola löschen, Protokoll und Vermerk am Dokument nachführen.
     *
     * @throws EscolaException
     * @throws InvalidArgumentException
     */
    public function undo(string $token, EscolaTransfer $transfer, User $user): void
    {
        // auch eine nicht vermerkte Datei (not_recorded) lässt sich entfernen (#67, Auflage 193)
        if (! $transfer->isUndoable() && ! $transfer->isRemovable()) {
            throw new InvalidArgumentException('Diese Übertragung lässt sich nicht rückgängig machen.');
        }
        try {
            $this->client->delete($token, $transfer->escola_student_id, (int) $transfer->escola_file_id);
        } catch (EscolaException $e) {
            // Datei schon entfernt (z. B. von Hand in Escola): gilt als erledigt
            if ($e->code() !== 'not_found') {
                throw $e;
            }
        }
        DB::transaction(function () use ($transfer, $user): void {
            // Fehlercode nur bei «failed» (CHECK escola_transfers_error_check): eine entfernte not_recorded-Datei gilt als rückgängig
            $transfer->forceFill(['status' => 'undone', 'undone_at' => now(), 'undone_by_id' => $user->id, 'error_code' => null])->save();
            // «nicht eintretend» (#67, Auflage 190): ohne offene Datei in Escola auch die Zuordnung löschen
            $student = $transfer->transition_student_id !== null
                ? TransitionStudent::query()->whereKey($transfer->transition_student_id)->lockForUpdate()->first()
                : null;
            if ($student !== null && $student->not_entering_at !== null) {
                self::forgetLinkIfDone($student);
            }
            $document = $transfer->signed_document_id !== null
                ? SignedDocument::query()->withoutContent()->find($transfer->signed_document_id)
                : null;
            $stillTransferred = $document !== null && EscolaTransfer::query()->where('signed_document_id', $document->id)
                ->where('dry_run', false)->where('status', 'succeeded')->exists();
            if ($document !== null && ! $stillTransferred) {
                $this->workflow->markNotTransferred($document);
            }
        });
        SecurityLog::record('escola.transfer_undone', Organization::id(), [
            'transfer_id' => $transfer->id,
            'student_id' => $transfer->transition_student_id,
        ]);
    }

    /**
     * Upload gelungen, Vermerk in registry gescheitert: Datei in Escola wieder löschen. Gelingt das nicht, bleibt ein
     * Eintrag «failed» (not_recorded) mit escola_file_id, damit die Datei im Dossier auffindbar ist.
     */
    private function compensate(string $token, TransitionStudent $student, SignedDocument $document, string $kind, int $escolaId, bool $dryRun, User $user, ?int $fileId, ?string $batchId = null): void
    {
        if ($dryRun || $fileId === null) {
            return;
        }
        try {
            $this->client->delete($token, $escolaId, $fileId);

            return;
        } catch (EscolaException) {
            // Datei bleibt in Escola: unten mit ID protokollieren
        }
        try {
            $this->record($student, $document, $kind, $escolaId, false, $user, 'failed', 'not_recorded', $fileId, $batchId);
        } catch (Throwable) {
            // Datenbank nicht verfügbar: nur das Sicherheitsprotokoll bleibt (unten, ohne Inhalte)
        }
        SecurityLog::record('escola.transfer_not_recorded', Organization::id(), [
            'student_id' => $student->id,
            'escola_student_id' => $escolaId,
            'escola_file_id' => $fileId,
            'kind' => $kind,
        ]);
    }

    /** Absage für Kinder «nicht eintretend» (#67, U31): keine neue Zuordnung, keine neue Übertragung. */
    public const NOT_ENTERING = 'Das Kind tritt nicht in die Sekundarschule ein – es wird nichts mehr nach Escola übertragen.';

    /** @throws InvalidArgumentException */
    private static function assertEntering(TransitionStudent $student): void
    {
        if ($student->not_entering_at !== null) {
            throw new InvalidArgumentException(self::NOT_ENTERING);
        }
    }

    /**
     * Zuordnung zu Escola leeren, sobald keine Datei des Kindes mehr in Escola liegt (#67, Auflage 190). Aufruf in einer
     * Transaktion mit gesperrtem Kind; gibt zurück, ob die Zuordnung jetzt leer ist.
     */
    public static function forgetLinkIfDone(TransitionStudent $student): bool
    {
        if (EscolaTransfer::query()->where('transition_student_id', $student->id)->removable()->exists()) {
            return false;
        }
        if ($student->escola_student_id !== null || $student->escola_link_confirmed_at !== null || $student->escola_link_confirmed_by_id !== null) {
            $student->forceFill(['escola_student_id' => null, 'escola_link_confirmed_at' => null, 'escola_link_confirmed_by_id' => null])->save();
        }

        return true;
    }

    public function hasActiveTransfers(TransitionStudent $student): bool
    {
        return EscolaTransfer::query()->where('transition_student_id', $student->id)->where('dry_run', false)
            ->where('status', 'succeeded')->exists();
    }

    /**
     * Zielordner nach Name (Pfad mit «/») suchen und prüfen (Auflage 159).
     *
     * @throws EscolaException
     */
    public function resolveFolder(string $token, int $escolaId, string $kind): EscolaFolder
    {
        $transition = trim((string) config('registry.escola.folder_transition', ''));
        $specialNeeds = trim((string) config('registry.escola.folder_special_needs', ''));
        $target = $kind === SignatureRequest::KIND_SPECIAL_NEEDS ? $specialNeeds : $transition;
        // Rückseite nur in den eigenen SL/SHP-Ordner, nie in den Ordner des Formulars
        if ($target === '' || ($kind === SignatureRequest::KIND_SPECIAL_NEEDS && self::same($specialNeeds, $transition))) {
            throw new EscolaException('folder_not_configured');
        }
        $segments = array_values(array_filter(array_map('trim', explode('/', $target)), fn (string $s): bool => $s !== ''));
        $folder = $this->client->folder($token, $escolaId);
        // Wurzelordner: nur «sichtbar» bricht ab (Escola liefert dort die Sichtbarkeit nicht immer)
        if ($folder->visibleToGuardians === true || $folder->visibleToStudents === true) {
            throw new EscolaException('folder_visible');
        }
        foreach ($segments as $segment) {
            $match = null;
            foreach ($folder->subfolders as $sub) {
                if (self::same($sub['name'], $segment)) {
                    $match = $sub;
                    break;
                }
            }
            if ($match === null) {
                throw new EscolaException('folder_missing');
            }
            $folder = $this->client->folder($token, $escolaId, $match['id']);
            self::assertHidden($folder->visibleToGuardians, $folder->visibleToStudents, $match['visible_to_guardians'], $match['visible_to_students']);
        }

        return $folder;
    }

    /**
     * Sichtbarkeit aus Ordner und Eintrag in der Liste des übergeordneten Ordners: sichtbar → Abbruch; für Eltern oder
     * Schüler:innen nirgends angegeben → unbekannt, Abbruch.
     *
     * @throws EscolaException
     */
    private static function assertHidden(?bool $guardians, ?bool $students, ?bool $listedGuardians, ?bool $listedStudents): void
    {
        if ($guardians === true || $students === true || $listedGuardians === true || $listedStudents === true) {
            throw new EscolaException('folder_visible');
        }
        if (($guardians === null && $listedGuardians === null) || ($students === null && $listedStudents === null)) {
            throw new EscolaException('folder_visibility_unknown');
        }
    }

    /** @throws EscolaException */
    private function pdf(SignedDocument $document): string
    {
        try {
            /** @var SignedDocument $full */
            $full = SignedDocument::query()->findOrFail($document->id);

            return $full->pdf();
        } catch (DecryptException|InvalidArgumentException) {
            throw new EscolaException('document_invalid');
        }
    }

    private function record(TransitionStudent $student, SignedDocument $document, string $kind, int $escolaId, bool $dryRun, User $user, string $status, ?string $error, ?int $fileId, ?string $batchId = null): void
    {
        EscolaTransfer::query()->create([
            'batch_id' => $batchId,
            'transition_student_id' => $student->id,
            'signed_document_id' => $document->id,
            'document_kind' => $kind,
            'escola_student_id' => $escolaId,
            'escola_file_id' => $fileId,
            'dry_run' => $dryRun,
            'status' => $status,
            'error_code' => $error,
            'performed_by_id' => $user->id,
            'performed_at' => now(),
        ]);
    }

    /** @return array{kind: string, label: string, folder: string|null, file_name: string, size: int, status: string, error: string|null} */
    private function item(string $kind, ?EscolaFolder $folder, string $fileName, int $size, string $status, ?string $error): array
    {
        return [
            'kind' => $kind,
            'label' => self::KIND_LABELS[$kind],
            'folder' => $folder?->pathLabel(),
            'file_name' => $fileName,
            'size' => $size,
            'status' => $status,
            'error' => $error !== null ? (self::ERROR_LABELS[$error] ?? self::ERROR_LABELS['provider_error']) : null,
        ];
    }

    private static function same(string $a, string $b): bool
    {
        return Str::lower(trim($a)) === Str::lower(trim($b));
    }
}
