<?php

namespace App\Transition\Form;

use App\Models\DocumentCode;
use App\Models\OnsiteSignature;
use App\Models\PaperScan;
use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\SignedOriginal;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Signature\Attendance;
use App\Signature\OnsiteSignatures;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\ClassStatus;
use App\Transition\GuardianAuthority;
use App\Transition\GuardianTwins;
use App\Transition\Handover\HandoverConsent;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\TalkDateMails;
use App\Transition\Process\TalkWaiver;
use App\Transition\Process\TransitionDataEraser;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use App\Transition\Scan\PaperScans;
use App\Transition\SchoolModel;
use App\Transition\SpecialNeeds\SpecialNeedsVersions;
use EduKSX\Core\Data\SocialSecurityNumber;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Formular je Kind (Stories D1–D4, E1–E2, Formular der Sekundarschule): Personalien prüfen, Erziehungsberechtigte, ZE1 mit
 * Gymnasium/Privatschule, Elterngespräch, ZE2 bei Nichteinigung (U10, durch die KLP), Bemerkungen und Rückseite.
 * Entwurf jederzeit; Abschliessen prüft die Pflichtangaben. Nach dem Abschluss ist nichts mehr änderbar und die
 * Rückseite für die Klassenlehrperson nicht mehr lesbar (Auflage 40). Der Stand wird aus den Angaben berechnet, nie
 * als Klartext gespeichert (Auflage 12).
 *
 * Gleichzeitige Bearbeitung (#26): Vorder- und Rückseite teilen einen Stand (`transition_forms.lock_version`). Jedes
 * Speichern und Abschliessen nennt den Stand, mit dem die Seite geladen wurde; ist er nicht mehr aktuell, wird nichts
 * gespeichert ({@see FormConflict}). Der Stand steigt bei jedem Speichern, auch wenn sich am Formular selbst nichts
 * ändert (z. B. nur Personalien), damit ein zweites Fenster den Konflikt immer bemerkt.
 */
final class TransitionFormService
{
    /** Person mit Vermerk «kein Elternzugang» entfernt nur die Schulverwaltung (#350, Auflage 755) */
    public const NO_ACCESS_GUARDIAN = 'Bei dieser erziehungsberechtigten Person ist «kein Elternzugang» vermerkt. Entfernen kann sie nur die Schulverwaltung der Sekundarschule.';

    public const RESTRICTED_GUARDIAN = 'Diese Person ist als nicht oder nur informationsberechtigt erfasst. Entfernen kann sie nur die Schulverwaltung der Sekundarschule.';

    public const REOPEN_BOARD = 'Die Schulpflege ist mit diesem Kind befasst. Das Formular lässt sich deshalb nicht mehr wieder öffnen.';

    /** Rückfrage vor dem Ausschalten des Zusatzformulars mit vorhandenen Angaben (Z7, #202). */
    public const DISCARD_CONFIRM = 'Für die Beilage «Fördermassnahmen» sind schon Angaben erfasst. Bitte bestätigen, dass sie gelöscht werden sollen.';

    /**
     * Stand eines Kindes für Listen (ohne Inhalte). Ohne `$withResult` (Rolle ohne placement_decisions.read_sensitive)
     * nur offen, in Arbeit oder abgeschlossen – ohne Elternerklärung bzw. Ergebnis.
     */
    public static function status(TransitionStudent $student, bool $withResult = true): string
    {
        $form = $student->form;
        /** @var array<int, PlacementDecision> $decisions */
        $decisions = $student->placementDecisions->keyBy('stage')->all();
        $first = $decisions[1] ?? null;
        $second = $decisions[2] ?? null;
        if ($first === null && $form === null) {
            return 'open';
        }
        if ($form?->submitted_at === null) {
            return 'draft';
        }
        if (! $withResult) {
            return 'submitted';
        }
        if ($first?->parent_consent === ParentConsent::Agreed->value) {
            return 'agreed_ze1';
        }

        return $second?->parent_consent === ParentConsent::Agreed->value ? 'agreed_ze2' : 'school_board';
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'open' => 'Offen',
            'draft' => 'In Arbeit',
            'submitted' => 'Abgeschlossen',
            'agreed_ze1' => 'Abgeschlossen – einverstanden (ZE1)',
            'agreed_ze2' => 'Abgeschlossen – einverstanden (ZE2)',
            'school_board' => 'Nicht einverstanden – Entscheid der Schulpflege verlangt',
            default => $status,
        };
    }

    /**
     * Sieht die Klassenlehrperson die Herkunft im Formular noch (DB-Standard RS10)? Bis zum Abschluss der Klasse; öffnet die
     * Verwaltung ein Formular wieder, ist die Klasse wieder in Arbeit. Längste Frist: Ablauf des Zugangs.
     */
    public static function originOpen(TransitionStudent $student): bool
    {
        return $student->transitionClass()->value('status') !== ClassStatus::Submitted;
    }

    /** Stand für die Konfliktprüfung; 0, solange es noch kein Formular gibt. */
    public static function version(TransitionStudent $student): int
    {
        return $student->form->lock_version ?? 0;
    }

    public function form(TransitionStudent $student): TransitionForm
    {
        return $student->form ?? TransitionForm::query()->create(['transition_student_id' => $student->id]);
    }

    public function decision(TransitionStudent $student, int $stage): PlacementDecision
    {
        return PlacementDecision::query()->firstOrCreate(['transition_student_id' => $student->id, 'stage' => $stage]);
    }

    /** «Schule und Unterricht» prüft die Klassenlehrperson (#874, Auflage 2231): nur diese Felder, nie Lehrplan oder Abteilung. */
    public const SCHOOLING = ['external_school', 'previous_school_location', 'entry_on', 'kindergarten_entry_on'];

    /** @param array<string, mixed> $data */
    private static function applySchooling(TransitionStudent $student, array $data): void
    {
        if (! is_array($data['schooling'] ?? null)) {
            return;
        }
        $details = TransitionStudentDetail::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        $schooling = $before = $details->schooling ?? [];
        foreach (self::SCHOOLING as $key) {
            if (! array_key_exists($key, $data['schooling'])) {
                continue;
            }
            $value = trim((string) $data['schooling'][$key]);
            unset($schooling[$key]);
            if ($value !== '') {
                $schooling[$key] = $value;
            }
        }
        // die Reihenfolge der Schlüssel zählt nicht
        if ($schooling == $before) {
            return;
        }
        $details ??= (new TransitionStudentDetail)->forceFill(['transition_student_id' => $student->id]);
        $details->forceFill(['schooling' => $schooling === [] ? null : $schooling])->save();
    }

    public const FURTHER_CLOSED = 'Die Eltern haben Nein gesagt. Weitere Angaben lassen sich nicht mehr erfassen.';

    /**
     * Nach einem Nein der Eltern (#1081) nimmt auch eine früher geöffnete Seite keine weiteren Angaben mehr an; der Rest wird gespeichert.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withoutFurther(TransitionStudent $student, array $data): array
    {
        if (HandoverConsent::collects($student->unsetRelation('guardians'))) {
            return $data;
        }
        unset($data['remarks'], $data['special_needs_required'], $data['special_needs_discard']);
        foreach (['ze1', 'ze2'] as $stage) {
            if (is_array($data[$stage] ?? null)) {
                unset($data[$stage]['has_attachments'], $data[$stage]['conversation_remark'], $data[$stage]['file_note']);
            }
        }
        if (is_array($data['schooling'] ?? null)) {
            $data['schooling'] = array_intersect_key($data['schooling'], ['reviewed' => true]);
        }

        return $data;
    }

    /**
     * Entwurf speichern (validierte Angaben des Controllers).
     *
     * @param  array<string, mixed>  $data
     * @return int Stand nach diesem Speichern (#604); er steigt um eins oder mehr
     *
     * @throws FormConflict veralteter Stand
     */
    public function save(TransitionStudent $student, array $data, int $version): int
    {
        return DB::transaction(function () use ($student, $data, $version): int {
            RoundLock::assertAccessible($student->transition_round_id);
            $form = $this->claim($student, $version);
            $data = self::withoutFurther($student, $data);
            /** @var array<string, mixed> $personal */
            $personal = (array) ($data['personal'] ?? []);
            $student->fill(array_intersect_key($personal, array_flip([
                'family_name', 'given_name', 'born_on', 'nationality_code', 'first_language_code',
                'street_address', 'postal_code', 'locality', 'phone',
            ])));
            $student->personal_data_reviewed_at = ($personal['reviewed'] ?? false) ? ($student->personal_data_reviewed_at ?? now()) : null;
            if (is_array($data['schooling'] ?? null)) {
                $student->schooling_reviewed_at = (bool) ($data['schooling']['reviewed'] ?? false) ? ($student->schooling_reviewed_at ?? now()) : null;
            }
            // zuerst das Kind, dann die Angaben sperren (gleiche Reihenfolge wie Meldungen der Eltern und Import)
            $student->save();
            self::applySchooling($student, $data);

            $touched = [];
            foreach ([1, 2] as $position) {
                /** @var array<string, mixed>|null $guardian */
                $guardian = $data['guardians'][$position] ?? null;
                $existing = TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->first();
                if (! is_array($guardian) || trim((string) ($guardian['last_name'] ?? '')) === '') {
                    // mit der Person fiele der Vermerk «kein Elternzugang» weg (#350, Auflage 755): nur die Verwaltung
                    if ($existing !== null && ParentAccess::query()->where('transition_guardian_id', $existing->id)->whereNotNull('no_access_at')->lockForUpdate()->exists()) {
                        throw ValidationException::withMessages(['guardians' => self::NO_ACCESS_GUARDIAN]);
                    }
                    // Eine Einschränkung löst nur die Verwaltung (#877, Auflage 2238), auch nicht über Entfernen und neu Erfassen
                    if ($existing !== null && ! $existing->parental()) {
                        throw ValidationException::withMessages(['guardians' => self::RESTRICTED_GUARDIAN]);
                    }
                    $existing?->delete();

                    continue;
                }
                $values = array_intersect_key($guardian, array_flip(['relationship_type', 'last_name', 'first_name', 'email', 'mobile_phone']));
                // einschränken ja, lockern nur die Verwaltung; eine früher geöffnete Seite hebt darum nichts auf (#877)
                $authority = GuardianAuthority::tryFrom((string) ($guardian['authority'] ?? ''));
                if ($authority !== null && ($existing === null || $authority->below($existing->authority))) {
                    $values['authority'] = $authority;
                }
                if ($existing !== null) {
                    // Vermerk «keine Zustellung» bleibt auch bei geändertem Namen (sicherer Fall: lieber keine Mail als
                    // eine Mail trotz Kontaktverbot); aufheben nur die Verwaltung (#327, Review)
                    $existing->fill($values)->save();
                    if ($existing->wasChanged(['last_name', 'first_name', 'email'])) {
                        $touched[] = $existing->id;
                    }
                } else {
                    $touched[] = TransitionGuardian::query()->create($values + ['transition_student_id' => $student->id, 'position' => $position])->id;
                }
            }
            GuardianTwins::assertNone($student->id, $touched, 'guardians');

            // Gymnasium/Privatschule und Bemerkungen gibt es nur auf dem Formular der Sekundarschule (#124, M6) und auf dem ZE1 V8 (#825)
            if (SchoolModel::schoolFieldsFor($student->round)) {
                /** @var array<string, mixed> $ze1 */
                $ze1 = (array) ($data['ze1'] ?? []);
                $form->fill(array_intersect_key($ze1, array_flip(['is_registered_gymnasium', 'is_registered_private_school', 'is_registered_sport_school', 'has_attachments'])));
                /** @var array<string, mixed> $remarks */
                $remarks = (array) ($data['remarks'] ?? []);
                $form->fill(array_intersect_key($remarks, array_flip(['remarks', 'remarks_signed_place', 'remarks_signed_on'])));
            }
            ProcessFields::applyForm($form, $data);
            // Zusatzformular «erforderlich» (Z7, #202, U47): nur, wenn die Einschulung die Rückseite verwendet. Ausschalten
            // löscht vorhandene Angaben der Rückseite, aber nur nach Rückfrage (special_needs_discard)
            if (array_key_exists('special_needs_required', $data) && SchoolModel::specialNeedsPageFor($student)) {
                $required = (bool) $data['special_needs_required'];
                if (! $required && $form->special_needs_required && self::hasSpecialNeedsData($form)) {
                    if (! (bool) ($data['special_needs_discard'] ?? false)) {
                        throw ValidationException::withMessages(['special_needs_required' => self::DISCARD_CONFIRM]);
                    }
                    self::forgetSpecialNeeds($student, $form);
                }
                $form->special_needs_required = $required;
            }
            // Vermerk «Mit den Eltern geprüft» (#193, Auflage 602): nur der Zeitpunkt; fehlt der Schlüssel, bleibt er
            if (array_key_exists('data_checked', $data)) {
                $form->forceFill(['data_checked_at' => (bool) $data['data_checked'] ? ($form->data_checked_at ?? now()) : null]);
            }
            $form->save();

            // Anforderungsstufen nur der geführten Fächer (#124); ohne Niveaufächer bleibt levels leer
            $model = SchoolModel::fromRound($student->round);
            foreach (['ze1', 'ze2'] as $stage) {
                if (is_array($data[$stage] ?? null) && array_key_exists('levels', $data[$stage])) {
                    $levels = $model->cleanLevels(is_array($data[$stage]['levels']) ? $data[$stage]['levels'] : null);
                    $data[$stage]['levels'] = $levels === [] ? null : $levels;
                }
            }
            $ze1 = (array) ($data['ze1'] ?? []);
            $ze2 = (array) ($data['ze2'] ?? []);

            $fields = ['division', 'levels', 'decided_place', 'decided_on', 'conversation_held_on', 'conversation_place', 'conversation_remark', 'parent_consent', 'parents_declared_place', 'parents_declared_on'];
            $first = $this->decision($student, 1);
            // Abteilungswunsch der Eltern nur im ZE1 (#214); bei «einverstanden» leert ihn das Modell (Auflage 673)
            $first->fill(array_intersect_key($ze1, array_flip([...$fields, 'parent_division'])));
            $problem = ProcessFields::modeProblem($student, $first, $ze1);
            if ($problem !== null) {
                throw ValidationException::withMessages(['ze1.conversation_mode' => $problem]);
            }
            ProcessFields::applyFirst($first, $ze1);
            $this->recordAttendance($student, $first, $ze1);
            $first->save();

            if ($first->parent_consent === ParentConsent::Disagreed->value) {
                $second = $this->decision($student, 2)->fill(array_intersect_key($ze2, array_flip([...$fields, 'school_head_name', 'secondary_teacher_name', 'school_head_email', 'secondary_teacher_email', 'file_note'])));
                $this->recordAttendance($student, $second, $ze2);
                $second->save();
            } else {
                // ZE2 nur nach «nicht einverstanden» im ZE1
                PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 2)->get()->each->delete();
            }

            return $form->lock_version;
        });
    }

    /**
     * Wer am Gespräch dabei war (#831, Auflage 2243): nur bei zwei erfassten Personen gespeichert. Fehlt der Schlüssel, bleibt der Wert.
     *
     * @param  array<string, mixed>  $data
     */
    private function recordAttendance(TransitionStudent $student, PlacementDecision $decision, array $data): void
    {
        if (array_key_exists('guardians_present', $data)) {
            $two = count(Attendance::recorded($student->load('guardians'))) === 2;
            $decision->guardians_present = $two ? Attendance::value((array) ($data['guardians_present'] ?? [])) : null;
        }
    }

    public const ATTENDANCE_MISSING = 'Bitte wählen, wer am Gespräch dabei war.';

    /**
     * Fehlende Angaben für den Abschluss (Feld → Meldung); leer = abschliessbar.
     *
     * @return array<string, string>
     */
    public function missing(TransitionStudent $student): array
    {
        $form = $student->form;
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $second = $student->placementDecisions->firstWhere('stage', 2);
        $missing = [];
        if ($student->personal_data_reviewed_at === null) {
            $missing['personal.reviewed'] = 'Bitte die Personalien prüfen und bestätigen.';
        }
        // Die AHV-Nummer sperrt den Abschluss nicht mehr (RS11): Die Klassenlehrperson sieht und korrigiert sie nicht. Eine
        // falsche Prüfziffer meldet die Seite des Kindes der Schulverwaltung.
        $model = SchoolModel::fromRound($student->round);
        // ohne erziehungsberechtigte Person kann niemand unterschreiben (#877), auch wenn noch gar niemand erfasst ist (#942)
        if (! $student->guardians->contains(fn (TransitionGuardian $g): bool => $g->parental())) {
            $missing['guardians.1.authority'] = 'Bitte mindestens eine Person als erziehungsberechtigt erfassen.';
        }
        if ($first?->division === null) {
            $missing['ze1.division'] = 'Bitte die Abteilung wählen ('.$model->divisionList().').';
        }
        foreach ($model->subjects as $subject) {
            if (($first?->levels[$subject->value] ?? null) === null) {
                $missing['ze1.levels.'.$subject->value] = 'Bitte die Anforderungsstufe in '.$subject->label().' wählen.';
            }
        }
        if (TalkWaiver::chosen($first)) {
            $problem = TalkWaiver::problem($student);
            if ($problem !== null) {
                $missing['ze1.conversation_mode'] = $problem;
            }
        } elseif (ProcessFields::withoutTalk($first)) {
            $missing['ze1.conversation_mode'] = TalkWaiver::CORRESPONDENCE_ENDED;
        } elseif ($first?->conversation_held_on === null) {
            $missing['ze1.conversation_held_on'] = 'Bitte das Datum des Elterngesprächs eintragen.';
        }
        $twoPersons = count(Attendance::recorded($student)) === 2;
        if ($twoPersons && ! ProcessFields::withoutTalk($first) && Attendance::present($first) === null) {
            $missing['ze1.guardians_present'] = self::ATTENDANCE_MISSING;
        }
        if ($first?->parent_consent === null) {
            $missing['ze1.parent_consent'] = 'Bitte die Erklärung der Eltern wählen.';
        }
        if ($first?->parent_consent === ParentConsent::Disagreed->value) {
            if ($second?->conversation_held_on === null) {
                $missing['ze2.conversation_held_on'] = 'Bitte das Datum des zweiten Elterngesprächs eintragen.';
            }
            if ($twoPersons && Attendance::present($second) === null) {
                $missing['ze2.guardians_present'] = self::ATTENDANCE_MISSING;
            }
            if ($second?->division === null) {
                $missing['ze2.division'] = 'Bitte die Abteilung des Antrags (ZE2) wählen.';
            }
            foreach ($model->subjects as $subject) {
                if (($second?->levels[$subject->value] ?? null) === null) {
                    $missing['ze2.levels.'.$subject->value] = 'Bitte die Anforderungsstufe in '.$subject->label().' (ZE2) wählen.';
                }
            }
            if ($second?->parent_consent === null) {
                $missing['ze2.parent_consent'] = 'Bitte die Erklärung der Eltern zum ZE2 wählen.';
            }
        }
        // Rückseite K4 nur, wenn die Einschulung sie verwendet (#124, M6, Entscheid B: eigene Einstellung) und sie für
        // dieses Kind erforderlich ist (Zusatzformular, Z7, #202)
        if (SchoolModel::specialNeedsRequiredFor($student) && $form?->special_needs_completed_at === null) {
            $missing['special_needs'] = 'Bitte die Beilage «Fördermassnahmen» ausfüllen und abschliessen (auch wenn keine Massnahmen bestehen).';
        }

        return $missing;
    }

    /** Hinweis beim Feld und offener Punkt bei falscher Prüfziffer (#161); nennt die Nummer nie (Auflage 39). */
    public const SOCIAL_SECURITY_NUMBER_CHECK_DIGIT = 'Die Prüfziffer der AHV-Nummer stimmt nicht. Bitte die Nummer kontrollieren.';

    /**
     * Meldung zur AHV-Nummer des Kindes, wenn sie erfasst ist und Format oder Prüfziffer nicht stimmen (Prüfung aus
     * eduksx/core, #161); sonst null. Nur für die Schulverwaltung mit Leserecht.
     */
    public static function socialSecurityNumberProblem(TransitionStudent $student): ?string
    {
        $value = $student->social_security_number;
        if ($value === null || trim($value) === '') {
            return null;
        }

        return self::socialSecurityNumberMessage(SocialSecurityNumber::problem($value));
    }

    /** Meldung zur Fehlerart von `SocialSecurityNumber::problem()`: Format mit dem Text von Core, Prüfziffer eigener. */
    public static function socialSecurityNumberMessage(?string $problem): ?string
    {
        return match ($problem) {
            null => null,
            SocialSecurityNumber::CHECK_DIGIT => self::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT,
            default => (string) __('eduksx::validation.social_security_number.'.SocialSecurityNumber::FORMAT, ['attribute' => 'AHV-Nummer']),
        };
    }

    /**
     * Abschliessen: danach nur noch lesen; Rückseite für die Klassenlehrperson nicht mehr sichtbar. Die Pflichtangaben
     * werden nach der Sperre am aktuellen Stand geprüft; fehlt etwas, bleibt alles unverändert.
     *
     * @param  bool  $specialNeeds  false = Zugang ohne Beilage «Fördermassnahmen»: Eine offene Beilage verhindert den Abschluss nicht (#1044)
     *
     * @throws ValidationException fehlende Angaben (Feld → Meldung)
     * @throws FormConflict veralteter Stand
     */
    public function submit(TransitionStudent $student, int $version, bool $specialNeeds = true): void
    {
        DB::transaction(function () use ($student, $version, $specialNeeds): void {
            RoundLock::assertAccessible($student->transition_round_id);
            $form = $this->claim($student, $version);
            $student->refresh();
            $student->setRelation('form', $form);
            $student->load('placementDecisions');
            $missing = array_diff_key($this->missing($student), $specialNeeds ? [] : ['special_needs' => true]);
            if ($missing !== []) {
                throw ValidationException::withMessages($missing);
            }
            // geplantes Standortgespräch (#744): nach dem Abschluss könnte die Klassenlehrperson es nicht mehr zurückziehen
            TalkDateMails::clear($form);
            $form->forceFill(['submitted_at' => now(), 'preliminary_talk_planned_on' => null, 'preliminary_talk_shared_at' => null])->save();
            // nur ZE1 und ZE2; die Stufe 3 (Schulpflege, #66) bleibt unverändert
            PlacementDecision::query()->where('transition_student_id', $student->id)->whereIn('stage', [1, 2])->get()
                ->each(fn (PlacementDecision $d) => $d->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save());
        });
    }

    /**
     * Abgeschlossenes Formular durch die Verwaltung wieder öffnen (D4, #19): Abschluss und Bestätigung der unterschriebenen
     * Rückseite fallen weg (das Papier passt danach nicht mehr sicher zum Stand), die Klasse gilt wieder als in Arbeit.
     * Der Grund ist eine feste Kategorie (ReopenReason, #86, Auflage 139), kein Freitext; im Sicherheitsprotokoll stehen
     * nur IDs (ohne Grund, Auflage 171), die handelnde Person hält SecurityLog fest (Auflage 140).
     */
    public function reopen(TransitionStudent $student, ReopenReason $reason, ReviewCause $cause = ReviewCause::Change, bool $keepSheets = true): void
    {
        $form = $student->form;
        if ($form === null || $form->submitted_at === null) {
            throw new InvalidArgumentException('Das Formular ist nicht abgeschlossen.');
        }
        // Sobald die Schulpflege befasst ist (Stufe 3, #66), bleibt das Formular abgeschlossen (keine verwaiste Stufe 3)
        if (BoardDecisionService::exists($student)) {
            throw new InvalidArgumentException(self::REOPEN_BOARD);
        }
        DB::transaction(function () use ($student, $form, $reason, $cause, $keepSheets): void {
            // keine Unterschrift vor Ort und kein Scan dazwischen (#833)
            TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->first();
            $form->forceFill([
                'submitted_at' => null,
                'paper_signature_confirmed_at' => null,
                'form_paper_confirmed_at' => null,
                'reopened_at' => now(),
                'reopen_reason_category' => $reason->value,
                // Prüfstand (#113): eine Prüfung gilt nur für den geprüften Abschluss
                'reviewed_at' => null,
                'reviewed_by_id' => null,
                'review_cause' => $cause,
            ])->save();
            PlacementDecision::query()->where('transition_student_id', $student->id)->whereIn('stage', [1, 2])->get()
                ->each(fn (PlacementDecision $d) => $d->forceFill(['status' => 'draft', 'submitted_at' => null, 'signed_form_received_on' => null])->save());
            // Unterschriebene Blätter gelten nicht mehr und bleiben als «Ersetzt»; zeigen sie eine falsche Person, weg damit (#833)
            if ($keepSheets) {
                SignedOriginals::supersede($student->id);
                PaperScans::keep($student);
            } else {
                SignedOriginals::discardCurrent($student);
                TransitionStudent::query()->whereKey($student->id)->toBase()->update(['personal_data_confirmed_at' => null]);
            }
            // Unterschriften vor Ort gelten nur für den abgeschlossenen Stand (#201, Auflage 608)
            OnsiteSignatures::forget($student);
            // Scans gehören zum bestätigten Papier, das nach dem Wiederöffnen nicht mehr sicher zum Stand passt (#231)
            PaperScans::forget($student);
            HandoverConsent::reopened($student);
            $class = $student->transitionClass;
            if ($class !== null && $class->status === ClassStatus::Submitted) {
                $class->forceFill(['status' => ClassStatus::InProgress])->save();
            }
        });
        SecurityLog::record('form.reopened', Organization::id(), ['student_id' => $student->id, 'class_id' => $student->transition_class_id]);
    }

    /**
     * Rückseite speichern (K4). Massnahmen werden ersetzt; mit `complete` gilt sie als ausgefüllt.
     *
     * @param  array<string, mixed>  $data
     * @return int Stand nach diesem Speichern (#604); er steigt um eins oder mehr
     *
     * @throws FormConflict veralteter Stand
     */
    public function saveSpecialNeeds(TransitionStudent $student, array $data, bool $complete, int $version): int
    {
        return DB::transaction(function () use ($student, $data, $complete, $version): int {
            RoundLock::assertAccessible($student->transition_round_id);
            $form = $this->claim($student, $version);
            if (! HandoverConsent::collects($student->unsetRelation('guardians'))) {
                throw ValidationException::withMessages(['measures' => self::FURTHER_CLOSED]);
            }
            TransitionMeasure::query()->where('transition_student_id', $student->id)->get()->each->delete();
            // nur ohne echte Daten: Nach dem Ausschalten von #1044 gelten die früheren Fassungen nicht mehr
            SpecialNeedsVersions::forget($student->id);
            /** @var list<array<string, mixed>> $measures */
            $measures = (array) ($data['measures'] ?? []);
            foreach ($measures as $measure) {
                TransitionMeasure::query()->create(array_intersect_key($measure, array_flip(['measure_type', 'detail', 'started_in', 'provider_name', 'recommendation']))
                    + ['transition_student_id' => $student->id]);
            }
            $form->fill(array_intersect_key($data, array_flip([
                'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note',
                'special_needs_teacher_signed_on', 'parents_confirmed_completeness_on', 'records_access_status',
                'records_access_acknowledged_on',
            ])));
            $form->special_needs_completed_at = $complete ? ($form->special_needs_completed_at ?? now()) : null;
            $form->save();

            return $form->lock_version;
        });
    }

    /** Liegen Angaben der Rückseite vor (Werte, Abschluss, Papier, Massnahmen, Dokumentcode, Unterschrift vor Ort)? */
    public static function hasSpecialNeedsData(TransitionForm $form): bool
    {
        foreach ([...TransitionForm::SPECIAL_NEEDS_COLUMNS, 'paper_signature_confirmed_at'] as $column) {
            if (($form->getAttributes()[$column] ?? null) !== null) {
                return true;
            }
        }
        $student = $form->transition_student_id;

        return TransitionMeasure::query()->where('transition_student_id', $student)->exists()
            || DocumentCode::query()->where('transition_student_id', $student)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists()
            || OnsiteSignature::query()->where('transition_student_id', $student)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists()
            || PaperScan::query()->where('transition_student_id', $student)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists()
            || SignedOriginal::query()->where('transition_student_id', $student)->where('document', DocumentCodes::SPECIAL_NEEDS)->exists();
    }

    /**
     * Angaben der Rückseite löschen (Zusatzformular ausgeschaltet, Z7, #202): Werte wie bei «nicht eintretend»
     * (NotEnteringService), Massnahmen, Dokumentcodes und Unterschriften vor Ort der Rückseite; einzeln gelöscht, damit die
     * Historie nur «deleted» ohne Werte festhält. Sicherheitsprotokoll nur mit IDs. Speichert das Formular nicht.
     */
    private static function forgetSpecialNeeds(TransitionStudent $student, TransitionForm $form): void
    {
        // gemeinsamer Baustein mit dem Lösch-Job (#22), Verhalten gleich
        ['measures' => $measures, 'document_codes' => $codes, 'onsite_signatures' => $onsite, 'paper_scans' => $scans, 'signed_originals' => $originals]
            = TransitionDataEraser::forgetSpecialNeeds($student, $form);
        SecurityLog::record('special_needs.discarded', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'measures' => $measures,
            'document_codes' => $codes,
            'onsite_signatures' => $onsite,
            'paper_scans' => $scans,
            'signed_originals' => $originals,
        ]);
    }

    /**
     * Konfliktprüfung (#26), nur innerhalb einer Transaktion: Formularzeile sperren, Stand vergleichen, Stand erhöhen.
     * Gibt es noch kein Formular, gilt Stand 0; legen zwei Fenster es gleichzeitig an, verliert das zweite.
     */
    private function claim(TransitionStudent $student, int $version): TransitionForm
    {
        // zuerst das Kind, wie beim Wiederöffnen und beim Löschen der weiteren Angaben (#1081): gleiche Reihenfolge, keine gegenseitige Sperre
        TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->value('id');
        $form = TransitionForm::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        if ($form === null) {
            if ($version !== 0) {
                throw new FormConflict;
            }
            try {
                $form = TransitionForm::query()->create(['transition_student_id' => $student->id]);
            } catch (UniqueConstraintViolationException) {
                throw new FormConflict;
            }
        } elseif ($form->lock_version !== $version) {
            throw new FormConflict;
        }
        if ($form->submitted_at !== null) {
            // z. B. gleichzeitig in einem anderen Fenster abgeschlossen: Meldung statt Fehler 500
            throw ValidationException::withMessages(['form' => 'Das Formular ist abgeschlossen. Änderungen sind nur über die Verwaltung möglich.']);
        }
        TransitionForm::query()->whereKey($form->id)->increment('lock_version');

        return $form->refresh();
    }
}
