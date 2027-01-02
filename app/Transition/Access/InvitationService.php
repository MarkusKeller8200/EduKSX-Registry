<?php

namespace App\Transition\Access;

use App\Jobs\SendTransitionMail;
use App\Mail\InvitationMail;
use App\Mail\TeacherEmailChangedMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Assistant\MunicipalityReviewService;
use App\Transition\ClassStatus;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Einladungen der Klassenlehrpersonen (Stories C1, C3, Konzept §3): je Klasse und Lehrperson ein persönlicher Link,
 * «neu senden» macht den alten ungültig, Widerruf und Entsperren durch die Verwaltung. Sicherheitsprotokoll nur mit IDs.
 */
final class InvitationService
{
    public function issue(TransitionClass $class, TransitionTeacher $teacher): AccessLink
    {
        $round = $class->round;
        if (! $round->isAccessible()) {
            throw new InvalidArgumentException('Zugänge können erst versendet werden, wenn die Einschulung offen ist.');
        }
        if (! $class->teachers()->whereKey($teacher->id)->exists()) {
            throw new InvalidArgumentException('Die Lehrperson gehört nicht zu dieser Klasse.');
        }
        $expires = $this->roundExpiry($round);
        if ($expires->isPast()) {
            throw new InvalidArgumentException('«Zugänge gültig bis» ist vorbei. Bitte zuerst das Datum im Terminplan der Einschulung anpassen.');
        }

        $link = DB::transaction(function () use ($class, $teacher, $expires, $round): AccessLink {
            // erneut unter Sperre: Kein Link entsteht neben einem gleichzeitigen Abschluss und lebt beim Wiederöffnen auf
            if (TransitionRound::query()->whereKey($round->id)->lockForUpdate()->first()?->isAccessible() !== true) {
                throw new InvalidArgumentException('Die Einschulung ist nicht mehr offen.');
            }
            // nie Link und Zugang über EduKSX-Ident zugleich (UT9, Auflage 1514)
            if (($problem = TransitionAccesses::linkProblem($class->id, $teacher->id)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            TransitionAccesses::decidedByLink($class->id, $teacher->id);
            // alter Link wird ungültig
            AccessLink::query()->where('transition_class_id', $class->id)->where('transition_teacher_id', $teacher->id)
                ->whereNull('revoked_at')->get()->each(fn (AccessLink $old) => $old->forceFill(['revoked_at' => now()])->save());
            // Codes gehen auf Anforderung an dieselbe Adresse wie der Link (E70), erst in der laufenden Anmeldung
            ['id' => $guest, 'token' => $token] = GuestAccesses::issueTeacher($class, $expires);
            $link = AccessLink::query()->create([
                'transition_class_id' => $class->id,
                'transition_teacher_id' => $teacher->id,
                'token_hash' => GuestAccesses::hash($token),
                'guest_access_id' => $guest,
                'expires_at' => $expires,
            ]);
            $link->forceFill(['sent_at' => now()])->save();
            if ($class->status === ClassStatus::Pending) {
                $class->forceFill(['status' => ClassStatus::LinkSent])->save();
            }
            $dispatch = EmailDispatch::query()->create([
                'transition_round_id' => $round->id,
                'access_link_id' => $link->id,
                'message_type' => 'access_link',
                'recipient_email' => $teacher->email,
                'status' => 'queued',
            ]);
            SendTransitionMail::dispatch($dispatch->id, $dispatch->organization_id, (new InvitationMail(
                trim($teacher->given_name.' '.$teacher->family_name),
                $class->name,
                $class->school->name,
                url('/uebertritt').'#t='.$token,
                $round->submission_due_on->format('d.m.Y'),
                $expires->format('d.m.Y'),
            ))->signedBy($class->sending_municipality_id))->afterCommit();

            return $link;
        });
        SecurityLog::record('invitation.sent', Organization::id(), ['access_link_id' => $link->id, 'class_id' => $class->id]);

        return $link;
    }

    /**
     * Vorschau des Sammelversands (#112, Plan P1 E6, Auflage 244): je Klasse und Lehrperson eine Einladung, wenn die
     * Gemeinde gültig (nicht veraltet) quittiert ist, noch kein aktiver Link besteht und die Adresse syntaktisch gültig
     * ist (nur lokal geprüft, kein DNS, Auflage 245). Empfänger nur aus der Datenbank. Ausgeschlossenes als Zahl und je Klasse mit
     * Grund (#690).
     *
     * @return array{send: list<array{class: TransitionClass, teacher: TransitionTeacher}>, skipped: array{active_link: int, invalid_email: int, not_reviewed: int, no_teacher: int, departed: int, via_ident: int}, excluded: list<array{class: TransitionClass, teacher: TransitionTeacher|null, reason: 'active_link'|'invalid_email'|'not_reviewed'|'no_teacher'|'departed'}>}
     */
    public function pending(TransitionRound $round): array
    {
        $valid = array_flip(app(MunicipalityReviewService::class)->validMunicipalityIds($round));
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)
            ->with(['school', 'teachers'])->orderBy('name')->get();
        $active = AccessLink::query()->whereIn('transition_class_id', $classes->pluck('id'))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->get(['transition_class_id', 'transition_teacher_id'])
            ->map(fn (AccessLink $l): string => $l->transition_class_id.'|'.$l->transition_teacher_id)->flip();
        $taken = TransitionAccesses::taken(array_values($classes->modelKeys()));
        $viaIdent = 0;
        $send = [];
        $excluded = [];
        foreach ($classes as $class) {
            if (! isset($valid[$class->school->sending_municipality_id])) {
                $excluded[] = ['class' => $class, 'teacher' => null, 'reason' => 'not_reviewed'];

                continue;
            }
            if ($class->teachers->isEmpty()) {
                $excluded[] = ['class' => $class, 'teacher' => null, 'reason' => 'no_teacher'];

                continue;
            }
            foreach ($class->teachers as $teacher) {
                if ($teacher->departed_at !== null) {
                    $excluded[] = ['class' => $class, 'teacher' => $teacher, 'reason' => 'departed'];
                } elseif (isset($taken[$class->id.'|'.$teacher->id])) {
                    // ohne Klasse und Person: nur die Zahl
                    $viaIdent++;
                } elseif ($active->has($class->id.'|'.$teacher->id)) {
                    $excluded[] = ['class' => $class, 'teacher' => $teacher, 'reason' => 'active_link'];
                } elseif (! self::syntacticallyValid($teacher->email)) {
                    $excluded[] = ['class' => $class, 'teacher' => $teacher, 'reason' => 'invalid_email'];
                } else {
                    $send[] = ['class' => $class, 'teacher' => $teacher];
                }
            }
        }
        $skipped = ['active_link' => 0, 'invalid_email' => 0, 'not_reviewed' => 0, 'no_teacher' => 0, 'departed' => 0, 'via_ident' => $viaIdent];
        foreach ($excluded as ['reason' => $reason]) {
            $skipped[$reason]++;
        }

        return ['send' => $send, 'skipped' => $skipped, 'excluded' => $excluded];
    }

    /**
     * Sammelversand (#112): sendet alle Einladungen der Vorschau, wenn ihre Zahl noch `$expected` entspricht. Alles in
     * einer Transaktion; weicht die Zahl ab (Doppelklick, Änderung seit der Vorschau), wird nichts gesendet
     * (Auflage 244). Bestehende Links bleiben gültig. Protokoll invitation.sent je Link und invitation.bulk_sent.
     *
     * @throws InvalidArgumentException
     */
    public function issueMissing(TransitionRound $round, int $expected): int
    {
        return DB::transaction(function () use ($round, $expected): int {
            /** @var TransitionRound $locked */
            $locked = TransitionRound::query()->lockForUpdate()->findOrFail($round->id);
            if ($locked->isHeld()) {
                throw new InvalidArgumentException(RoundLock::HELD);
            }
            if (! $locked->isAccessible()) {
                throw new InvalidArgumentException('Zugänge können erst versendet werden, wenn die Einschulung offen ist.');
            }
            if ($locked->isReopened()) {
                throw new InvalidArgumentException('Nach dem Wiederöffnen gibt es nur einzelne Links. Bitte unter «Klassen und Zugänge» je Person senden.');
            }
            $send = $this->pending($locked)['send'];
            if ($send === []) {
                throw new InvalidArgumentException('Es sind keine Einladungen offen.');
            }
            if (count($send) !== $expected) {
                throw new InvalidArgumentException('Die Zahl der Einladungen hat sich seit der Vorschau geändert. Es wurde nichts versendet; bitte die Seite neu laden.');
            }
            foreach ($send as ['class' => $class, 'teacher' => $teacher]) {
                $this->issue($class, $teacher);
            }
            SecurityLog::record('invitation.bulk_sent', Organization::id(), ['round_id' => $locked->id, 'count' => count($send)]);

            return count($send);
        });
    }

    /** E-Mail-Adresse nur lokal und syntaktisch prüfen (kein DNS/MX, Auflage 245). */
    public static function syntacticallyValid(?string $email): bool
    {
        return $email !== null && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    public function revoke(AccessLink $link): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        SecurityLog::record('invitation.revoked', Organization::id(), ['access_link_id' => $link->id]);
    }

    /**
     * E-Mail-Adresse einer Klassenlehrperson ändern (C3, #18): alle bisherigen Links der Person werden widerrufen; ist die
     * Einschulung offen, geht für jede Klasse mit bisherigem Link ein neuer Link an die neue Adresse (Klassen ohne
     * Einladung bleiben bei «Link senden», Auflage 138). Nach dem Wiederöffnen zählen nur Klassen mit gerade gültigem Link (Auflage 1521).
     * Gibt die Anzahl neuer Links zurück.
     * Sicherheitsprotokoll nur mit IDs (keine Adressen); die Historie hält die Änderung als «changed» fest.
     */
    public function changeEmail(TransitionTeacher $teacher, string $email, ?User $actor = null): int
    {
        $previous = $teacher->email;
        [$revoked, $sent] = DB::transaction(function () use ($teacher, $email): array {
            // zuerst exklusiv: Ändern und neue Links in einem Zug, nie neben einer Übernahme aus EduKSX-Ident (UT9)
            // der gesperrte Stand zählt: Bei einem gleichzeitigen Abschluss bleibt die Adresse gespeichert, neue Links gibt es keine
            $teacher->setRelation('round', TransitionRound::query()->whereKey($teacher->transition_round_id)->lockForUpdate()->firstOrFail());
            /** @var list<string> $classIds Klassen, für die bisher ein Link bestand */
            $classIds = AccessLink::query()->where('transition_teacher_id', $teacher->id)
                ->when($teacher->round->isReopened(), fn (Builder $q) => $q->whereNull('revoked_at')->where('expires_at', '>', now()))
                ->distinct()->pluck('transition_class_id')->map(fn ($id): string => (string) $id)->values()->all();
            $teacher->email = trim($email);
            $teacher->save();

            $revoked = $this->revokeWhere(AccessLink::query()->where('transition_teacher_id', $teacher->id));

            return [$revoked, $teacher->round->isAccessible() && $this->roundExpiry($teacher->round)->isFuture() ? $this->reissue($teacher, $classIds) : 0];
        });
        // Akteur hält SecurityLog über DataChanges::actor() fest (angemeldetes Konto, Auflage 140)
        SecurityLog::record('teacher.email_changed', Organization::id(), ['teacher_id' => $teacher->id, 'revoked_links' => $revoked]);
        $this->notifyEmailChanged($teacher, $previous, $actor, $sent);

        return $sent;
    }

    /**
     * Neue Links an die geänderte Adresse; wo ein Zugang über EduKSX-Ident besteht, geht keiner hinaus.
     *
     * @param  list<string>  $classIds
     */
    private function reissue(TransitionTeacher $teacher, array $classIds): int
    {
        $classes = TransitionClass::query()
            ->whereIn('id', TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->select('transition_class_id'))
            ->whereIn('id', $classIds)
            ->with(['round', 'school'])->get()
            ->filter(fn (TransitionClass $class): bool => TransitionAccesses::linkProblem($class->id, $teacher->id) === null);
        foreach ($classes as $class) {
            $this->issue($class, $teacher);
        }

        return $classes->count();
    }

    /**
     * Mitteilung ohne Link an die bisherige Adresse und an die Verwaltung (#85, Auflage 137). Ohne neue Adresse und ohne
     * Kindernamen; nur Name der Lehrperson und Klassen.
     */
    private function notifyEmailChanged(TransitionTeacher $teacher, string $previous, ?User $actor, int $newLinks): void
    {
        $name = trim($teacher->given_name.' '.$teacher->family_name);
        $classes = TransitionClass::query()
            ->whereIn('id', TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->select('transition_class_id'))
            ->orderBy('name')->pluck('name')->map(fn ($n): string => (string) $n)->all();
        $classes = array_values($classes);
        Mail::to($previous)->queue((new TeacherEmailChangedMail('teacher', $name, $classes, '', $newLinks))->signedBy($teacher->sending_municipality_id));
        $office = RegistrySettings::officeEmail();
        if ($office !== '') {
            Mail::to($office)->queue(new TeacherEmailChangedMail('office', $name, $classes, $actor !== null ? $actor->name : 'die Verwaltung', $newLinks));
        }
    }

    /** Alle noch gültigen Links einer Einschulung widerrufen (Abschluss H2, #21); gibt die Anzahl zurück. */
    public function revokeRound(TransitionRound $round): int
    {
        return $this->revokeWhere(AccessLink::query()->whereIn(
            'transition_class_id',
            TransitionClass::query()->where('transition_round_id', $round->id)->select('id'),
        ));
    }

    /** @param  Builder<AccessLink>  $query */
    private function revokeWhere(Builder $query): int
    {
        $links = $query->whereNull('revoked_at')->get();
        $links->each(fn (AccessLink $link) => $link->forceFill(['revoked_at' => now()])->save());

        return $links->count();
    }

    public function unlock(AccessLink $link): void
    {
        DB::transaction(function () use ($link): void {
            AccessLink::query()->whereKey($link->id)->lockForUpdate()->value('id');
            $link->refresh();
            GuestAccesses::unlock($link->guest_access_id);
            $link->forceFill(['locked_at' => null, 'failed_code_attempts' => 0])->save();
        });
        SecurityLog::record('invitation.unlocked', Organization::id(), ['access_link_id' => $link->id]);
    }

    /** Ende neuer Links dieser Einschulung; in der Vergangenheit = es gehen keine hinaus. */
    public function roundExpiry(TransitionRound $round): Carbon
    {
        return $this->expiry($round->isReopened() && $round->lastAccessOn()->toDateString() < $round->links_valid_until_on->toDateString()
            ? Carbon::parse($round->lastAccessOn()->toDateString()) : $round->links_valid_until_on);
    }

    /** Ablauf: Gültigkeit der Einschulung (Ende des Tages), höchstens 90 Tage ab heute (Core, E44). */
    public function expiry(Carbon $validUntil): Carbon
    {
        $max = now()->addDays((int) config('registry.access.link_max_days', GuestAccesses::MAX_DAYS));
        $end = $validUntil->copy()->endOfDay();

        return $end->lessThan($max) ? $end : $max;
    }

    /** Aktiver Link zum Token ({@see open()}), sonst null. Generisch: kein Grund. */
    public static function findActive(#[\SensitiveParameter] string $token): ?AccessLink
    {
        $link = AccessLink::query()->where('token_hash', GuestAccesses::hash($token))->whereNotNull('guest_access_id')->first();

        return $link !== null && self::open($link) ? $link : null;
    }

    /** Darf sich die Lehrperson mit diesem Link jetzt anmelden bzw. angemeldet bleiben? Auch nicht gesperrt und der Klasse noch zugeteilt. */
    public static function open(AccessLink $link): bool
    {
        return $link->locked_at === null && self::usable($link)
            && $link->transitionClass->teachers()->whereKey($link->transition_teacher_id)->exists();
    }

    public static function usable(AccessLink $link): bool
    {
        return $link->revoked_at === null
            && $link->expires_at->isFuture()
            && $link->transitionClass->round->isAccessible();
    }
}
