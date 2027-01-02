<?php

namespace App\Signature;

use App\Access\HouseSight;
use App\Jobs\DeleteRemoteDocument;
use App\Jobs\FetchSignedDocument;
use App\Jobs\SendSignatureRequest;
use App\Models\AccessLink;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\SignatureSignee;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormTemplateIncomplete;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\ParentConsent;
use App\Transition\Process\PrimarySchoolHeads;
use App\Transition\Process\TalkWaiver;
use App\Transition\SchoolModel;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Ablauf der digitalen Unterschrift (#16, U18–U23, Plan #16/#17, Datenschutz-Auflagen 147–167):
 *
 * 1. Die Klassenlehrperson schliesst das Formular ab, sieht die Empfänger:innen (nur eigene Klasse) und löst den
 *    Versand aus (initiate). Je Kind zwei Dokumente: Formular (ZE1, bei Nichteinigung mit ZE2) und Rückseite (K4, nur
 *    Klassenlehrperson und Eltern, U22). Ohne eigenes Formular der Schule (#124, M6, Entscheid A und Entscheid
 *    08.12.2026 14:32) ist das Dokument «form» nur der VSA-Zuteilungsentscheid 1 (Klassenlehrperson und Eltern); bei
 *    Nichteinigung folgt der Zuteilungsentscheid 2 als eigenes Dokument «ze2» (Klassenlehrperson, Eltern, Lehrperson
 *    Sekundarschule, Schulleitung). Die Rückseite nur, wenn die Einschulung sie verwendet (Entscheid B, Auflage 338).
 *    Jede erziehungsberechtigte Person mit E-Mail unterschreibt selbst; alle parallel (gleiche Reihenfolge).
 * 2. Der Job SendSignatureRequest (nur IDs) übernimmt den Auftrag atomar (prepared → sending), erzeugt das PDF jedes
 *    Mal neu (ohne AHV-Nummer, Auflage 148), liest die Adressen frisch, ersetzt sie ausserhalb Produktion durch die
 *    Test-Empfänger:in (Auflage 149) und übergibt alles dem SignatureService. Nichts davon wird gespeichert.
 * 3. Abgleich per Webhook (nur Anstoss) und Befehl registry:signaturen-abgleichen (alle 15 Minuten): poll → bei
 *    «unterschrieben» fetch (Prüfsumme, verschlüsselt ablegen) → deleteRemote mit wachsender Wartezeit.
 * 4. Verwaltung: withdraw, resend, Papier-Rückfall; recall (U31) löscht alles sofort.
 * 5. Ende des Übertritts (#513): endRound zieht laufende Aufträge zurück; versendet wird nur bei offener Einschulung.
 */
final class SignatureWorkflow
{
    public const STATUS_LABELS = [
        'prepared' => 'Wird gesendet',
        'sending' => 'Wird gesendet',
        'sent' => 'Zur Unterschrift versendet',
        'partially_signed' => 'Teilweise unterschrieben',
        'completed' => 'Unterschrieben, wird abgeholt',
        'stored' => 'Unterschrieben und abgelegt',
        'withdrawn' => 'Zurückgezogen',
        'failed' => 'Versand fehlgeschlagen',
        'declined' => 'Unterschrift abgelehnt',
        'expired' => 'Abgelaufen',
        'superseded' => 'Ersetzt',
    ];

    public const FAILURE_LABELS = [
        'dry_run' => 'Probelauf: Die Anbindung hat den Auftrag geprüft, aber nichts an Deepsign gesendet.',
        'no_test_recipient' => 'Keine Test-Empfänger:in eingerichtet: ausserhalb der Produktion wird nichts versendet.',
        'recipient_missing' => 'Eine E-Mail-Adresse fehlt oder «keine Zustellung» ist vermerkt.',
        'unreachable' => 'Die Deepsign-Anbindung ist nicht erreichbar.',
        'not_configured' => 'Die Deepsign-Anbindung ist nicht eingerichtet.',
        'declined' => 'Eine Person hat die Unterschrift abgelehnt.',
        'withdrawn_remote' => 'Deepsign hat den Auftrag zurückgezogen (Frist abgelaufen).',
        'not_found' => 'Der Auftrag ist bei Deepsign nicht mehr vorhanden.',
        'internal_error' => 'Interner Fehler beim Erzeugen des Dokuments.',
        'retention_ended' => 'Die Löschfrist ist abgelaufen, das Dokument wurde nicht mehr abgeholt.',
        'round_not_open' => 'Die Einschulung war beim Versand nicht offen.',
    ];

    /** Nötige Person ohne digitalen Weg (#831, Auflage 2246): nennt sie nicht und lässt vor Ort und Papier offen. */
    public const GUARDIAN_UNREACHABLE = 'Eine Person, deren Unterschrift es braucht, ist digital nicht erreichbar (keine E-Mail-Adresse erfasst oder «keine Zustellung» vermerkt). Bitte vor Ort oder auf Papier unterschreiben lassen.';

    /** Absage bei «nicht eintretend» (#67, U31); ohne Namen der Schule (Auflage 336). */
    public const NOT_ENTERING = 'Das Kind tritt nicht in die Sekundarschule ein – es wird nichts mehr zur Unterschrift gesendet.';

    /** Absage ausserhalb einer offenen Einschulung (#513, Auflage 1519). */
    public const ROUND_NOT_OPEN = 'Die Einschulung ist nicht offen – es wird nichts zur Unterschrift gesendet.';

    /** So lange nach dem Ende des Übertritts wird ein beim Dienst fertig unterschriebenes Dokument noch abgeholt (Auflage 1519). */
    private const RESTORE_DAYS = 7;

    /** Absage für ein Dokument, das die Einschulung nicht verwendet (Rückseite aus, #124, Auflage 338). */
    public const NOT_USED = 'Dieses Dokument wird in dieser Einschulung nicht verwendet.';

    /** Absage für den Zuteilungsentscheid 2 ohne Nichteinigung bzw. mit Formular der Sekundarschule (#124). */
    public const NOT_NEEDED = 'Ein eigener Zuteilungsentscheid 2 ist nur ohne Formular der Sekundarschule und bei Nichteinigung nötig.';

    public const KIND_LABELS = [
        SignatureRequest::KIND_FORM => 'Formular',
        SignatureRequest::KIND_SECOND_DECISION => 'Zuteilungsentscheid 2',
        SignatureRequest::KIND_SPECIAL_NEEDS => 'Beilage «Fördermassnahmen»',
    ];

    public function __construct(
        private readonly SignatureService $service,
        private readonly FormPdf $pdf,
    ) {}

    /**
     * Dokumente der Unterschrift für ein Kind: Formular bzw. Zuteilungsentscheid 1; ohne Formular der Sekundarschule bei
     * Nichteinigung der Zuteilungsentscheid 2 als eigenes Dokument (#124, Entscheid 08.12.2026 14:32); die Rückseite nur,
     * wenn die Einschulung sie verwendet (#124, M6, Entscheid B, Auflage 338) und sie für dieses Kind erforderlich ist
     * (Zusatzformular, Z7, #202, U47).
     *
     * @return list<string>
     */
    public static function kinds(TransitionStudent $student): array
    {
        $kinds = [SignatureRequest::KIND_FORM];
        if (self::separateSecondDecision($student)) {
            $kinds[] = SignatureRequest::KIND_SECOND_DECISION;
        }
        if (SchoolModel::specialNeedsRequiredFor($student)) {
            $kinds[] = SignatureRequest::KIND_SPECIAL_NEEDS;
        }

        return $kinds;
    }

    /** Ohne Formular der Sekundarschule und bei Nichteinigung im ZE1: Zuteilungsentscheid 2 als eigenes Dokument. */
    public static function separateSecondDecision(TransitionStudent $student): bool
    {
        return ! SchoolModel::schoolFormFor($student)
            && $student->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value;
    }

    /** Bezeichnung des Dokuments; ohne Formular der Sekundarschule ist «form» der Zuteilungsentscheid 1 (#124, M6). */
    public static function kindLabel(string $kind, bool $schoolForm = true): string
    {
        return $kind === SignatureRequest::KIND_FORM && ! $schoolForm ? 'Zuteilungsentscheid 1' : self::KIND_LABELS[$kind];
    }

    /**
     * Bezeichnungen aufzählen: «A», «A und B», «A, B und C».
     *
     * @param  list<string>  $labels
     */
    public static function joinLabels(array $labels): string
    {
        $last = array_pop($labels);

        return $labels === [] ? (string) $last : implode(', ', $labels).' und '.$last;
    }

    /**
     * Titel bei Deepsign: Name der Schule aus den Einstellungen (wie der Kopf des Formulars, Auflage 336), ohne Namen
     * des Kindes (Auflage 20); die Referenz ist zufällig.
     */
    public static function documentTitle(string $kind, bool $schoolForm, string $reference): string
    {
        $school = RegistrySettings::school()['name'];

        return match (true) {
            $kind === SignatureRequest::KIND_SPECIAL_NEEDS => 'Übertritt '.$school.', Beilage – Ref. '.$reference,
            $kind === SignatureRequest::KIND_SECOND_DECISION => 'Zuteilungsentscheid 2 Übertritt '.$school.' – Ref. '.$reference,
            $schoolForm => 'Übertrittsformular '.$school.' – Ref. '.$reference,
            default => 'Zuteilungsentscheid 1 Übertritt '.$school.' – Ref. '.$reference,
        };
    }

    /**
     * Empfänger:innen und Hindernisse je Dokument (für die Klassenlehrperson vor dem Versand). Nur Namen und Adressen
     * des eigenen Kindes; der Aufrufer prüft die Klasse (BOLA, Auflage 162).
     *
     * @return array<string, array{kind: string, label: string, includes_second_stage: bool, recipients: list<array{role: string, role_label: string, name: string, email: string}>, problems: list<string>}>
     */
    public function plan(TransitionStudent $student, ?TransitionTeacher $teacher): array
    {
        $student->loadMissing(['form', 'guardians', 'placementDecisions', 'round']);
        $schoolForm = SchoolModel::schoolFormFor($student);
        $plan = [];
        foreach (self::kinds($student) as $kind) {
            // ZE2-Unterzeichnende: im Formular der Sekundarschule bzw. im eigenen Dokument «ze2», nie im ZE1 allein
            $second = match ($kind) {
                SignatureRequest::KIND_FORM => $schoolForm ? $this->secondStage($student) : null,
                SignatureRequest::KIND_SECOND_DECISION => $this->secondStage($student),
                default => null,
            };
            $recipients = [];
            $problems = [];
            if ($kind === SignatureRequest::KIND_SECOND_DECISION && $second === null) {
                $problems[] = 'Der Zuteilungsentscheid 2 ist noch nicht erfasst.';
            }
            // «nicht eintretend» (#67, U31): nichts mehr versenden
            if ($student->not_entering_at !== null) {
                $problems[] = self::NOT_ENTERING;
            }
            if ($student->form?->submitted_at === null) {
                $problems[] = 'Das Formular ist noch nicht abgeschlossen.';
            }
            // #1044: im gesperrten Zugang lässt sich das Formular mit offener Beilage abschliessen
            if ($kind === SignatureRequest::KIND_SPECIAL_NEEDS && $student->form?->special_needs_completed_at === null) {
                $problems[] = 'Die Beilage «Fördermassnahmen» ist noch nicht ausgefüllt.';
            }
            if ($teacher === null) {
                $problems[] = 'Keine Klassenlehrperson zugeordnet.';
            } else {
                $recipients[] = ['role' => 'teacher', 'role_label' => SignatureSignee::roleLabel('teacher'), 'name' => trim($teacher->given_name.' '.$teacher->family_name), 'email' => $teacher->email];
            }
            [$guardians, $unreachable] = $this->invitedGuardians($student, $kind);
            if ($unreachable) {
                $problems[] = $kind === SignatureRequest::KIND_FORM && TalkWaiver::chosen($student->placementDecisions->firstWhere('stage', 1)) ? TalkWaiver::REOPEN : self::GUARDIAN_UNREACHABLE;
            } elseif ($guardians->isEmpty()) {
                $problems[] = 'Für keine erziehungsberechtigte Person ist eine E-Mail-Adresse erfasst (oder «keine Zustellung» vermerkt).';
            }
            foreach ($guardians as $guardian) {
                $recipients[] = ['role' => 'guardian', 'role_label' => $guardian->relationship_type->label(), 'name' => trim($guardian->first_name.' '.$guardian->last_name), 'email' => (string) $guardian->email];
            }
            if ($second !== null) {
                foreach (['secondary_teacher' => ['secondary_teacher_email', 'secondary_teacher_name'], 'school_head' => ['school_head_email', 'school_head_name']] as $role => [$emailColumn, $nameColumn]) {
                    $email = trim((string) $second->getAttribute($emailColumn));
                    if ($email === '') {
                        $problems[] = 'Für den Zuteilungsentscheid 2 fehlt die E-Mail-Adresse: '.SignatureSignee::roleLabel($role).'.';

                        continue;
                    }
                    // früher war hier auch die Schulleitung Sek möglich (#735, Auflage 1984)
                    if ($role === 'school_head' && ! PrimarySchoolHeads::allowsSecondTalk($student, $email)) {
                        $problems[] = 'Im Zuteilungsentscheid 2 steht keine dienstliche Adresse der Schulleitung der Primarschule.';

                        continue;
                    }
                    $recipients[] = ['role' => $role, 'role_label' => SignatureSignee::roleLabel($role), 'name' => (string) $second->getAttribute($nameColumn), 'email' => $email];
                }
            }
            $emails = array_map(fn (array $r): string => strtolower($r['email']), $recipients);
            if (count($emails) !== count(array_unique($emails))) {
                $problems[] = 'Die gleiche E-Mail-Adresse ist mehrfach erfasst; jede Person braucht eine eigene Adresse.';
            }
            $plan[$kind] = [
                'kind' => $kind,
                'label' => self::kindLabel($kind, $schoolForm),
                'includes_second_stage' => $second !== null || $kind === SignatureRequest::KIND_SECOND_DECISION,
                'recipients' => $recipients,
                'problems' => $problems,
            ];
        }

        return $plan;
    }

    /**
     * Versand auslösen: legt je Dokument ohne Hindernis und ohne aktiven Auftrag einen Auftrag an; der Versand läuft
     * nach dem Commit im Job (nur IDs). Gibt die angelegten Aufträge und die Hindernisse zurück.
     *
     * @param  list<string>  $kinds
     * @return array{created: list<SignatureRequest>, problems: array<string, list<string>>}
     */
    public function initiate(TransitionStudent $student, array $kinds, AccessLink|User $initiator, ?TransitionTeacher $teacher): array
    {
        $plan = $this->plan($student, $teacher);
        $created = [];
        $problems = [];
        DB::transaction(function () use ($student, $kinds, $initiator, $teacher, $plan, &$created, &$problems): void {
            // unter Sperre wie jedes Schreiben (Auflage 1506): ein gleichzeitiger Abschluss wartet oder gewinnt
            $round = TransitionRound::query()->whereKey($student->transition_round_id)->sharedLock()->first();
            if ($round === null || ! $round->isAccessible()) {
                $problems = array_fill_keys($kinds, [self::ROUND_NOT_OPEN]);

                return;
            }
            foreach ($kinds as $kind) {
                $entry = $plan[$kind] ?? null;
                if ($entry === null) {
                    // Rückseite, die die Einschulung nicht verwendet (Auflage 338), bzw. ZE2 ohne Nichteinigung oder mit
                    // Formular der Sekundarschule: serverseitig nie versenden
                    $problems[$kind] = [$kind === SignatureRequest::KIND_SECOND_DECISION ? self::NOT_NEEDED : self::NOT_USED];

                    continue;
                }
                if ($entry['problems'] !== []) {
                    $problems[$kind] = $entry['problems'];

                    continue;
                }
                $active = SignatureRequest::query()->where('transition_student_id', $student->id)
                    ->where('document_kind', $kind)->whereIn('status', SignatureRequest::ACTIVE)->lockForUpdate()->exists();
                if ($active) {
                    $problems[$kind] = ['Für dieses Dokument läuft bereits eine Unterschrift.'];

                    continue;
                }
                $request = SignatureRequest::query()->create([
                    'transition_student_id' => $student->id,
                    'document_kind' => $kind,
                    'includes_second_stage' => $entry['includes_second_stage'],
                    'provider' => $this->service->provider(),
                    'initiated_by_type' => $initiator instanceof AccessLink ? 'access_link' : 'user',
                    'initiated_by_access_link_id' => $initiator instanceof AccessLink ? $initiator->id : null,
                    'initiated_by_user_id' => $initiator instanceof User ? $initiator->id : null,
                ]);
                $this->createSignees($request, $student, $teacher);
                SendSignatureRequest::dispatch($request->id, $request->organization_id)->afterCommit();
                $created[] = $request;
            }
        });

        return ['created' => $created, 'problems' => $problems];
    }

    /**
     * Job SendSignatureRequest: PDF neu erzeugen, Adressen frisch lesen, an den Dienst übergeben.
     *
     * Wettlauf mit withdraw(): Der Job übernimmt den Auftrag zuerst atomar (prepared → sending, bedingtes Update mit
     * neuer lock_version). Zieht die Verwaltung während des Aufrufs beim Dienst zurück, scheitert das Speichern danach
     * am optimistischen Sperren; das eben angelegte Dokument wird dann beim Dienst zurückgezogen und gelöscht.
     */
    public function send(SignatureRequest $request): void
    {
        $claimed = SignatureRequest::query()->inOrganization($request->organization_id)->whereKey($request->id)->where('status', 'prepared')
            ->update(['status' => 'sending', 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
        if ($claimed === 0) {
            return;   // inzwischen zurückgezogen oder schon versendet
        }
        $request->refresh();
        $production = app()->environment('production');
        $testRecipient = (string) config('registry.signature.test_recipient', '');
        if (! $production && ! self::validTestRecipient($testRecipient)) {
            $this->fail($request, 'no_test_recipient');

            return;
        }
        $student = $request->student()->with(['form', 'guardians', 'placementDecisions', 'round'])->firstOrFail();
        if (! $student->round->isAccessible()) {
            $this->fail($request, 'round_not_open');   // Auflage 1519: Ende des Übertritts zwischen Auftrag und Versand

            return;
        }
        // Formular der Sekundarschule oder VSA-Zuteilungsentscheide (#124, M6, Entscheid A); eingefrorene Kopie der Einschulung
        $schoolForm = SchoolModel::schoolFormFor($student);
        if ($request->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS
            && (! SchoolModel::specialNeedsRequiredFor($student) || $student->form?->special_needs_completed_at === null)) {
            $this->fail($request, 'internal_error');   // Auflage 338: keine Rückseite ohne Rückseite in der Einschulung bzw. ohne «erforderlich» (Z7); nie eine offene (#1044)

            return;
        }
        if ($request->document_kind === SignatureRequest::KIND_SECOND_DECISION && ! self::separateSecondDecision($student)) {
            $this->fail($request, 'internal_error');   // Auflage 335: ZE2 nur ohne Formular und bei Nichteinigung

            return;
        }
        $signees = $request->signees()->with(['teacher', 'guardian'])->get();
        $second = $request->includes_second_stage ? $this->secondStage($student) : null;
        $fields = $signees->map(fn (SignatureSignee $s): string => $s->signature_field)->values()->all();
        // Stellen und PDF aus derselben Fassung des Formulars (#933, Auflage 2340)
        $v8 = SchoolModel::v8For($student);
        try {
            $template = $v8 ? (new FormsV8)->pin($student, SignatureFields::document($request->document_kind)) : null;
        } catch (FormTemplateWithdrawn|FormTemplateIncomplete) {
            $this->fail($request, 'internal_error');

            return;
        }
        $positions = SignatureFields::positions($request->document_kind, $fields, $request->includes_second_stage, $schoolForm, $v8, $template);
        $inputs = [];
        foreach ($signees->values() as $index => $signee) {
            $email = $this->emailFor($signee, $second, $student);
            if ($email === null) {
                $this->fail($request, 'recipient_missing');

                return;
            }
            if (! $production) {
                $email = self::testAddress($testRecipient, $index + 1);
            }
            $inputs[] = new SigneeInput($email, $signee->signing_order, $positions[$index]);
        }

        // PDF jedes Mal neu, ohne AHV-Nummer (Auflage 148) und ohne Unterschriften vor Ort (#201); nur im Arbeitsspeicher. Ohne Formular der Sekundarschule
        // ZE1 und (nur bei Nichteinigung) ZE2 je als eigenes Dokument (Auflage 335)
        $bytes = match (true) {
            $request->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS => $this->pdf->specialNeedsBytes($student, false),
            $request->document_kind === SignatureRequest::KIND_SECOND_DECISION => $this->pdf->placementDecisionBytes($student, 2, false),
            $schoolForm => $this->pdf->formBytes($student, true, false),
            default => $this->pdf->placementDecisionBytes($student, 1, false),
        };
        $token = bin2hex(random_bytes(32));
        $reference = strtoupper(bin2hex(random_bytes(4)));
        $title = self::documentTitle($request->document_kind, $schoolForm, $reference);
        $webhookUrl = url('/webhooks/deepsign/'.$token);
        $webhook = str_starts_with($webhookUrl, 'https://') && (string) config('registry.signature.webhook_secret') !== '' ? $webhookUrl : null;

        try {
            $created = $this->service->create(new SignatureDocument($title, $reference, $bytes, $inputs, $webhook));
        } catch (SignatureException $e) {
            $this->fail($request, $e->errorCode);

            return;
        }
        try {
            DB::transaction(function () use ($request, $created, $signees, $bytes, $token, $webhook): void {
                foreach ($signees->values() as $index => $signee) {
                    $signee->forceFill(['provider_signee_ref' => $created->signeeRefs[$index] ?? null])->save();
                }
                // optimistisch gesperrt: inzwischen zurückgezogen → StaleModel
                $request->forceFill([
                    'status' => 'sent',
                    'provider_document_id' => $created->documentId,
                    'webhook_token_hash' => $webhook !== null ? hash('sha256', $token) : null,
                    'sent_sha256' => hash('sha256', $bytes),
                    'sent_at' => now(),
                    'next_poll_at' => now()->addMinutes(self::pollMinutes()),
                    'attempts' => 0,
                    'failure_code' => null,
                ])->save();
            });
        } catch (StaleModel) {
            // während des Aufrufs zurückgezogen: das neue Dokument darf nicht weiterlaufen
            $this->discardCreated($request, $created->documentId);
        } catch (Throwable $e) {
            $this->discardCreated($request, $created->documentId);

            throw $e;
        }
    }

    /**
     * Ein angelegtes, aber nicht vermerktes Dokument beim Dienst zurückziehen und löschen. Gelingt das Löschen nicht,
     * wird die Dokument-ID am (beendeten) Auftrag vermerkt, damit der Abgleich das Löschen mit Wartezeit wiederholt.
     */
    private function discardCreated(SignatureRequest $request, string $documentId): void
    {
        try {
            $this->service->withdraw($documentId);
        } catch (SignatureException) {
            // bereits beendet oder nicht erreichbar: Löschen versuchen bzw. später wiederholen
        }
        try {
            $this->service->delete($documentId);

            return;
        } catch (SignatureException $e) {
            if ($e->errorCode === 'not_found') {
                return;
            }
        }
        SignatureRequest::query()->inOrganization($request->organization_id)->whereKey($request->id)->whereNull('provider_document_id')
            ->update(['provider_document_id' => $documentId, 'next_poll_at' => now(), 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    /** Stand beim Dienst am Auftrag und an den Personen festhalten. */
    private function apply(SignatureRequest $request, RemoteStatus $remote): void
    {
        DB::transaction(function () use ($request, $remote): void {
            foreach ($request->signees()->get() as $signee) {
                $state = $signee->provider_signee_ref !== null ? ($remote->signees[$signee->provider_signee_ref] ?? null) : null;
                if ($remote->status === 'signed') {
                    $state = 'signed';
                }
                if ($state === 'signed' && $signee->signed_at === null) {
                    $signee->forceFill(['signed_at' => now()])->save();
                } elseif ($state === 'rejected' && $signee->declined_at === null && $signee->signed_at === null) {
                    $signee->forceFill(['declined_at' => now()])->save();
                }
            }
            $values = ['last_polled_at' => now(), 'attempts' => 0];
            $values += match ($remote->status) {
                'signed' => ['status' => 'completed', 'completed_at' => now(), 'next_poll_at' => now()],
                'rejected' => ['status' => 'declined', 'failure_code' => 'declined', 'next_poll_at' => now()],
                'withdrawn' => ['status' => 'expired', 'failure_code' => 'withdrawn_remote', 'next_poll_at' => now()],
                default => [
                    'status' => $request->signees()->whereNotNull('signed_at')->exists() ? 'partially_signed' : 'sent',
                    'next_poll_at' => now()->addMinutes(self::pollMinutes()),
                ],
            };
            $request->forceFill($values)->save();
        });
    }

    /** Job PollSignatureRequest: Stand nachlesen und den nächsten Schritt anstossen. */
    public function poll(SignatureRequest $request): void
    {
        if ($request->provider_document_id === null) {
            $request->forceFill(['next_poll_at' => null])->save();

            return;
        }
        if ($request->status === 'completed') {
            FetchSignedDocument::dispatch($request->id, $request->organization_id);

            return;
        }
        if (! in_array($request->status, ['sent', 'partially_signed'], true)) {
            if ($request->remote_deleted_at === null) {
                DeleteRemoteDocument::dispatch($request->id, $request->organization_id);
            } else {
                $request->forceFill(['next_poll_at' => null])->save();
            }

            return;
        }

        try {
            $remote = $this->service->status($request->provider_document_id);
        } catch (SignatureException $e) {
            if ($e->errorCode === 'not_found') {
                $request->forceFill(['status' => 'expired', 'failure_code' => 'not_found', 'remote_deleted_at' => now(), 'next_poll_at' => null, 'last_polled_at' => now()])->save();

                return;
            }
            $this->backoff($request, $e->errorCode);

            return;
        }

        $this->apply($request, $remote);

        if ($request->status === 'completed') {
            FetchSignedDocument::dispatch($request->id, $request->organization_id);
        } elseif (in_array($request->status, ['declined', 'expired'], true)) {
            DeleteRemoteDocument::dispatch($request->id, $request->organization_id);
        }
    }

    /** Job FetchSignedDocument: signiertes PDF holen, Prüfsumme prüfen, verschlüsselt ablegen (Auflage 152). */
    public function fetch(SignatureRequest $request): void
    {
        if ($request->status !== 'completed' || $request->provider_document_id === null) {
            return;
        }
        if ($this->deleteAfter($request)->isPast()) {
            // Löschfrist vorbei (Auflage 154): nicht mehr ablegen, nur beim Dienst löschen
            $request->forceFill(['status' => 'expired', 'failure_code' => 'retention_ended', 'attempts' => 0, 'next_poll_at' => now()])->save();
            DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();

            return;
        }
        try {
            $bytes = $this->service->download($request->provider_document_id);
        } catch (SignatureException $e) {
            if ($e->errorCode === 'not_found') {
                $request->forceFill(['status' => 'expired', 'failure_code' => 'not_found', 'remote_deleted_at' => now(), 'next_poll_at' => null])->save();

                return;
            }
            $this->backoff($request, $e->errorCode);

            return;
        }
        if (strlen($bytes) > SignedDocument::MAX_BYTES) {
            $this->backoff($request, 'invalid_response');

            return;
        }
        try {
            // Paralleles Abholen (Webhook und Abgleich): Auftrag sperren, Stand und vorhandenes PDF erneut prüfen
            $stored = DB::transaction(function () use ($request, $bytes): bool {
                $locked = SignatureRequest::query()->inOrganization($request->organization_id)->whereKey($request->id)->lockForUpdate()->first();
                if ($locked === null || $locked->status !== 'completed'
                    || SignedDocument::query()->where('signature_request_id', $request->id)->exists()) {
                    return false;
                }
                $document = new SignedDocument([
                    'signature_request_id' => $locked->id,
                    'signed_at' => $locked->completed_at ?? now(),
                    'delete_after' => $this->deleteAfter($locked),
                ]);
                $document->setPdf($bytes, SignedDocument::keyRefFor($locked->document_kind));
                $document->save();
                $locked->forceFill([
                    'status' => 'stored',
                    'stored_at' => now(),
                    'signed_sha256' => $document->sha256,
                    'attempts' => 0,
                    'next_poll_at' => now(),
                ])->save();
                $request->setRawAttributes($locked->getAttributes(), true);

                return true;
            });
        } catch (QueryException) {
            // nie die Abfrage samt Parametern (Chiffretext) in Protokolle oder failed_jobs
            throw new RuntimeException('signatures.fetch_store_failed');
        }
        unset($bytes);
        if (! $stored) {
            return;
        }
        // beim Dienst erst löschen, wenn das Original hier sicher liegt, auch aus einer äusseren Transaktion (#833)
        DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();
    }

    /** Job DeleteRemoteDocument: Dokument beim Dienst löschen (laufende zuerst zurückziehen), mit Wartezeit bei Fehlern. */
    public function deleteRemote(SignatureRequest $request): void
    {
        if ($request->provider_document_id === null || $request->remote_deleted_at !== null) {
            $request->forceFill(['next_poll_at' => null])->save();

            return;
        }
        if (in_array($request->status, ['sent', 'partially_signed', 'completed'], true)) {
            return;   // noch nicht abgeschlossen bzw. noch nicht abgeholt
        }
        if ($request->status === 'withdrawn' && ! $this->stopRemote($request)) {
            return;
        }
        try {
            $this->service->delete($request->provider_document_id);
        } catch (SignatureException $e) {
            if ($e->errorCode !== 'not_found') {
                $this->backoff($request, $e->errorCode);

                return;
            }
        }
        $request->forceFill(['remote_deleted_at' => now(), 'next_poll_at' => null, 'attempts' => 0])->save();
    }

    /**
     * Zurückgezogenen Auftrag vor dem Löschen beim Dienst beenden: endRound zieht nur in registry zurück, bei recall war
     * der Dienst vielleicht nicht erreichbar. False, wenn das Löschen unterbleibt: Wartezeit bei einem Fehler oder
     * wieder aufgenommen, weil das Dokument beim Dienst fertig unterschrieben ist (#513).
     */
    private function stopRemote(SignatureRequest $request): bool
    {
        $documentId = (string) $request->provider_document_id;
        $keepSigned = $this->restorable($request);
        try {
            if ($keepSigned && $this->service->status($documentId)->status === 'signed') {
                return ! $this->restoreSigned($request);
            }
            try {
                $this->service->withdraw($documentId);
            } catch (SignatureException $e) {
                if (! in_array($e->errorCode, ['not_found', 'conflict', 'dry_run'], true)) {
                    throw $e;
                }
                // eben noch fertig unterschrieben: Stand erneut lesen, nie ungeprüft löschen
                if ($keepSigned && $e->errorCode === 'conflict' && $this->service->status($documentId)->status === 'signed') {
                    return ! $this->restoreSigned($request);
                }
            }
        } catch (SignatureException $e) {
            if ($e->errorCode === 'not_found') {
                return true;
            }
            $this->backoff($request, $e->errorCode);

            return false;
        }

        return true;
    }

    /**
     * Darf ein beim Dienst fertig unterschriebenes Dokument nach dem Ende des Übertritts noch abgeholt werden? Nur kurze
     * Zeit, solange die Löschfrist läuft und das Dokument für das Kind noch gilt; sonst wird es gelöscht (Auflage 1519).
     */
    private function restorable(SignatureRequest $request): bool
    {
        $student = $request->student()->with(['form', 'placementDecisions', 'round'])->first();
        $submitted = $student?->form?->submitted_at;
        if ($student === null || $student->not_entering_at !== null || $request->round_ended_at === null || $request->sent_at === null
            || $submitted === null || $submitted->greaterThan($request->sent_at)
            || now()->greaterThan($request->round_ended_at->copy()->addDays(self::RESTORE_DAYS))
            || $this->deleteAfter($request)->isPast()
            || PaperConfirmation::confirmedForKind($student, $request->document_kind)
            || ($request->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS && ! SchoolModel::specialNeedsRequiredFor($student))) {
            return false;
        }

        return ! SignatureRequest::query()->where('transition_student_id', $request->transition_student_id)
            ->where('document_kind', $request->document_kind)->whereIn('status', SignatureRequest::ACTIVE)->exists();
    }

    /** Wieder aufnehmen und abholen; false, wenn das Dokument inzwischen nicht mehr gilt. */
    private function restoreSigned(SignatureRequest $request): bool
    {
        $restored = DB::transaction(function () use ($request): bool {
            // unter Sperre erneut prüfen: Das Formular könnte während des Aufrufs beim Dienst wieder geöffnet worden sein
            TransitionForm::query()->where('transition_student_id', $request->transition_student_id)->lockForUpdate()->first();
            if (! $this->restorable($request)) {
                return false;
            }
            foreach ($request->signees()->whereNull('signed_at')->get() as $signee) {
                $signee->forceFill(['signed_at' => now()])->save();
            }
            $request->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'withdrawn_at' => null,
                'round_ended_at' => null,
                'attempts' => 0,
                'next_poll_at' => now(),
            ])->save();
            SecurityLog::record('signatures.restored', $request->organization_id, [
                'request_id' => $request->id,
                'student_id' => $request->transition_student_id,
                'kind' => $request->document_kind,
            ], actor: Actor::system());

            return true;
        });
        if ($restored) {
            FetchSignedDocument::dispatch($request->id, $request->organization_id);
        }

        return $restored;
    }

    /**
     * Verwaltung: laufende Unterschrift zurückziehen (endgültig). Wirft SignatureException, wenn der Dienst nicht
     * erreichbar ist; ein bereits beendeter oder unbekannter Auftrag beim Dienst gilt als zurückgezogen. Ist das Dokument beim Dienst
     * eben fertig unterschrieben, wird es übernommen und der Rückzug abgebrochen (#989); beim Wiederöffnen entscheidet $keepSigned.
     *
     * @throws SignatureException|StaleModel|InvalidArgumentException
     */
    public function withdraw(SignatureRequest $request, ?User $user, string $reason = 'withdrawn', bool $keepSigned = false): void
    {
        if (! in_array($request->status, SignatureRequest::WITHDRAWABLE, true)) {
            throw new InvalidArgumentException('Dieser Auftrag lässt sich nicht mehr zurückziehen.');
        }
        if ($request->provider_document_id !== null) {
            try {
                $this->service->withdraw($request->provider_document_id);
            } catch (SignatureException $e) {
                if (! in_array($e->errorCode, ['not_found', 'conflict', 'dry_run'], true)) {
                    throw $e;
                }
                // in diesem Moment fertig unterschrieben: nicht als zurückgezogen löschen (#833, #989)
                $remote = $e->errorCode === 'conflict' && ($keepSigned || $reason !== 'reopened') ? $this->remoteStatus($request->provider_document_id) : null;
                if ($remote?->status === 'signed' && $reason !== 'reopened') {
                    $this->apply($request, $remote);
                    FetchSignedDocument::dispatch($request->id, $request->organization_id)->afterCommit();

                    throw new SignedMeanwhile;
                }
                if ($remote?->status === 'signed') {
                    throw new InvalidArgumentException('Das Dokument wurde bei Deepsign gerade fertig unterschrieben. Das Formular bleibt abgeschlossen. Bitte erneut versuchen, dann bleibt das unterschriebene Dokument aufbewahrt.');
                }
            }
        }
        $request->forceFill([
            'status' => 'withdrawn',
            'withdrawn_at' => now(),
            'next_poll_at' => $request->provider_document_id !== null ? now() : null,
            'failure_code' => null,
        ])->save();
        SecurityLog::record('signatures.withdrawn', Organization::id(), [
            'request_id' => $request->id,
            'student_id' => $request->transition_student_id,
            'kind' => $request->document_kind,
            'reason' => $reason,
        ]);
        if ($request->provider_document_id !== null) {
            DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();
        }
    }

    /**
     * Verwaltung: erneut senden. Zieht einen laufenden Auftrag zurück und legt einen neuen an; die Klassenlehrperson
     * bleibt dieselbe wie beim letzten Auftrag (sonst die erste der Klasse).
     *
     * @return array{created: list<SignatureRequest>, problems: array<string, list<string>>}
     */
    public function resend(TransitionStudent $student, string $kind, User $user): array
    {
        if ($student->not_entering_at !== null) {
            return ['created' => [], 'problems' => [$kind => [self::NOT_ENTERING]]];
        }
        // vor dem Zurückziehen: sonst ginge die laufende Unterschrift ohne Ersatz verloren
        if (! $student->round->isAccessible()) {
            return ['created' => [], 'problems' => [$kind => [self::ROUND_NOT_OPEN]]];
        }
        $latest = SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', $kind)
            ->whereIn('status', SignatureRequest::ACTIVE)->first()
            ?? SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', $kind)
                ->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($latest !== null && in_array($latest->status, ['completed', 'stored'], true)) {
            return ['created' => [], 'problems' => [$kind => ['Das Dokument ist bereits unterschrieben.']]];
        }
        $teacher = $this->teacherFor($student, $latest);
        // Hindernisse ebenfalls vor dem Zurückziehen, etwa eine nicht mehr erreichbare Person (#831, Auflage 2246)
        $problems = $this->plan($student, $teacher)[$kind]['problems'] ?? [];
        if ($problems !== []) {
            return ['created' => [], 'problems' => [$kind => $problems]];
        }
        if ($latest !== null && in_array($latest->status, SignatureRequest::WITHDRAWABLE, true)) {
            try {
                $this->withdraw($latest, $user, 'resend');
            } catch (SignedMeanwhile $e) {
                return ['created' => [], 'problems' => [$kind => [$e->getMessage()]]];
            }
        }

        return $this->initiate($student, [$kind], $user, $teacher);
    }

    /**
     * Wiederöffnen des Formulars (D4, #19): Die bisherigen Unterschriften gelten nicht mehr für den neuen Stand. Laufende
     * Aufträge werden bei Deepsign zurückgezogen (wie «zurückziehen», wirft SignatureException, wenn der Dienst nicht
     * erreichbar ist), unterschriebene bzw. abgelegte werden «ersetzt» (superseded) und beim Dienst gelöscht. Danach
     * kann nach dem erneuten Abschluss neu gesendet werden. Das ersetzte signierte PDF bleibt in registry als
     * «Ersetzt» (#833, SignedOriginals), die Beilage «Fördermassnahmen» wird gelöscht; der Nachweis signed_sha256/completed_at bleibt am
     * Auftrag, das Protokoll escola_transfers überlebt. Mit $keepSheets false (falsche Person auf dem Blatt) wird alles gelöscht.
     * Ein bereits nach Escola übertragenes Dokument bleibt dort unverändert (keine stille Änderung im Dossier, Hinweis).
     *
     * @return array{superseded: int, transferred: int} Anzahl beendeter Aufträge und davon bereits nach Escola übertragener Dokumente
     */
    public function supersede(TransitionStudent $student, ?User $user, bool $keepSheets = true): array
    {
        if ($keepSheets) {
            $this->fetchFinished($student);
        }
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->whereIn('status', SignatureRequest::ACTIVE)->with('signedDocument')->get();
        $transferred = 0;
        // zuerst die laufenden: scheitert ein Rückzug, bleibt alles Übrige unverändert
        [$running, $done] = $requests->partition(fn (SignatureRequest $r): bool => in_array($r->status, SignatureRequest::WITHDRAWABLE, true));
        foreach ($running as $request) {
            $this->withdraw($request, $user, 'reopened', $keepSheets && $request->document_kind !== SignatureRequest::KIND_SPECIAL_NEEDS);
        }
        foreach ($done as $request) {
            if ($request->signedDocument?->transferred_at !== null) {
                $transferred++;
            }
            $remote = $request->provider_document_id !== null && $request->remote_deleted_at === null;
            $request->forceFill(['status' => 'superseded', 'next_poll_at' => $remote ? now() : null, 'failure_code' => null])->save();
            if ($keepSheets && $request->signedDocument !== null) {
                SignedOriginals::keepSigned($request, $request->signedDocument);
            }
            SignedDocument::query()->where('signature_request_id', $request->id)->delete();
            SecurityLog::record('signatures.superseded', Organization::id(), [
                'request_id' => $request->id,
                'student_id' => $request->transition_student_id,
                'kind' => $request->document_kind,
            ]);
            if ($remote) {
                DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();
            }
        }

        return ['superseded' => $requests->count(), 'transferred' => $transferred];
    }

    /**
     * Fertig unterschrieben, aber noch nicht abgeholt: vor dem Ersetzen holen, sonst ginge das Original verloren (#833). Zuerst, bevor ein
     * laufender Auftrag zurückgezogen ist.
     *
     * @throws InvalidArgumentException der Dienst liefert es gerade nicht
     */
    private function fetchFinished(TransitionStudent $student): void
    {
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)->whereIn('status', ['completed', 'sent', 'partially_signed'])
            ->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS)->get();
        foreach ($requests as $request) {
            // zwischen zwei Abgleichen kann es beim Dienst schon fertig sein
            if ($request->status !== 'completed') {
                $remote = $request->provider_document_id === null ? null : $this->remoteStatus($request->provider_document_id);
                if ($remote?->status !== 'signed') {
                    continue;
                }
                $this->apply($request, $remote);
            }
            $this->fetch($request);
            if (SignatureRequest::query()->whereKey($request->id)->value('status') === 'completed') {
                throw new InvalidArgumentException('Ein unterschriebenes Dokument liess sich bei Deepsign noch nicht abholen. Das Formular bleibt abgeschlossen. Bitte später erneut versuchen. Gelingt es nicht, wählen Sie bei «Formular wieder öffnen» die Angabe «falsche Person»: Dann wird ohne das unterschriebene Dokument geöffnet.');
            }
        }
    }

    /** @throws SignatureException der Dienst ist nicht erreichbar */
    private function remoteStatus(string $documentId): ?RemoteStatus
    {
        try {
            return $this->service->status($documentId);
        } catch (SignatureException $e) {
            if (in_array($e->errorCode, ['not_found', 'dry_run'], true)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * U31 «nicht eintretend» (#67): alle Aufträge des Kindes beenden, signierte PDFs sofort löschen und die Dokumente beim
     * Dienst löschen lassen (Auflage 154). Läuft in der Transaktion von NotEnteringService (Aufträge gesperrt); das
     * Löschen beim Dienst folgt nach dem Commit (Job nur mit IDs, Auflage 192). Wiederholbar: ein zweiter Aufruf findet
     * nichts mehr zu tun. Gezählt wird vor dem Löschen (auch, wie viele signierte Dokumente schon in Escola liegen):
     * withdrawn = laufende Aufträge abgebrochen, not_withdrawn = davon beim Dienst nicht erreichbar (Löschen folgt mit
     * Wartezeit), documents = gelöschte signierte PDFs, transferred = davon schon nach Escola übertragen, remote =
     * Dokumente, deren Löschung beim Dienst angestossen ist.
     *
     * @param  string|null  $kind  nur diese Art, ohne Eintrag im Protokoll
     * @return array{withdrawn: int, not_withdrawn: int, documents: int, transferred: int, remote: int}
     */
    public function recall(TransitionStudent $student, ?string $kind = null): array
    {
        $counts = ['withdrawn' => 0, 'not_withdrawn' => 0, 'documents' => 0, 'transferred' => 0, 'remote' => 0];
        $requests = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->when($kind !== null, fn (Builder $q) => $q->where('document_kind', $kind))->lockForUpdate()->get();
        foreach ($requests as $request) {
            if (in_array($request->status, SignatureRequest::WITHDRAWABLE, true)) {
                $counts['withdrawn']++;
                if ($request->provider_document_id !== null) {
                    try {
                        $this->service->withdraw($request->provider_document_id);
                    } catch (SignatureException $e) {
                        // Löschen folgt über DeleteRemoteDocument mit Wartezeit
                        if (! in_array($e->errorCode, ['not_found', 'conflict', 'dry_run'], true)) {
                            $counts['not_withdrawn']++;
                        }
                    }
                }
            }
            // Escola-Stand vor dem Löschen (Vermerk am Dokument)
            $documents = SignedDocument::query()->withoutContent()->where('signature_request_id', $request->id)->get();
            $counts['documents'] += $documents->count();
            $counts['transferred'] += $documents->whereNotNull('transferred_at')->count();
            SignedDocument::query()->where('signature_request_id', $request->id)->delete();
            if ($request->isActive()) {
                $request->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now(), 'failure_code' => null]);
            }
            $remote = $request->provider_document_id !== null && $request->remote_deleted_at === null;
            $request->forceFill(['next_poll_at' => $remote ? now() : null])->save();
            if ($remote) {
                $counts['remote']++;
                DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();
            }
        }
        if ($kind === null) {   // für eine Art verriete die Zahl, dass es das Dokument gab
            SecurityLog::record('signatures.recalled', Organization::id(), ['student_id' => $student->id, 'count' => $requests->count()]);
        }

        return $counts;
    }

    /**
     * Laufende Unterschriften einer Einschulung für den Dialog zum Abschluss (#513), für alle ohne die Rückseite: Ihr
     * Stand steht ohne Leserecht auch in Zählern nicht (Auflagen 632, 1527).
     */
    public static function runningCount(TransitionRound $round, HouseSight $sight): int
    {
        return self::running($round)->when($sight->limited(), fn (Builder $q) => $q->whereIn('transition_student_id', $sight->idsIn($round->id)))->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS)->count();
    }

    /**
     * Ende des Übertritts (#513, Auflage 1519): laufende Aufträge zurückziehen, fertig unterschriebene bleiben. In
     * registry gilt es sofort; beim Dienst zieht DeleteRemoteDocument nach dem Commit zurück und löscht, mit Wartezeit,
     * wenn er nicht erreichbar ist; ein dort schon fertig unterschriebenes Dokument holt der Job ab. Läuft gerade ein Versand, räumt send() das neue Dokument selbst auf.
     * In einer Transaktion aufrufen, die die Einschulung sperrt.
     */
    public function endRound(TransitionRound $round, string $reason, ?Actor $actor = null): int
    {
        $requests = self::running($round)->orderBy('id')->lockForUpdate()->get();
        foreach ($requests as $request) {
            $remote = $request->provider_document_id !== null;
            $request->forceFill([
                'status' => 'withdrawn',
                'withdrawn_at' => now(),
                'round_ended_at' => now(),
                'next_poll_at' => $remote ? now() : null,
                'attempts' => 0,
                'failure_code' => null,
            ])->save();
            SecurityLog::record('signatures.withdrawn', $request->organization_id, [
                'request_id' => $request->id,
                'student_id' => $request->transition_student_id,
                'kind' => $request->document_kind,
                'reason' => $reason,
            ], actor: $actor);
            if ($remote) {
                DeleteRemoteDocument::dispatch($request->id, $request->organization_id)->afterCommit();
            }
        }

        return $requests->count();
    }

    /**
     * Einschulungen, deren Übertritt ohne Abschluss mit dem Beginn des Sek-Schuljahres geendet hat (oder die schon vor
     * dieser Regel abgeschlossen waren): laufende Aufträge zurückziehen. Wiederholbar; gibt die Anzahl zurück.
     */
    public function endFinishedRounds(): int
    {
        $count = 0;
        $rounds = TransitionRound::query()->whereIn('id', TransitionStudent::query()->select('transition_round_id')
            ->whereIn('id', SignatureRequest::query()->select('transition_student_id')->whereIn('status', SignatureRequest::WITHDRAWABLE)))->get();
        foreach ($rounds as $round) {
            if (! $round->isClosed() && ! $round->accessEnded()) {
                continue;
            }
            try {
                $count += DB::transaction(function () use ($round): int {
                    $locked = TransitionRound::query()->whereKey($round->id)->lockForUpdate()->first();

                    return $locked !== null && ($locked->isClosed() || $locked->accessEnded())
                        ? $this->endRound($locked, 'round_ended', Actor::system())
                        : 0;
                });
            } catch (Throwable $e) {
                report($e);   // eine Einschulung hält weder die übrigen noch den Abgleich auf
            }
        }

        return $count;
    }

    /** @return Builder<SignatureRequest> */
    private static function running(TransitionRound $round): Builder
    {
        return SignatureRequest::query()->whereIn('status', SignatureRequest::WITHDRAWABLE)
            ->whereIn('transition_student_id', TransitionStudent::query()->select('id')->where('transition_round_id', $round->id));
    }

    /**
     * Löschfrist (Auflage 154, vorläufig nach DATENSCHUTZ § 7): früheste von 30 Tagen nach der Übertragung nach Escola,
     * 3 Monaten nach dem Ende der Einschulung (Beginn des Sek-Schuljahrs, 1. August) und – für die Rückseite – dem
     * 31. Oktober des ersten Sek-Jahres.
     */
    public function deleteAfter(SignatureRequest $request, ?Carbon $transferredAt = null): Carbon
    {
        $student = $request->student;
        $round = TransitionRound::query()->withTrashed()->findOrFail($student->transition_round_id);
        // Stichtag wie der Lösch-Job (#22, Auflage 914): eingestellter Schuljahresbeginn statt fest 1. August
        $end = Carbon::instance(RetentionDates::cutoff($round));
        $candidates = [$end->copy()->addMonths((int) config('registry.signature.retention.months_after_round', 3))];
        if ($request->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS) {
            $candidates[] = Carbon::parse(sprintf('%04d-10-31', $round->school_year_start))->endOfDay();
        }
        if ($transferredAt !== null) {
            $candidates[] = $transferredAt->copy()->addDays((int) config('registry.signature.retention.days_after_transfer', 30));
        }

        return collect($candidates)->sortBy(fn (Carbon $c): int => $c->getTimestamp())->firstOrFail();
    }

    /** Übertragung nach Escola vermerken und die Löschfrist neu berechnen (#17). */
    public function markTransferred(SignedDocument $document): void
    {
        $now = now();
        $document->forceFill(['transferred_at' => $now, 'delete_after' => $this->deleteAfter($document->request, $now)])->save();
    }

    /**
     * Übertragung rückgängig gemacht (#17): Vermerk entfernen. Die Löschfrist wird dabei nie verlängert: es bleibt die
     * früheste von bisheriger Frist und Frist ohne Übertragung (Datenschutz-Auflage 167).
     */
    public function markNotTransferred(SignedDocument $document): void
    {
        $recomputed = $this->deleteAfter($document->request);
        $deleteAfter = $document->delete_after->lessThan($recomputed) ? $document->delete_after : $recomputed;
        $document->forceFill(['transferred_at' => null, 'delete_after' => $deleteAfter])->save();
    }

    /** Rückseite für die Sek sichtbar: digital unterschrieben und abgelegt oder Papier bestätigt (Plan #16). */
    public static function specialNeedsSigned(TransitionStudent $student): bool
    {
        if ($student->form?->paper_signature_confirmed_at !== null) {
            return true;
        }

        return SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->where('status', 'stored')->exists();
    }

    /**
     * Stand je Dokument (letzter Auftrag) für Oberflächen; ohne Adressen und Inhalte.
     *
     * Schlüssel wie kinds(): form, bei eigenem ZE2 ze2 (auch bei noch aktivem bzw. abgelegtem ZE2-Auftrag), mit Rückseite
     * special_needs.
     *
     * @return array<string, array{kind: string, label: string, status: string|null, status_label: string, failure: string|null, sent_at: string|null, completed_at: string|null, stored: bool, active: bool, withdrawable: bool, onsite_signed_on: string|null, signees: list<array{role: string, role_label: string, signed: bool, declined: bool}>}>
     */
    public static function summary(TransitionStudent $student): array
    {
        $requests = $student->relationLoaded('signatureRequests')
            ? $student->signatureRequests
            : $student->signatureRequests()->with('signees')->get();
        $schoolForm = SchoolModel::schoolFormFor($student);
        $kinds = self::kinds($student);
        // laufender bzw. abgelegter ZE2-Auftrag bleibt sichtbar (zurückziehen, herunterladen), auch wenn der ZE2 nach
        // einer Änderung (Einigung im ZE1, Formular der Sekundarschule) kein eigenes Dokument mehr wäre
        if (! in_array(SignatureRequest::KIND_SECOND_DECISION, $kinds, true)
            && $requests->contains(fn (SignatureRequest $r): bool => $r->document_kind === SignatureRequest::KIND_SECOND_DECISION && $r->isActive())) {
            array_splice($kinds, 1, 0, [SignatureRequest::KIND_SECOND_DECISION]);
        }
        $out = [];
        foreach ($kinds as $kind) {
            /** @var SignatureRequest|null $request */
            // aktiver Auftrag zuerst, sonst der neueste (UUIDv7: id ordnet bei gleicher Sekunde)
            $request = $requests->where('document_kind', $kind)
                ->sortByDesc(fn (SignatureRequest $r): string => ($r->isActive() ? '1' : '0').'|'.$r->created_at?->format('YmdHisu').'|'.$r->id)
                ->first();
            $out[$kind] = [
                'kind' => $kind,
                'label' => self::kindLabel($kind, $schoolForm),
                'status' => $request?->status,
                'status_label' => $request !== null ? self::STATUS_LABELS[$request->status] : 'Noch nicht versendet',
                'failure' => $request?->failure_code !== null ? (self::FAILURE_LABELS[$request->failure_code] ?? 'Fehler bei der Anbindung (Code '.$request->failure_code.').') : null,
                'sent_at' => $request?->sent_at?->toIso8601String(),
                'completed_at' => $request?->completed_at?->toIso8601String(),
                'stored' => $request?->status === 'stored',
                'active' => $request?->isActive() ?? false,
                'withdrawable' => $request !== null && in_array($request->status, SignatureRequest::WITHDRAWABLE, true),
                // Unterschrift vor Ort (#201): nur das Datum, nie Bild oder Name
                'onsite_signed_on' => in_array($kind, self::kinds($student), true)
                    ? OnsiteSignatures::completedAt($student, OnsiteSignatures::documentFor($student, $kind))?->copy()->setTimezone('Europe/Zurich')->toDateString()
                    : null,
                'signees' => $request === null ? [] : array_values($request->signees->map(fn (SignatureSignee $s): array => [
                    'role' => $s->role,
                    'role_label' => SignatureSignee::roleLabel($s->role),
                    'signed' => $s->signed_at !== null,
                    'declined' => $s->declined_at !== null,
                ])->all()),
            ];
        }

        return $out;
    }

    /** Klassenlehrperson für einen neuen Auftrag: die des letzten Auftrags, sonst die erste der Klasse. */
    public function teacherFor(TransitionStudent $student, ?SignatureRequest $latest = null): ?TransitionTeacher
    {
        $teacherId = $latest?->signees()->where('role', 'teacher')->value('transition_teacher_id');
        if (is_string($teacherId)) {
            $teacher = TransitionTeacher::query()->find($teacherId);
            if ($teacher !== null) {
                return $teacher;
            }
        }

        return $student->transitionClass?->teachers()->orderBy('family_name')->first();
    }

    public static function pollMinutes(): int
    {
        return max(1, (int) config('registry.signature.poll_minutes', 15));
    }

    /** Plus-Adresse je unterzeichnende Person (Auflage 149; Connectors lehnt gleiche Adressen ab). */
    public static function testAddress(string $recipient, int $number): string
    {
        $at = (int) strrpos($recipient, '@');

        return substr($recipient, 0, $at).'+'.$number.substr($recipient, $at);
    }

    public static function validTestRecipient(string $recipient): bool
    {
        return filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false && ! str_contains(explode('@', $recipient)[0], '+');
    }

    /** Läuft für das Kind noch eine digitale Unterschrift, die sich zurückziehen lässt? */
    public static function runningFor(string $studentId): bool
    {
        return SignatureRequest::query()->where('transition_student_id', $studentId)->whereIn('status', SignatureRequest::WITHDRAWABLE)->exists();
    }

    /** Hinweis, wenn jemand die Berechtigung verliert, während die Unterschrift läuft (#877, #887): zurückziehen entscheidet das Sekretariat. */
    public const AUTHORITY_CHANGED = ' Achtung: Eine digitale Unterschrift läuft noch; bitte zurückziehen und erneut senden, damit nur Erziehungsberechtigte unterschreiben.';

    /** ZE2 nur bei «nicht einverstanden» im ZE1. */
    private function secondStage(TransitionStudent $student): ?PlacementDecision
    {
        $first = $student->placementDecisions->firstWhere('stage', 1);
        if ($first?->parent_consent !== ParentConsent::Disagreed->value) {
            return null;
        }

        return $student->placementDecisions->firstWhere('stage', 2);
    }

    /** Dieselbe Meldung für Personen ohne `read_sensitive`: verrät nicht, wer am Gespräch war (#831, Auflage 2244). */
    public const GUARDIAN_UNREACHABLE_NEUTRAL = 'Digital im Moment nicht möglich. Bitte bei der Klassenlehrperson nachfragen.';

    /**
     * Eltern mit Einladung (#831, Auflage 2246), gemeinsam für Vorschau und Versand: nur, wer am Gespräch war. Ist eine dieser
     * Personen nicht erreichbar, geht nichts hinaus. Unbekannte Anwesenheit: Wie vor Ort braucht es
     * alle Erziehungsberechtigten, nicht nur die mit Adresse (#887, Auflage 2250). Vermerk «keine
     * Zustellung» (#327, Auflage 1236): nie eine Einladung.
     *
     * @return array{0: Collection<int, TransitionGuardian>, 1: bool} Personen und ob eine nötige Person nicht erreichbar ist
     */
    private function invitedGuardians(TransitionStudent $student, string $kind): array
    {
        $known = Attendance::known($student, OnsiteSignatures::documentFor($student, $kind));
        // nur Erziehungsberechtigte unterschreiben (#877)
        $parental = $student->guardians->filter(fn (TransitionGuardian $g): bool => $g->parental());
        $needed = $known === null ? $parental : $parental->whereIn('position', $known);
        $reachable = $needed->filter(fn (TransitionGuardian $g): bool => $g->receivesMail());

        // niemand erreichbar meldet plan() mit eigenem Text
        return [$reachable, $reachable->count() < ($known !== null ? count($known) : $needed->count()) && ($known !== null || $reachable->isNotEmpty())];
    }

    private function createSignees(SignatureRequest $request, TransitionStudent $student, ?TransitionTeacher $teacher): void
    {
        $kind = $request->document_kind;
        $second = $request->includes_second_stage;
        $schoolForm = SchoolModel::schoolFormFor($student);
        $v8 = SchoolModel::v8For($student);
        $positions = [];
        $rows = [];
        if ($teacher !== null) {
            $rows[] = ['role' => 'teacher', 'transition_teacher_id' => $teacher->id];
        }
        foreach ($this->invitedGuardians($student, $kind)[0] as $guardian) {
            $rows[] = ['role' => 'guardian', 'transition_guardian_id' => $guardian->id];
            $positions[$guardian->id] = $guardian->position;
        }
        if ($second) {
            $rows[] = ['role' => 'secondary_teacher'];
            $rows[] = ['role' => 'school_head'];
        }
        foreach ($rows as $row) {
            $field = SignatureFields::field($kind, $row['role'], $second, $schoolForm, $v8, $positions[$row['transition_guardian_id'] ?? ''] ?? 1);
            if ($field === null) {
                continue;
            }
            SignatureSignee::query()->create($row + [
                'signature_request_id' => $request->id,
                // alle parallel (Plan #16)
                'signing_order' => 1,
                'signature_field' => $field,
            ]);
        }
    }

    private function emailFor(SignatureSignee $signee, ?PlacementDecision $second, TransitionStudent $student): ?string
    {
        $email = match ($signee->role) {
            'teacher' => $signee->teacher?->email,
            // «keine Zustellung» und fehlende Erziehungsberechtigung gelten auch noch unmittelbar vor dem Versand (#831, #877, Auflage 2246)
            'guardian' => $signee->guardian?->parental() && $signee->guardian->receivesMail() ? $signee->guardian->email : null,
            'secondary_teacher' => $second?->secondary_teacher_email,
            'school_head' => $second?->school_head_email,
            default => null,
        };
        $email = trim((string) $email);
        // auch unmittelbar vor dem Versand: nie an die Schulleitung Sek (#735, Auflage 1984)
        if ($signee->role === 'school_head' && ! PrimarySchoolHeads::allowsSecondTalk($student, $email)) {
            return null;
        }

        return $email !== '' ? $email : null;
    }

    private function fail(SignatureRequest $request, string $code): void
    {
        $request->forceFill([
            'status' => 'failed',
            'failure_code' => substr($code, 0, 40),
            'attempts' => $request->attempts + 1,
            'next_poll_at' => null,
        ])->save();
    }

    /**
     * Wartezeit verdoppelt sich je Fehlversuch (höchstens 24 Stunden); nach max_attempts Abbruch mit Protokoll.
     * Beendete und fertig unterschriebene Aufträge werden danach täglich weiter versucht: Beim Dienst darf nichts offen bleiben (Auflage 1528).
     */
    private function backoff(SignatureRequest $request, string $code): void
    {
        $attempts = $request->attempts + 1;
        $max = (int) config('registry.signature.max_attempts', 10);
        if ($attempts >= $max && ! in_array($request->status, ['sent', 'partially_signed'], true)) {
            // gezählt wird nur bis zum Höchstwert, protokolliert einmal
            $request->forceFill(['attempts' => $max, 'next_poll_at' => now()->addDay(), 'last_polled_at' => now()])->save();
            if ($attempts === $max) {
                SecurityLog::record('signatures.sync_failed', $request->organization_id, ['request_id' => $request->id, 'error' => $code]);
            }

            return;
        }
        if ($attempts >= $max) {
            $request->forceFill(['attempts' => $attempts, 'next_poll_at' => null, 'last_polled_at' => now()])->save();
            SecurityLog::record('signatures.sync_failed', Organization::id(), ['request_id' => $request->id, 'error' => $code]);

            return;
        }
        $minutes = min(24 * 60, self::pollMinutes() * (2 ** ($attempts - 1)));
        $request->forceFill(['attempts' => $attempts, 'next_poll_at' => now()->addMinutes($minutes), 'last_polled_at' => now()])->save();
    }
}
