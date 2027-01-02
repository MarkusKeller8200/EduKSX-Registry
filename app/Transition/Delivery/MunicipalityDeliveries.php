<?php

namespace App\Transition\Delivery;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\HouseSight;
use App\Jobs\SendTransitionMail;
use App\Mail\DeliveryInvitationMail;
use App\Mail\DeliveryReceivedMail;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Support\RegistrySettings;
use App\Transition\Deadline;
use App\Transition\Manual\ManualEntry;
use App\Transition\MunicipalityCounts;
use App\Transition\RoundStatus;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lieferung der Listen durch die Primarschulgemeinden (#111, Schritte 2 und 3 des Assistenten #110):
 * - Sek lädt je Einschulung und Gemeinde eine Person ein (neues Konto primary_office oder bestehendes Konto derselben
 *   Gemeinde), mit Frist; Erinnern höchstens einmal je Tag und nur an die eingeladene Person (Auflage 254);
 * - nach dem Übernehmen eines Imports der Primar-Verwaltung: «geliefert» und Mitteilung ohne Namen an die Sek.
 * Alle Mails über Warteschlange und Versandprotokoll (email_dispatches), Sicherheitsereignisse nur mit IDs (Auflage 255).
 */
final class MunicipalityDeliveries
{
    public function __construct(private readonly AccountAdministration $accounts) {}

    /** `$subject`/`$text`: bearbeiteter Einladungstext mit Platzhaltern (#157); null = fester Text wie bisher. */
    public function invite(User $actor, TransitionRound $round, SendingMunicipality $municipality, string $name, string $email, Carbon $dueOn, ?string $subject = null, ?string $text = null): MunicipalityDelivery
    {
        $this->denyClosed($round);
        if ($dueOn->copy()->endOfDay()->isPast()) {
            $this->deny('due_on', 'Die Frist liegt in der Vergangenheit.');
        }
        $this->denyAfterCutoff($round);
        $this->denyUnopened($round);

        try {
            return $this->createInvitation($actor, $round, $municipality, $name, $email, $dueOn, $subject, $text);
        } catch (UniqueConstraintViolationException) {
            // gleichzeitige Einladung (z. B. Doppelklick)
            $this->deny('delivery', 'Die Einladung wurde gerade schon gesendet. Bitte die Seite neu laden.');
        }
    }

    private function createInvitation(User $actor, TransitionRound $round, SendingMunicipality $municipality, string $name, string $email, Carbon $dueOn, ?string $subject, ?string $text): MunicipalityDelivery
    {
        return DB::transaction(function () use ($actor, $round, $municipality, $name, $email, $dueOn, $subject, $text): MunicipalityDelivery {
            $round = $this->lockedRound($round->id);
            $this->denyBeyondReopening($round, $dueOn);
            [$user, $created, $replaced] = $this->accounts->primaryOffice($actor, $municipality, $name, $email);
            // UT8 (#510): In EduKSX-Ident bleibt der Übertritt abgeschlossen
            if ($round->isReopened() && AccountRights::managedInIdent($user)) {
                $this->deny('email', 'Dieses Konto hat seine Rollen aus EduKSX-Ident. Nach dem Wiederöffnen erhält es keinen Zugang mehr.');
            }
            $delivery = MunicipalityDelivery::query()->where('transition_round_id', $round->id)
                ->where('sending_municipality_id', $municipality->id)->lockForUpdate()->first()
                ?? new MunicipalityDelivery(['transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id]);
            $this->renew($delivery);
            $delivery->forceFill([
                'due_on' => $dueOn->toDateString(),
                'invited_at' => now(),
                'invited_by_id' => $actor->id,
                'invited_user_id' => $user->id,
                'last_reminded_at' => null,
            ])->save();

            // ohne erste Anmeldung (z. B. Link abgelaufen): wieder mit Link zum Setzen des Passworts
            $withLink = $created || $user->last_login_on === null;
            $this->denyUnconfirmed($user);
            AccountAdministration::replaceInitialPassword($user);
            $mail = $withLink
                ? AccountAdministration::invitationMail($user, $round->name, $dueOn->format('d.m.Y'), $subject, $text)
                : new DeliveryInvitationMail($user->name, $municipality->name, $round->name, $dueOn->format('d.m.Y'), route('primar.index'), customSubject: $subject, customText: $text);
            $this->send($round, 'delivery_invitation', $user->email, $mail);
            AccountLog::record('delivery.invited', $round->organization_id, [
                'delivery_id' => $delivery->id, 'round_id' => $round->id, 'municipality_id' => $municipality->id,
                'user_id' => $user->id, 'account_created' => $created, 'password_link' => $withLink, 'custom_text' => $text !== null,
            ], actor: new Actor('user', $actor->id));
            if ($replaced !== null) {
                $this->accounts->eraseReplaced($actor, $replaced);   // zuletzt
            }

            return $delivery;
        });
    }

    /** Adresse geändert und noch nicht bestätigt (#593): keine andere Mail dorthin (Auflage 1647). */
    private function denyUnconfirmed(User $user): void
    {
        if ($user->isUnconfirmed() && $user->last_login_on !== null) {
            $this->deny('delivery', 'Die Person hat ihre geänderte E-Mail-Adresse noch nicht bestätigt. Bitte zuerst die Bestätigung erneut senden.');
        }
    }

    public function remind(User $actor, MunicipalityDelivery $delivery): void
    {
        $round = $delivery->round;
        $this->denyClosed($round);
        $this->denyUnopened($round);
        if ($delivery->delivered_at !== null) {
            $this->deny('delivery', 'Die Liste ist schon geliefert.');
        }
        $this->denyEnded($delivery);
        $user = $delivery->invitedUser;
        if (! $user instanceof User || ! $user->isActive() || $user->sending_municipality_id !== $delivery->sending_municipality_id) {
            $this->deny('delivery', 'Die eingeladene Person hat kein aktives Konto mehr. Bitte erneut einladen.');
        }
        if ($delivery->last_reminded_at !== null && $delivery->last_reminded_at->isToday()) {
            $this->deny('delivery', 'Heute wurde schon erinnert.');
        }
        $this->sendReminder($delivery, $user, new Actor('user', $actor->id));
    }

    /**
     * Automatische Erinnerung (Schlusstest): so viele Tage vor der Frist wie bei den Klassenlehrpersonen, wenn die Liste noch
     * fehlt; höchstens einmal je Fenster, auch nach einer Erinnerung von Hand. Gibt die Anzahl zurück.
     */
    public function remindDue(TransitionRound $round, ?Carbon $now = null): int
    {
        $now ??= now();
        if (! $round->isAccessible() || $round->reminder_days_before === null) {
            return 0;
        }
        $sent = 0;
        $deliveries = MunicipalityDelivery::query()->where('transition_round_id', $round->id)->whereNull('delivered_at')->whereNull('completed_at')->whereNull('ended_at')
            ->with(['municipality', 'invitedUser'])->get();
        foreach ($deliveries as $delivery) {
            $delivery->setRelation('round', $round);
            $user = $delivery->invitedUser;
            $start = $delivery->due_on->copy()->subDays($round->reminder_days_before)->startOfDay();
            if ($now->lessThan($start) || Deadline::passed($delivery->due_on, $now) || ($delivery->last_reminded_at !== null && $delivery->last_reminded_at->greaterThanOrEqualTo($start))
                // eben erst eingeladen: keine zweite Mail am selben Tag
                || $delivery->invited_at->isSameDay($now)
                || ! $user instanceof User || ! $user->isActive() || $user->sending_municipality_id !== $delivery->sending_municipality_id
                // nie angemeldet: Ein neuer Passwort-Link geht nur von Hand mit frischem zweitem Faktor (#590)
                || $user->isUnconfirmed() || $user->last_login_on === null) {
                continue;
            }
            $this->sendReminder($delivery, $user, Actor::system());
            $sent++;
        }

        return $sent;
    }

    private function sendReminder(MunicipalityDelivery $delivery, User $user, Actor $actor): void
    {
        $round = $delivery->round;
        DB::transaction(function () use ($actor, $delivery, $round, $user): void {
            $delivery->forceFill(['last_reminded_at' => now()])->save();
            $this->denyUnconfirmed($user);
            AccountAdministration::replaceInitialPassword($user);
            $this->send($round, 'delivery_reminder', $user->email, $user->last_login_on === null
                ? AccountAdministration::invitationMail($user, $round->name, $delivery->due_on->format('d.m.Y'))
                : new DeliveryInvitationMail($user->name, $delivery->municipality->name, $round->name, $delivery->due_on->format('d.m.Y'), route('primar.index'), reminder: true));
            AccountLog::record('delivery.reminded', $round->organization_id, [
                'delivery_id' => $delivery->id, 'user_id' => $user->id, 'password_link' => $user->last_login_on === null,
            ], actor: $actor);
        });
    }

    public function changeDue(User $actor, MunicipalityDelivery $delivery, Carbon $dueOn): void
    {
        $this->denyClosed($delivery->round);
        $this->denyEnded($delivery);
        if ($dueOn->copy()->endOfDay()->isPast()) {
            $this->deny('due_on', 'Die Frist liegt in der Vergangenheit.');
        }
        $this->denyAfterCutoff($delivery->round);
        DB::transaction(function () use ($actor, $delivery, $dueOn): void {
            $this->denyBeyondReopening($this->lockedRound($delivery->transition_round_id), $dueOn);
            $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $this->denyEnded($locked);
            $reopened = $this->renew($locked);
            $locked->forceFill(['due_on' => $dueOn->toDateString()])->save();
            SecurityLog::record('delivery.due_changed', $locked->organization_id, ['delivery_id' => $locked->id, 'reopened' => $reopened], actor: new Actor('user', $actor->id));
        });
    }

    /**
     * Neue Frist nach Ablauf der alten: Eine selbsttätig geschlossene Lieferung ist wieder offen, frühere Angaben bleiben für die
     * Primarverwaltung unsichtbar (Auflage 1433). Einen Abschluss durch eine Person hebt die neue Frist nicht auf. Eine mit der Einschulung
     * beendete Freigabe beginnt mit der neuen Einladung von vorn (#510).
     */
    private function renew(MunicipalityDelivery $delivery): bool
    {
        $ended = $delivery->ended_at !== null;
        if (! $delivery->exists || (! $ended && ! $delivery->isExpired())) {
            return false;
        }
        DeliveryFields::forget($delivery);
        DeliveredState::forget($delivery);
        if (! $ended && $delivery->completed_at !== null && ! $delivery->completed_automatically) {
            return false;
        }
        $delivery->forceFill(['completed_at' => null, 'completed_automatically' => false, 'ended_at' => null] + ($ended ? ['completed_by_id' => null] : []));

        return true;
    }

    /** Vorgabe der Frist: «Datenlieferung Primar bis» im Terminplan; sonst drei Wochen vor der Abgabefrist der Formulare, frühestens in zwei Wochen. */
    public static function defaultDue(TransitionRound $round): Carbon
    {
        $min = now()->addDays(14)->startOfDay();
        $due = $round->submission_due_on->copy()->subDays(21)->startOfDay();

        $due = $due->greaterThan($min) ? $due : $min;
        // Der Terminplan geht vor, solange sein Termin nicht vorbei ist (Schlusstest)
        $planned = $round->data_delivery_due_on?->copy()->startOfDay();
        if ($planned !== null && ! $planned->isBefore(today())) {
            $due = $planned;
        }
        // nach dem Wiederöffnen höchstens bis zum selbsttätigen Schliessen (UT8, Auflage 1523)
        $last = Carbon::parse($round->lastAccessOn()->toDateString());

        return $round->isReopened() && $last->lessThan($due) ? $last : $due;
    }

    /** Lieferauftrag der Gemeinde der Person für diese Einschulung, wenn sie ihn bearbeiten darf; sonst null (Auflage 250). */
    public static function openFor(User $user, TransitionRound $round): ?MunicipalityDelivery
    {
        $municipality = self::municipalityOf($user);
        if ($municipality === null) {
            return null;
        }
        $delivery = MunicipalityDelivery::query()->where('transition_round_id', $round->id)
            ->where('sending_municipality_id', $municipality->id)->first();

        return $delivery?->grants($user) === true ? $delivery : null;
    }

    /**
     * Alle Lieferaufträge, die diese Person bearbeiten darf, nächste Frist zuerst.
     *
     * @return Collection<int, MunicipalityDelivery>
     */
    public static function grantedTo(User $user): Collection
    {
        $municipality = self::municipalityOf($user);

        return $municipality === null ? new Collection : MunicipalityDelivery::query()
            ->where('sending_municipality_id', $municipality->id)->whereNull('ended_at')
            ->whereHas('round', fn ($q) => $q->accessible())->with('round')->orderBy('due_on')->get()
            ->filter(fn (MunicipalityDelivery $delivery): bool => $delivery->grants($user))->values();
    }

    /** Beim Abschluss der Einschulung, in deren Transaktion: Alle Freigaben enden und leben beim Wiederöffnen nicht auf (UT8, #510). */
    public static function endRound(TransitionRound $round): int
    {
        $deliveries = MunicipalityDelivery::query()->where('transition_round_id', $round->id)->whereNull('ended_at')->lockForUpdate()->get();
        $deliveries->each(function (MunicipalityDelivery $delivery): void {
            $delivery->forceFill(['ended_at' => now()])->save();
            DeliveredState::forget($delivery);
        });

        return $deliveries->count();
    }

    /** Aktive, nicht archivierte Gemeinde eines aktiven Kontos der Primar-Verwaltung derselben Organisation. */
    public static function municipalityOf(User $user): ?SendingMunicipality
    {
        if (! $user->isPrimaryOffice() || ! $user->isActive() || $user->sending_municipality_id === null) {
            return null;
        }
        $municipality = SendingMunicipality::query()->whereKey($user->sending_municipality_id)->first();
        if (! $municipality instanceof SendingMunicipality || $municipality->archived_at !== null
            || $municipality->organization_id !== $user->organization_id) {
            return null;
        }

        return $municipality;
    }

    /**
     * Nach dem Übernehmen eines Imports der Primar-Verwaltung: Stand «geliefert», Mitteilung an die Sek (ohne Namen).
     * Ein neuer Import setzt einen Abschluss zurück (#159 Teil B, Entscheid 3).
     *
     * Ohne Import (`$run` null, Erfassung von Hand #180, Auflage 512): nur die erste Erfassung setzt «geliefert» – unter
     * Sperre der Lieferungszeile, damit die Mitteilung höchstens einmal geht. Ist die Lieferung schon geliefert, ändert
     * sich nichts (auch kein Zurücksetzen eines Abschlusses).
     */
    public function delivered(MunicipalityDelivery $delivery, ?ImportRun $run, User $user): void
    {
        // gesperrt neu laden: ein gleichzeitiger Abschluss darf das Zurücksetzen nicht verhindern (Entscheid 3)
        [$delivery, $reopened, $changed] = DB::transaction(function () use ($delivery, $run, $user): array {
            $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($run === null) {
                if ($locked->delivered_at !== null) {
                    return [$locked, false, false];
                }
                $locked->forceFill(['delivered_at' => now(), 'delivered_by_id' => $user->id])->save();

                return [$locked, false, true];
            }
            $reopened = $locked->completed_at !== null;
            $locked->forceFill([
                'delivered_at' => now(), 'delivered_by_id' => $user->id, 'import_run_id' => $run->id,
                'completed_at' => null, 'completed_by_id' => null, 'completed_automatically' => false,
            ])->save();

            return [$locked, $reopened, true];
        });
        if (! $changed) {
            return;
        }
        $round = $delivery->round;
        $counts = MunicipalityCounts::forRound($round, HouseSight::everyone());
        $office = RegistrySettings::officeEmail();
        if ($office !== '') {
            $this->send($round, 'delivery_received', $office, new DeliveryReceivedMail(
                $delivery->municipality->name,
                $round->name,
                now()->format('d.m.Y'),
                $counts['classes'][$delivery->sending_municipality_id] ?? 0,
                $counts['students'][$delivery->sending_municipality_id] ?? 0,
                route('verwaltung.runden.pruefliste', $round),
            ));
        }
        SecurityLog::record('delivery.delivered', $round->organization_id, [
            'delivery_id' => $delivery->id, 'import_run_id' => $run?->id, 'manual' => $run === null, 'reopened' => $reopened,
            'students' => $counts['students'][$delivery->sending_municipality_id] ?? 0,
        ], actor: new Actor('user', $user->id));
    }

    /**
     * Import der Verwaltung Sek für eine Gemeinde: ein Abschluss der Lieferung gilt nicht mehr (Entscheid 3). Der Stand
     * «geliefert» bleibt. Nach Ablauf der Frist bleibt sie geschlossen; sonst lässt sich nachtragen, frühere Angaben bleiben
     * unsichtbar (RS9, Auflage 1421).
     */
    public static function reopenAfterImport(ImportRun $run, User $user): void
    {
        DB::transaction(function () use ($run, $user): void {
            $delivery = MunicipalityDelivery::query()->where('transition_round_id', $run->transition_round_id)
                ->where('sending_municipality_id', $run->sending_municipality_id)->whereNotNull('completed_at')->whereNull('ended_at')
                ->lockForUpdate()->first();
            if ($delivery instanceof MunicipalityDelivery && ! $delivery->isExpired()) {
                $delivery->forceFill(['completed_at' => null, 'completed_by_id' => null])->save();
                DeliveredState::forget($delivery);
                SecurityLog::record('delivery.reopened', $delivery->organization_id, [
                    'delivery_id' => $delivery->id, 'import_run_id' => $run->id,
                ], actor: new Actor('user', $user->id));
            }
        });
    }

    /**
     * Eintretende Kinder der Lieferung mit BISTA-Lücken; «nicht eintretend» zählt nicht (#159 Teil B, Entscheid 2).
     */
    public static function bistaIncomplete(MunicipalityDelivery $delivery): int
    {
        return SocialSecurityNumbers::incomplete(TransitionStudent::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id)->entering())->count();
    }

    /**
     * «Lieferung abschliessen» (#159 Teil B): nur nach dem Hochladen, in offener Einschulung und solange kein
     * eintretendes Kind BISTA-Lücken hat. Kinder ohne Klasse sperren den Abschluss nicht (die Klassen prüft die Sek,
     * Entscheid 5). Sicherheitsereignis nur mit IDs und Anzahl.
     */
    public function complete(User $user, MunicipalityDelivery $delivery): void
    {
        $this->denyClosed($delivery->round);
        if ($delivery->delivered_at === null) {
            $this->deny('delivery', 'Bitte zuerst die Liste hochladen.');
        }
        DB::transaction(function () use ($user, $delivery): void {
            $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if (! $locked->grants($user)) {
                abort(404);
            }
            if ($locked->completed_at !== null) {
                return;
            }
            if ($locked->isExpired()) {
                $this->deny('delivery', ManualEntry::EXPIRED);
            }
            $missing = self::bistaIncomplete($locked);
            if ($missing > 0) {
                $this->deny('delivery', sprintf(
                    'Bei %d %s fehlen noch Angaben für die Bildungsstatistik (BISTA). Bitte zuerst nachtragen.',
                    $missing, $missing === 1 ? 'Kind' : 'Lernenden',
                ));
            }
            $this->close($locked, $user);
        });
    }

    /**
     * Gelieferte, nie abgeschlossene Lieferungen nach Ablauf der Frist schliessen, auch mit BISTA-Lücken (RS9, Auflage 1421).
     * Gesperrt sind sie schon ab der Frist (isClosed()); der Lauf löscht die Vermerke und hält den Stand fest.
     */
    public function closeExpired(): int
    {
        $closed = 0;
        $open = MunicipalityDelivery::query()->whereNotNull('delivered_at')->whereNull('completed_at')->with('round')->get();
        foreach ($open->filter(fn (MunicipalityDelivery $delivery): bool => $delivery->isExpired()) as $delivery) {
            $closed += DB::transaction(function () use ($delivery): int {
                $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
                if (! $locked instanceof MunicipalityDelivery || $locked->completed_at !== null || ! $locked->isExpired()) {
                    return 0;
                }
                $this->close($locked, null);

                return 1;
            });
        }

        return $closed;
    }

    /** Abschluss mit Eintrag (wer, wann, Anzahl) und Ende der Sicht auf die erfassten Angaben. */
    private function close(MunicipalityDelivery $locked, ?User $user): void
    {
        $locked->forceFill(['completed_at' => now(), 'completed_by_id' => $user?->id, 'completed_automatically' => $user === null])->save();
        DeliveryFields::forget($locked);
        DeliveredState::forget($locked);
        SecurityLog::record('delivery.completed', $locked->organization_id, [
            'delivery_id' => $locked->id, 'round_id' => $locked->transition_round_id,
            'municipality_id' => $locked->sending_municipality_id, 'automatic' => $user === null,
            'students' => TransitionStudent::query()->where('transition_round_id', $locked->transition_round_id)
                ->where('sending_municipality_id', $locked->sending_municipality_id)->count(),
        ], actor: $user === null ? null : new Actor('user', $user->id));
    }

    private function send(TransitionRound $round, string $type, string $recipient, Mailable $mail): void
    {
        $dispatch = EmailDispatch::query()->create([
            'transition_round_id' => $round->id,
            'message_type' => $type,
            'recipient_email' => $recipient,
            'status' => 'queued',
        ]);
        SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, $mail)->afterCommit();
    }

    /** Nach dem Stichtag nimmt keine Lieferung mehr etwas an (RS9); eine neue Frist hätte keine Wirkung. */
    private function denyAfterCutoff(TransitionRound $round): void
    {
        if (now()->greaterThanOrEqualTo(RetentionDates::cutoff($round))) {
            $this->deny('due_on', 'Das Schuljahr dieser Einschulung hat begonnen. Die Schulgemeinde kann nichts mehr liefern.');
        }
    }

    /** Vor dem Eröffnen hätte die Gemeinde keinen Zugang (UT8, #510). */
    private function denyUnopened(TransitionRound $round): void
    {
        if (! $round->isAccessible()) {
            if ($round->isHeld()) {
                $this->deny('delivery', 'Nach dem Zurückspielen einer Sicherung ist die Einschulung gesperrt. Bitte zuerst den Stand bestätigen.');
            }
            $this->deny('delivery', $round->accessEnded()
                ? 'Das Schuljahr dieser Einschulung hat begonnen. Die Schulgemeinde kann nichts mehr liefern.'
                : 'Bitte zuerst die Einschulung eröffnen. Vorher hat die Schulgemeinde keinen Zugang.');
        }
    }

    /** Eine neue Freigabe reicht nie über das Schliessen hinaus (UT8, Auflage 1523). */
    private function denyBeyondReopening(TransitionRound $round, Carbon $dueOn): void
    {
        if ($round->isReopened() && $dueOn->toDateString() > $round->lastAccessOn()->toDateString()) {
            $this->deny('due_on', 'Die Einschulung ist nur bis '.$round->lastAccessOn()->format('d.m.Y').' wieder geöffnet. Bitte eine frühere Frist wählen.');
        }
    }

    /** Als Erstes in der Transaktion: Ein gleichzeitiger Abschluss wartet oder gewinnt, seine beendeten Freigaben leben nicht auf (Auflage 1522). */
    private function lockedRound(string $roundId): TransitionRound
    {
        $round = TransitionRound::query()->whereKey($roundId)->sharedLock()->firstOrFail();
        $this->denyClosed($round);
        $this->denyUnopened($round);

        return $round;
    }

    private function denyEnded(MunicipalityDelivery $delivery): void
    {
        if ($delivery->ended_at !== null) {
            $this->deny('delivery', 'Die Freigabe dieser Schulgemeinde ist mit dem Abschluss beendet. Bitte die Schulgemeinde neu einladen.');
        }
    }

    private function denyClosed(TransitionRound $round): void
    {
        if ($round->status === RoundStatus::Closed) {
            $this->deny('delivery', 'Die Einschulung ist abgeschlossen.');
        }
    }

    private function deny(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
