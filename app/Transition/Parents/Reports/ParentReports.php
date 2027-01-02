<?php

namespace App\Transition\Parents\Reports;

use App\Access\AccountRights;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\Form\FormReviewService;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Details\DetailRights;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\RelationshipType;
use App\Transition\RoundLock;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Personalien bestätigen oder Korrektur melden (#225, Paket E2, Auflagen 738, 741, 742):
 *
 * - «Angaben stimmen» speichert nur den Zeitpunkt am Zugang (`personal_data_confirmed_at`), keine Kopie der Daten.
 * - «Korrektur melden» und «zweite erziehungsberechtigte Person» legen je Feld eine Meldung an (Wert verschlüsselt),
 *   ändern aber nie die Personalien. Erlaubt sind nur die Felder aus DetailFields, soweit die Person sie sieht (DetailRights);
 *   die AHV-Nummer nur, wenn sie fehlt; nie K4, K5 und Abteilung. Die zweite Person nur mit SECOND_FIELDS.
 * - Das Sekretariat (Recht `parent_reports.write`) übernimmt oder lehnt ab, je Meldung bzw. alle eines Kindes. Erst
 *   «übernehmen» ändert die Personalien. Beim Entscheid wird der Wert geleert. Eine übernommene neue E-Mail-Adresse gilt
 *   erst nach erneuter Bestätigung (E1a, HMAC passt nicht mehr) als Zustelladresse.
 * - Die KLP sieht nur «Korrektur offen» bzw. «bestätigt am» (O8), nie den Inhalt.
 * - Löschen: 30 Tage nach dem Entscheid (prune), mit dem Kind, bei «nicht eintretend» und beim Abschluss.
 * - Protokoll nur mit IDs, Ziel und Feld, nie mit Werten; erst nach dem Commit.
 * - Höchstens eine offene Meldung je Person, Ziel und Feld bzw. je Kind und Feld der zweiten Person (Teil-UNIQUE,
 *   Migration `2026_12_16_030700`): Doppelklick oder gleichzeitige Meldungen ergeben keinen 500.
 */
final class ParentReports
{
    public const STUDENT = 'student';

    public const GUARDIAN = 'guardian';

    public const SECOND_GUARDIAN = 'second_guardian';

    /** @var array<string, string> Bezeichnung der Ziele (Verwaltung) */
    public const TARGET_LABELS = [
        self::STUDENT => 'Kind',
        self::GUARDIAN => 'Erziehungsberechtigte Person',
        self::SECOND_GUARDIAN => 'Neue zweite erziehungsberechtigte Person',
    ];

    /** @var array<string, string> Felder einer gemeldeten zweiten Person (nur bestehende Spalten) */
    public const SECOND_FIELDS = [
        'last_name' => 'Name',
        'first_name' => 'Vorname',
        'authority' => 'Erziehungsberechtigt',
        'relationship_type' => 'Beziehung zum Kind',
        'email' => 'E-Mail',
        'mobile_phone' => 'Telefon mobil',
    ];

    /** @var array<string, string> was eine eingeladene Person über sich selbst einträgt (#846); ihre E-Mail-Adresse steht in der Einladung */
    public const INVITED_FIELDS = [
        'last_name' => 'Name',
        'first_name' => 'Vorname',
        'authority' => 'Erziehungsberechtigt',
        'relationship_type' => 'Beziehung zum Kind',
        'street_address' => 'Strasse und Nummer',
        'postal_code' => 'PLZ',
        'locality' => 'Ort',
        'mobile_phone' => 'Telefon mobil',
        'phone' => 'Telefon privat',
    ];

    public const NO_RIGHT = 'Diese Angabe übernimmt nur, wer sie auch sonst bearbeiten darf, zum Beispiel das Sekretariat.';

    /** Frist bis zum Löschen entschiedener Meldungen (Tage) */
    public const RETENTION_DAYS = 30;

    /** @return array<string, string> */
    public static function fields(string $target): array
    {
        return $target === self::SECOND_GUARDIAN ? self::SECOND_FIELDS + self::INVITED_FIELDS : DetailFields::labels($target);
    }

    /**
     * «Angaben stimmen»: nur der Zeitpunkt (wie Auflage 602), je Bereich oder für alle gezeigten Angaben.
     *
     * @param  list<string>  $areas
     */
    public function confirm(ParentAccess $access, array $areas, bool $all = true): void
    {
        self::assertOpen($access);
        if (PendingSubmissions::needed($access)) {
            PendingSubmissions::submit($access, ParentPendingSubmission::DETAILS_CONFIRMED, ['areas' => $areas, 'all' => $all], $all ? '' : $areas[0]);

            return;
        }
        $this->confirmAt($access, $areas, $all, now());
    }

    /**
     * Bestätigung festhalten, ohne Brief mit dem Zeitpunkt des Eingangs.
     *
     * @param  list<string>  $areas
     */
    public function confirmAt(ParentAccess $access, array $areas, bool $all, Carbon $at): void
    {
        self::markAreas($access, $areas, $all, $at);
        self::log('parent_report.confirmed', $access, $all ? [] : ['areas' => $areas]);
    }

    /** @param list<string> $areas */
    private static function markAreas(ParentAccess $access, array $areas, bool $all = false, ?Carbon $at = null): void
    {
        $at ??= now();
        DB::transaction(function () use ($access, $areas, $all, $at): void {
            LoginWithoutLetter::lock($access);
            $access->forceFill(['confirmed_areas' => array_fill_keys($areas, $at->toIso8601String()) + ($access->confirmed_areas ?? [])]
                + ($all ? ['personal_data_confirmed_at' => $at] : []))->save();
        });
    }

    /** Name und E-Mail-Adresse der anderen erziehungsberechtigten Person zeigen oder nicht mehr (#841, Auflage 2216). */
    public function share(ParentAccess $access, bool $share): void
    {
        self::assertOpen($access);
        // neu gelesen: Bestätigt die Schule gleichzeitig eine frühere Freigabe, darf das Beenden nicht verloren gehen
        DB::transaction(function () use ($access, $share): void {
            RoundLock::assertAccessible($access->student->transition_round_id, 'share');
            LoginWithoutLetter::lock($access);
            if (! PendingSubmissions::needed($access)) {
                $this->setShared($access, $share);

                return;
            }
            PendingSubmissions::of($access, ParentPendingSubmission::SHARE)->delete();
            if (! $share) {
                $this->setShared($access, false);
            } elseif ($access->contact_shared_at === null) {
                PendingSubmissions::submit($access, ParentPendingSubmission::SHARE);
            }
        }, PendingSubmissions::ATTEMPTS);
    }

    /** Freigabe einer Person ohne Brief, von der Schule bestätigt (#1046) */
    public function shareConfirmed(ParentAccess $access): void
    {
        $this->setShared($access, true, 'confirmation');
    }

    private function setShared(ParentAccess $access, bool $share, string $by = 'parent'): void
    {
        if (($access->contact_shared_at !== null) === $share) {
            return;
        }
        $access->forceFill(['contact_shared_at' => $share ? now() : null])->save();
        self::log('parent_access.contact_shared', $access, ['shared' => $share, 'by' => $by, 'login' => $access->login_mode]);
    }

    /**
     * Korrekturen eines Bereichs melden (Kind oder eigene Angaben), alle oder keine. Leere Felder bleiben unverändert, eine noch offene
     * Meldung desselben Feldes wird ersetzt.
     *
     * @param  array<string, string>  $values  Feld → neuer Wert
     *
     * @throws ValidationException
     */
    public function report(ParentAccess $access, string $target, array $values): int
    {
        self::assertOpen($access);
        $rights = new DetailRights($access);
        $clean = [];
        $errors = [];
        foreach ($values as $field => $value) {
            abort_unless(in_array($target, [self::STUDENT, self::GUARDIAN], true) && $rights->allows($target, $field), 404);
            if (trim($value) === '') {
                continue;
            }
            try {
                $clean[$field] = self::validated($target, $field, $value);
            } catch (ValidationException $e) {
                $errors['values.'.$field] = $e->validator->errors()->first('value');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        if ($clean === []) {
            throw ValidationException::withMessages(['report' => 'Bitte mindestens eine Angabe eintragen.']);
        }
        $this->store($access, $target, $clean);

        return count($clean);
    }

    /**
     * «Meine Adresse übernehmen» (#874, Auflage 2230): Fehlt die Adresse des Kindes, schlägt die Person ihre eigene vor. Der Server
     * nimmt die erfasste Adresse, nie einen Wert aus der Anfrage. Das Sekretariat prüft auch diese Meldung.
     *
     * @throws ValidationException
     */
    public function adoptAddress(ParentAccess $access): void
    {
        self::assertOpen($access);
        abort_unless((new DetailRights($access))->address, 404);
        $clean = [];
        foreach (DetailRights::ADDRESS as $field) {
            $value = DetailFields::current(self::GUARDIAN, $field, $access->student, $access->guardian);
            if ($value !== null) {
                $clean[$field] = self::validated(self::STUDENT, $field, $value);
            }
        }
        // nur die Adresse vorgeschlagen, den Bereich nicht geprüft
        $this->store($access, self::STUDENT, $clean, false);
    }

    /** @param array<string, string> $clean geprüfte Werte */
    private function store(ParentAccess $access, string $target, array $clean, bool $checked = true): void
    {
        $student = $access->student;
        $guardianId = $target === self::GUARDIAN ? $access->transition_guardian_id : null;

        $write = fn () => DB::transaction(function () use ($access, $student, $target, $clean, $guardianId, $checked): void {
            RoundLock::assertAccessible($student->transition_round_id, 'report');
            $open = ParentReportItem::query()->where('transition_student_id', $student->id)->where('target', $target)
                ->whereIn('field', array_keys($clean))->where('status', ParentReportItem::OPEN)
                ->where('parent_access_id', $access->id)->get();
            $withdrawn = $open->pluck('field')->filter(fn (string $field): bool => DetailFields::display($target, $field, $clean[$field])
                === DetailFields::display($target, $field, DetailFields::current($target, $field, $student, $access->guardian)))->all();
            $open->each->delete();
            foreach ($clean as $field => $value) {
                // zurück auf die geltende Angabe: Die offene Meldung entfällt, es gibt nichts zu prüfen
                if (! in_array($field, $withdrawn, true)) {
                    $this->create($student, $access, $target, $field, $value, $guardianId);
                }
            }
            // ohne Brief bestätigt die Schule die Angaben, nicht die Meldung allein (#1046)
            if (! $checked || PendingSubmissions::needed($access)) {
                return;
            }
            // wer korrigiert, hat den Bereich geprüft
            self::markAreas($access, array_values(array_unique(array_filter(array_map(fn (string $f): ?string => DetailFields::area($target, $f), array_keys($clean))))));
        });
        try {
            $write();
        } catch (UniqueConstraintViolationException) {
            // gleichzeitige Meldung derselben Person (Doppelklick): ausserhalb der abgebrochenen Transaktion noch einmal;
            // die neuere Meldung ersetzt die andere
            $write();
        }
        self::log('parent_report.reported', $access, ['target' => $target, 'fields' => array_keys($clean)]);
    }

    /**
     * Zweite erziehungsberechtigte Person melden: nur, wenn keine erfasst und keine gemeldet ist. Name ist Pflicht.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    public function reportSecondGuardian(ParentAccess $access, array $values): int
    {
        self::assertOpen($access);
        $clean = $this->storeSecond($access->student, $access, $values, array_keys(self::SECOND_FIELDS), ['last_name', 'authority']);
        self::log('parent_report.reported', $access, ['target' => self::SECOND_GUARDIAN, 'fields' => $clean]);

        return count($clean);
    }

    /**
     * Angaben, die eine eingeladene Person mit Link und Code selbst eingetragen hat (#846, Auflage 2219): Meldung ohne Zugang.
     *
     * @param  array<string, string>  $values
     *
     * @throws ValidationException
     */
    public function reportInvited(TransitionStudent $student, array $values): void
    {
        $this->storeSecond($student, null, $values, ['email', ...array_keys(self::INVITED_FIELDS)], ['last_name', 'first_name', 'authority', 'relationship_type', 'email']);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $fields
     * @param  list<string>  $required
     * @return list<string> gemeldete Felder
     *
     * @throws ValidationException
     */
    private function storeSecond(TransitionStudent $student, ?ParentAccess $access, array $values, array $fields, array $required): array
    {
        $taken = fn (): ValidationException => ValidationException::withMessages(['second' => 'Eine zweite erziehungsberechtigte Person ist bereits erfasst oder gemeldet.']);
        if (! self::canReportSecond($student)) {
            throw $taken();
        }
        $clean = [];
        $errors = [];
        foreach ($fields as $field) {
            $raw = $values[$field] ?? null;
            $raw = is_string($raw) ? trim($raw) : null;
            if (in_array($field, $required, true) || ($raw !== null && $raw !== '')) {
                try {
                    $clean[$field] = self::validated(self::GUARDIAN, $field, (string) $raw);
                } catch (ValidationException $e) {
                    $errors[$field] = $e->validator->errors()->first('value');
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        try {
            DB::transaction(function () use ($access, $student, $clean, $taken): void {
                RoundLock::assertAccessible($student->transition_round_id, 'last_name');
                // erneut in der Transaktion: inzwischen erfasst oder von der anderen Person gemeldet?
                if (! self::canReportSecond($student)) {
                    throw $taken();
                }
                foreach ($clean as $field => $value) {
                    $this->create($student, $access, self::SECOND_GUARDIAN, $field, $value, null);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // gleichzeitig gemeldet (Teil-UNIQUE je Kind und Feld): die erste Meldung gilt
            throw $taken();
        }

        return array_keys($clean);
    }

    /** Darf eine zweite Person gemeldet werden (keine zweite erfasst, keine Meldung offen)? */
    public static function canReportSecond(TransitionStudent $student): bool
    {
        return TransitionGuardian::query()->where('transition_student_id', $student->id)->count() < TransitionGuardian::MAX
            && ! ParentReportItem::query()->where('transition_student_id', $student->id)
                ->where('target', self::SECOND_GUARDIAN)->where('status', ParentReportItem::OPEN)->exists();
    }

    /**
     * Meldung übernehmen: ändert die Personalien, leert den Wert (Auflage 741).
     *
     * @throws ValidationException
     */
    public function accept(ParentReportItem $item, ?User $user): void
    {
        self::assertSingle($item);
        DB::transaction(fn () => $this->acceptLocked($item, $user, now()));
        SecurityLog::record('parent_report.accepted', Organization::id(), self::ids($item));
    }

    /**
     * Meldung ablehnen: Personalien unverändert, Wert geleert.
     *
     * @throws ValidationException
     */
    public function reject(ParentReportItem $item, ?User $user): void
    {
        self::assertSingle($item);
        DB::transaction(fn () => $this->rejectLocked($item, $user, now()));
        SecurityLog::record('parent_report.rejected', Organization::id(), self::ids($item));
    }

    /**
     * Alle offenen Meldungen eines Kindes übernehmen (Name der zweiten Person zuerst); Anzahl.
     *
     * @param  list<string>  $shown  IDs der angezeigten Meldungen (Auflage 1783)
     *
     * @throws ValidationException
     */
    public function acceptAll(TransitionStudent $student, array $shown, ?User $user): int
    {
        return $this->acceptTogether(self::asShown(self::open($student), $shown), $user);
    }

    /**
     * Gemeldete zweite Person als Ganzes entscheiden (#658): alle offenen Felder übernehmen oder keines.
     *
     * @param  list<string>  $shown  IDs der angezeigten Meldungen (Auflage 1783)
     *
     * @throws ValidationException
     */
    public function decideSecondGuardian(TransitionStudent $student, bool $accept, array $shown, ?User $user): void
    {
        $items = self::asShown(self::open($student)->where('target', self::SECOND_GUARDIAN)->values(), $shown);
        if ($accept) {
            $this->acceptTogether($items, $user);

            return;
        }
        $at = now();
        DB::transaction(function () use ($items, $user, $at): void {
            foreach ($items as $item) {
                $this->rejectLocked($item, $user, $at);
            }
        });
        foreach ($items as $item) {
            SecurityLog::record('parent_report.rejected', Organization::id(), self::ids($item));
        }
    }

    /**
     * Nur entscheiden, was die Person vor sich hatte: Weichen die offenen Meldungen von den angezeigten ab (inzwischen
     * entschieden, ersetzt oder ergänzt), wird nichts entschieden.
     *
     * @param  Collection<int, ParentReportItem>  $items
     * @param  list<string>  $shown
     * @return Collection<int, ParentReportItem>
     *
     * @throws ValidationException
     */
    private static function asShown(Collection $items, array $shown): Collection
    {
        if ($items->isEmpty() || $items->pluck('id')->sort()->values()->all() !== collect($shown)->unique()->sort()->values()->all()) {
            throw ValidationException::withMessages(['report' => 'Die Meldungen haben sich inzwischen geändert. Bitte den aktuellen Stand nochmals prüfen.']);
        }

        return $items;
    }

    /** Angaben zur zweiten Person nur als Ganzes, sonst liesse sich der Rest ohne Namen nicht mehr übernehmen (#658). */
    private static function assertSingle(ParentReportItem $item): void
    {
        if ($item->target === self::SECOND_GUARDIAN) {
            throw ValidationException::withMessages(['report' => 'Eine zweite Person wird mit allen Angaben zusammen entschieden.']);
        }
    }

    /**
     * Anzahl offener Meldungen einer Einschulung, wie im Posteingang gezählt: die Felder einer gemeldeten zweiten Person
     * sind zusammen eine Meldung.
     */
    public static function openCount(TransitionRound $round, ?User $user = null): int
    {
        $open = fn () => ParentReportItem::query()->where('transition_round_id', $round->id)->where('status', ParentReportItem::OPEN);

        return $open()->where('target', '<>', self::SECOND_GUARDIAN)->count()
            + $open()->where('target', self::SECOND_GUARDIAN)->distinct()->count('transition_student_id')
            + PendingSubmissions::openCount($round, $user);
    }

    /**
     * @param  Collection<int, ParentReportItem>  $items
     *
     * @throws ValidationException
     */
    private function acceptTogether(Collection $items, ?User $user): int
    {
        $items = $items->sortBy(fn (ParentReportItem $i): int => $i->target === self::SECOND_GUARDIAN && $i->field === 'last_name' ? 0 : 1)->values();
        $at = now();
        DB::transaction(function () use ($items, $user, $at): void {
            foreach ($items as $item) {
                $this->acceptLocked($item, $user, $at);
            }
        });
        // Protokoll erst nach dem Commit (alles oder nichts)
        foreach ($items as $item) {
            SecurityLog::record('parent_report.accepted', Organization::id(), self::ids($item));
        }

        return $items->count();
    }

    /**
     * Übernehmen innerhalb einer Transaktion des Aufrufers: Zeile sperren, Personalien ändern, Wert leeren.
     *
     * @throws ValidationException
     */
    private function acceptLocked(ParentReportItem $item, ?User $user, Carbon $at): void
    {
        $fresh = self::lockOpen($item);
        self::assertRight($fresh, $user);
        $this->apply($fresh, $user);
        FormReviewService::outdated($fresh->transition_student_id);
        $this->decide($fresh, ParentReportItem::ACCEPTED, $user, $at);
        $item->setRawAttributes($fresh->getAttributes(), true);
    }

    /**
     * Ablehnen innerhalb einer Transaktion des Aufrufers: Zeile sperren, Wert leeren.
     *
     * @throws ValidationException
     */
    private function rejectLocked(ParentReportItem $item, ?User $user, Carbon $at): void
    {
        $fresh = self::lockOpen($item);
        $this->decide($fresh, ParentReportItem::REJECTED, $user, $at);
        $item->setRawAttributes($fresh->getAttributes(), true);
    }

    /**
     * AHV-Nummer, Nationalität und Sprachen übernimmt nur, wer sie auch sonst bearbeiten darf (RS7, RS11, Auflage 2215).
     *
     * @throws ValidationException
     */
    private static function assertRight(ParentReportItem $item, ?User $user): void
    {
        $rights = DetailFields::rights($item->target, $item->field);
        if ($rights !== null && ! ($user instanceof User && AccountRights::grantedFor($user, $rights[1], [$item->transition_student_id]))) {
            throw ValidationException::withMessages(['report' => self::NO_RIGHT]);
        }
    }

    /** @throws ValidationException */
    private static function lockOpen(ParentReportItem $item): ParentReportItem
    {
        /** @var ParentReportItem|null $fresh */
        $fresh = ParentReportItem::query()->whereKey($item->id)->lockForUpdate()->first();
        if ($fresh === null || $fresh->status !== ParentReportItem::OPEN) {
            throw ValidationException::withMessages(['report' => 'Diese Meldung ist bereits entschieden.']);
        }

        return $fresh;
    }

    /** @return Collection<int, ParentReportItem> */
    public static function open(TransitionStudent $student): Collection
    {
        return ParentReportItem::query()->where('transition_student_id', $student->id)
            ->where('status', ParentReportItem::OPEN)->orderBy('created_at')->get()->toBase();
    }

    /**
     * Stand für die KLP (O8): nur «Korrektur offen» und «bestätigt am», kein Inhalt.
     *
     * @return array{open: bool, confirmed_on: string|null}
     */
    public static function teacherStatus(TransitionStudent $student): array
    {
        return self::teacherStatuses([$student->id])[$student->id];
    }

    /**
     * Stand für die KLP für mehrere Kinder in zwei Abfragen (Seite «Eltern», keine Abfrage je Kind).
     *
     * @param  list<string>  $studentIds
     * @return array<string, array{open: bool, confirmed_on: string|null}>
     */
    public static function teacherStatuses(array $studentIds): array
    {
        $confirmed = ParentAccess::query()->whereIn('transition_student_id', $studentIds)->whereNotNull('personal_data_confirmed_at')
            ->groupBy('transition_student_id')->selectRaw('transition_student_id, max(personal_data_confirmed_at) as confirmed')
            ->toBase()->pluck('confirmed', 'transition_student_id');
        $open = ParentReportItem::query()->whereIn('transition_student_id', $studentIds)->where('status', ParentReportItem::OPEN)
            ->distinct()->pluck('transition_student_id')->flip();
        $out = [];
        foreach ($studentIds as $id) {
            $at = $confirmed->get($id);
            $out[$id] = [
                'open' => $open->has($id),
                'confirmed_on' => $at !== null ? Carbon::parse((string) $at)->setTimezone('Europe/Zurich')->toDateString() : null,
            ];
        }

        return $out;
    }

    /**
     * Eigene Meldungen für die Eltern: Feld, Stand, bei offenen der gemeldete Wert (ihr eigener), die AHV-Nummer nie. Nur zu Feldern,
     * welche die Person sieht (Auflagen 751, 1247).
     *
     * @return list<array{id: string, target: string, field: string, label: string, status: string, value: string|null, decided_at: string|null}>
     */
    public static function forParent(ParentAccess $access, DetailRights $rights): array
    {
        // nur informationsberechtigt: keine Meldungen, auch keine früheren (#943, Auflage 2237)
        if ($rights->readOnly) {
            return [];
        }

        return array_values(ParentReportItem::query()->where('parent_access_id', $access->id)->orderBy('created_at')->get()
            ->filter(fn (ParentReportItem $item): bool => $rights->shows($item->target, $item->field)
                || ($item->target === self::SECOND_GUARDIAN || $item->field === DetailFields::SOCIAL_SECURITY_NUMBER))
            ->map(fn (ParentReportItem $item): array => [
                'id' => $item->id,
                'target' => $item->target,
                'field' => $item->field,
                'label' => self::fields($item->target)[$item->field] ?? $item->field,
                'status' => $item->status,
                'value' => $item->status === ParentReportItem::OPEN && $item->field !== DetailFields::SOCIAL_SECURITY_NUMBER
                    ? self::display($item, $item->new_value) : null,
                'decided_at' => $item->decided_at?->toIso8601String(),
            ])->values()->all());
    }

    /** Wert zur Anzeige (Beziehung und Kürzel als Text, Datum Schweizer Schreibweise). */
    public static function display(ParentReportItem $item, ?string $value): ?string
    {
        return DetailFields::display(self::fieldTarget($item), $item->field, $value);
    }

    /** Aktueller Wert der Personalien zu einer Meldung (Verwaltung). */
    public static function currentValue(ParentReportItem $item): ?string
    {
        return self::display($item, DetailFields::current(self::fieldTarget($item), $item->field, $item->student, $item->guardian));
    }

    /** Die Felder der zweiten Person sind jene einer erziehungsberechtigten Person. */
    private static function fieldTarget(ParentReportItem $item): string
    {
        return $item->target === self::STUDENT ? self::STUDENT : self::GUARDIAN;
    }

    /** Meldungen eines Kindes löschen («nicht eintretend»); Anzahl. */
    public static function forgetStudent(TransitionStudent $student): int
    {
        $count = 0;
        foreach (ParentReportItem::query()->where('transition_student_id', $student->id)->get() as $item) {
            $item->delete();
            $count++;
        }

        return $count;
    }

    /** Meldungen einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        $count = 0;
        foreach (ParentReportItem::query()->where('transition_round_id', $round->id)->get() as $item) {
            $item->delete();
            $count++;
        }

        return $count;
    }

    /** Entschiedene Meldungen nach der Frist löschen (alle Organisationen der Instanz bzw. der aktuellen); Anzahl. */
    public static function prune(?Carbon $now = null): int
    {
        $limit = ($now ?? now())->copy()->subDays(self::RETENTION_DAYS);

        return DB::transaction(function () use ($limit): int {
            $old = ParentReportItem::query()->where('status', '<>', ParentReportItem::OPEN)->where('decided_at', '<', $limit);
            $waiting = (clone $old)->whereIn('transition_student_id', RestrictionHold::tracked(RestrictionHold::STUDENTS))->get(['id', 'transition_student_id', 'decided_at'])
                ->filter(fn (ParentReportItem $i): bool => RestrictionHold::pending(RestrictionHold::STUDENTS, $i->transition_student_id, $limit->copy()->addDays(self::RETENTION_DAYS), $i->decided_at?->copy()->addDays(self::RETENTION_DAYS)));
            $deleted = $old->whereNotIn('id', $waiting->modelKeys())->delete();
            if ($deleted > 0) {
                // am Modell vorbei gelöscht: Sammeleintrag in der Historie (nur Anzahl, Werte sind schon geleert)
                DataChanges::write('parent_report_items', Organization::id(), 'deleted', ['pruned' => $deleted], Organization::id());
            }

            return $deleted;
        });
    }

    private function create(TransitionStudent $student, ?ParentAccess $access, string $target, string $field, string $value, ?string $guardianId): ParentReportItem
    {
        $item = new ParentReportItem;
        $item->forceFill([
            'transition_round_id' => $student->transition_round_id,
            'transition_student_id' => $student->id,
            'transition_guardian_id' => $guardianId,
            'parent_access_id' => $access?->id,
            'target' => $target,
            'field' => $field,
            'new_value' => $value,
            'without_letter' => $access !== null && PendingSubmissions::needed($access),
            'status' => ParentReportItem::OPEN,
        ])->save();

        return $item;
    }

    /** @throws ValidationException */
    private function apply(ParentReportItem $item, ?User $user): void
    {
        $value = (string) $item->new_value;
        if ($item->target === self::STUDENT) {
            $student = TransitionStudent::query()->whereKey($item->transition_student_id)->lockForUpdate()->firstOrFail();
            if ($item->field === DetailFields::SOCIAL_SECURITY_NUMBER) {
                if (! SocialSecurityNumbers::enabled()) {
                    throw ValidationException::withMessages(['report' => 'Die AHV-Nummer ist ausgeschaltet, bis die Schule die Verwendung bestätigt hat.']);
                }
                // gesperrt: nicht überschreiben, für die Eltern gilt der Nachtrag als erledigt (#1081, Auflage 2754)
                if (SocialSecurityNumbers::withheld($student)) {
                    SocialSecurityNumberNotes::supplement($student, $value, $user === null ? null : new Actor('user', $user->id));

                    return;
                }
                // Eltern tragen nur eine fehlende Nummer nach
                if ($student->social_security_number !== null) {
                    throw ValidationException::withMessages(['report' => 'Die AHV-Nummer ist inzwischen erfasst. Bitte die Meldung ablehnen.']);
                }
                SecurityLog::record('social_security_numbers.changed', $student->organization_id, ['student_id' => $student->id, 'change' => 'recorded'],
                    actor: $user === null ? null : new Actor('user', $user->id));
            }
            DetailFields::write(self::STUDENT, $item->field, $value, $student);

            return;
        }
        if ($item->target === self::GUARDIAN) {
            $guardian = TransitionGuardian::query()->whereKey($item->transition_guardian_id)->lockForUpdate()->firstOrFail();
            DetailFields::write(self::GUARDIAN, $item->field, $value, $guardian);

            return;
        }
        // zweite Person: zuerst mit dem Namen anlegen, danach die übrigen Felder auf diese Person
        if ($item->transition_guardian_id !== null) {
            $guardian = TransitionGuardian::query()->whereKey($item->transition_guardian_id)->lockForUpdate()->firstOrFail();
            DetailFields::write(self::GUARDIAN, $item->field, $value, $guardian);

            return;
        }
        if ($item->field !== 'last_name') {
            throw ValidationException::withMessages(['report' => 'Bitte zuerst den Namen der zweiten Person übernehmen.']);
        }
        $used = TransitionGuardian::query()->where('transition_student_id', $item->transition_student_id)->pluck('position')->all();
        if (count($used) >= TransitionGuardian::MAX) {
            throw ValidationException::withMessages(['report' => 'Für dieses Kind sind inzwischen zwei Personen erfasst. Bitte die Meldung prüfen und ablehnen.']);
        }
        $guardian = TransitionGuardian::query()->create([
            'transition_student_id' => $item->transition_student_id,
            'position' => in_array(1, $used, true) ? 2 : 1,
            // Beziehung erst mit ihrer eigenen Meldung; bis dahin «Erziehungsberechtigte Person»
            'relationship_type' => RelationshipType::Guardian->value,
            // bis zur Übernahme der eigenen Angabe ohne Rechte (#877)
            'authority' => $this->reportedAuthority($item),
            'last_name' => $value,
        ]);
        // die übrigen offenen Felder der Meldung gehören zu dieser Person
        ParentReportItem::query()->where('transition_student_id', $item->transition_student_id)
            ->where('target', self::SECOND_GUARDIAN)->where('status', ParentReportItem::OPEN)
            ->update(['transition_guardian_id' => $guardian->id]);
        $item->transition_guardian_id = $guardian->id;
    }

    /** Offene Meldung zu «Erziehungsberechtigt» der gleichen Person: bis sie übernommen ist, keine Rechte; ältere Meldungen ohne diese Angabe wie bisher. */
    private function reportedAuthority(ParentReportItem $item): string
    {
        $open = ParentReportItem::query()->where('transition_student_id', $item->transition_student_id)->where('target', self::SECOND_GUARDIAN)
            ->where('field', 'authority')->where('status', ParentReportItem::OPEN)->exists();

        return ($open ? GuardianAuthority::None : GuardianAuthority::Parental)->value;
    }

    private function decide(ParentReportItem $item, string $status, ?User $user, Carbon $at): void
    {
        $item->forceFill([
            'status' => $status,
            'new_value' => null,
            'decided_at' => $at,
            'decided_by_id' => $user?->id,
        ])->save();
    }

    /** @throws ValidationException */
    private static function validated(string $target, string $field, string $value): string
    {
        $value = trim($value);
        Validator::make(['value' => $value], ['value' => DetailFields::rules($target, $field)], [
            'value.required' => in_array($field, ['relationship_type', 'authority'], true) ? 'Bitte einen Eintrag wählen.' : 'Bitte einen Wert eintragen.',
            'value.max' => 'Der Wert ist zu lang.',
            'value.regex' => 'Bitte eine vollständige Telefonnummer eintragen, zum Beispiel 079 000 00 00.',
            'value.email' => 'Bitte eine gültige E-Mail-Adresse eintragen.',
            'value.date_format' => 'Bitte ein gültiges Datum eintragen.',
            'value.in' => 'Bitte einen Eintrag wählen.',
            'value.enum' => 'Bitte einen Eintrag wählen.',
            'value.before_or_equal' => 'Bitte ein gültiges Datum eintragen.',
            'value.before' => 'Bitte ein gültiges Datum eintragen.',
            'value.after' => 'Bitte ein gültiges Datum eintragen.',
        ])->validate();

        return $value;
    }

    /** @throws ValidationException */
    public static function assertOpen(ParentAccess $access): void
    {
        if (! ParentAccessService::studentOpen($access->student)) {
            throw ValidationException::withMessages(['report' => 'Für dieses Kind sind keine Meldungen mehr möglich.']);
        }
    }

    /** @return array<string, mixed> */
    private static function ids(ParentReportItem $item): array
    {
        return [
            'report_item_id' => $item->id,
            'student_id' => $item->transition_student_id,
            'target' => $item->target,
            'field' => $item->field,
        ];
    }

    /** @param array<string, mixed> $extra */
    private static function log(string $event, ParentAccess $access, array $extra): void
    {
        SecurityLog::record($event, Organization::id(), [
            'parent_access_id' => $access->id,
            'student_id' => $access->transition_student_id,
        ] + $extra, null, ParentAccessService::actor($access));
    }
}
