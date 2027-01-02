<?php

namespace App\Transition\SpecialNeeds;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherAccess;
use App\Transition\Access\TransitionSession;
use App\Transition\ClassStatus;
use App\Transition\RoundLock;
use EduKSX\Core\Access\AccessCheck;
use EduKSX\Core\Access\AccessDecision;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\AccessRequest;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestEntries;
use EduKSX\Core\Access\GuestStep;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use stdClass;

/**
 * Beilage «Fördermassnahmen» im Zugang ohne Konto (#1044, KONZEPT-IDENT UT9, Auflagen 2708–2720): Bindeglied zu {@see GuestEntries} und
 * {@see GuestStep} im Core. Je Lehrperson von zwei Personen eingeschaltet, je Sitzung ein Code, den die Schulverwaltung am Telefon oder
 * persönlich nennt, höchstens 15 Minuten, immer je Kind geprüft. Ab Werk aus (`REGISTRY_GUEST_SPECIAL_NEEDS`).
 *
 * Eingeschaltet gibt es die Beilage nur auf der eigenen Seite des Kindes: {@see TeacherAccess::specialNeeds()} ist dann
 * immer falsch, Listen, Zähler, Abschluss und Unterschriften nennen sie nicht (2709, 2710).
 */
final class GuestSpecialNeeds
{
    public const READ_OWN = 'special_needs.read_own';

    public const READ_CLASS = 'special_needs.read_class';

    public const WRITE = 'special_needs.write_own';

    public const PRINT = 'special_needs.print_class';

    /** Code nennen; wer die E-Mail-Adresse einer Lehrperson ändern darf, nie: sonst läge beides in einer Hand */
    public const CODE_RIGHT = 'guest_access.issue_code';

    public const CHANNELS = [GuestAccess::PHONE => 'Am Telefon, selbst zurückgerufen', GuestAccess::IN_PERSON => 'Persönlich'];

    /** Bei jedem Kind derselbe Satz, auch wenn ein anderer Grund dahintersteht (UT9 j) */
    public const ELSEWHERE = 'Die Beilage «Fördermassnahmen» lässt sich hier nicht öffnen. Bitte melden Sie sich bei der Sekundarschule.';

    public static function enabled(): bool
    {
        return GuestEntries::enabled() && RoleModel::active();
    }

    /** @return list<string> gekennzeichnete Rechte des Manifests */
    public static function abilities(): array
    {
        $manifest = (array) config('access.core');

        return array_values(array_filter([self::READ_OWN, self::READ_CLASS, self::WRITE, self::PRINT], fn (string $ability): bool => AccessManifest::guestEntry($manifest, $ability)));
    }

    /**
     * Entscheid für genau dieses Kind. Die Klasse kommt aus dem gespeicherten Kind, nie aus der Anfrage.
     *
     * @return string {@see AccessDecision::ALLOWED}, {@see AccessDecision::STEP_UP} (Code fehlt) oder ein anderer Grund
     */
    public static function decide(Request $request, TransitionStudent $student, string $ability): string
    {
        $link = TransitionSession::access($request)->link();
        $session = $link === null || ! self::enabled() ? null : GuestAccesses::session(TransitionSession::data($request)['guest'] ?? null, $link);
        $class = TransitionStudent::query()->whereKey($student->id)->whereNull('not_entering_at')->value('transition_class_id');
        if ($link === null || $session === null || $class === null || $class !== $link->transition_class_id || RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, now())) {
            return AccessDecision::GUEST_ENTRY;
        }
        $claim = LocalClaim::forGuest($session->organizationId, $session->id, $session->accessId, $session->functionRole, $session->scopes, $session->expiresAt);

        return AccessCheck::decide($claim, new AccessRequest($ability, $session->organizationId, ['transition_class' => [(string) $class]], [$student->id]))->reason;
    }

    public static function allows(Request $request, TransitionStudent $student, string $ability): bool
    {
        return self::decide($request, $student, $ability) === AccessDecision::ALLOWED;
    }

    /** Sekunden, bis der Code nicht mehr gilt; 0 = jetzt. */
    public static function secondsLeft(Request $request): int
    {
        $session = TransitionSession::data($request)['guest'] ?? null;
        $until = $session === null ? null : GuestStep::confirmedUntil($session, Organization::id(), true);

        return $until === null ? 0 : max(0, (int) now()->diffInSeconds($until, false));
    }

    /** Seite «Beilage ohne Konto» der Klasse für dieses Konto? */
    public static function visible(User $user, TransitionClass $class): bool
    {
        return self::enabled() && $class->round->special_needs_page && (AccountRights::granted($user, GuestEntries::RIGHT) || self::mayIssue($user));
    }

    /** Darf dieses Konto den Code nennen? Nie, wer Adressen eingeladener Lehrpersonen ändert oder die Beilage einschaltet: Das bleibt in zwei Händen. */
    public static function mayIssue(User $user): bool
    {
        return AccountRights::granted($user, self::CODE_RIGHT) && ! AccountRights::has($user, 'transition_rounds.admin') && ! AccountRights::has($user, GuestEntries::RIGHT);
    }

    /**
     * Zugänge der Klasse mit Stand der Freigabe, für die Verwaltung.
     *
     * @return list<array{link_id: string, name: string, email: string, usable: bool, ends_on: string, state: string, requested_by: string|null, requested_by_me: bool, decided_by: string|null, batch: string|null}>
     */
    public static function rows(TransitionClass $class, User $viewer): array
    {
        $links = self::links($class);
        $entries = self::entries($links);
        $names = User::query()->whereIn('id', $entries->flatMap(fn (stdClass $e): array => [$e->requested_by_id, $e->decided_by_id])->filter()->unique())->pluck('name', 'id');

        return array_values($links->map(function (AccessLink $link) use ($entries, $names, $viewer): array {
            $entry = $entries->get((string) $link->guest_access_id);

            return [
                'link_id' => $link->id,
                'name' => $link->teacher->given_name.' '.$link->teacher->family_name,
                // beide Personen prüfen, ob die Adresse zur Lehrperson gehört (2718)
                'email' => $link->teacher->email,
                'usable' => InvitationService::usable($link),
                'ends_on' => $link->expires_at->toDateString(),
                'state' => $entry->state ?? 'off',
                'requested_by' => $entry === null ? null : ($names[$entry->requested_by_id] ?? 'gelöschtes Konto'),
                'requested_by_me' => $entry !== null && $entry->requested_by_id === $viewer->id,
                'decided_by' => $entry?->decided_by_id === null ? null : ($names[$entry->decided_by_id] ?? 'gelöschtes Konto'),
                'batch' => $entry->batch_id ?? null,
            ];
        })->all());
    }

    /** @param  list<string>  $linkIds */
    public static function request(TransitionClass $class, array $linkIds, User $by): void
    {
        self::assertOpen($class);
        $links = self::links($class)->whereIn('id', $linkIds);
        if ($links->count() !== count(array_unique($linkIds)) || $links->contains(fn (AccessLink $link): bool => ! InvitationService::usable($link))) {
            throw ValidationException::withMessages(['links' => 'Ein Zugang gilt nicht mehr. Bitte laden Sie die Seite neu.']);
        }
        self::core('links', fn () => GuestEntries::request(Organization::id(), array_values($links->map(fn (AccessLink $link): string => (string) $link->guest_access_id)->all()), self::abilities(), $by));
    }

    /**
     * Zweite Person bestätigt den Antrag; nicht gewählte Lehrpersonen sind abgelehnt.
     *
     * @param  list<string>  $linkIds  bestätigte Zugänge
     */
    public static function confirm(TransitionClass $class, string $batch, array $linkIds, User $by): int
    {
        self::assertOpen($class);
        $links = self::links($class)->keyBy('guest_access_id');
        $asked = self::entries($links->values())->filter(fn (stdClass $e): bool => $e->batch_id === $batch && $e->state === 'requested');
        if ($asked->isEmpty()) {
            throw ValidationException::withMessages(['batch' => 'Diesen Antrag gibt es nicht mehr. Bitte laden Sie die Seite neu.']);
        }
        $declined = array_values($asked->keys()->reject(fn (string $id): bool => in_array($links[$id]->id, $linkIds, true))->all());

        // unter der Sperre der Klasse: nichts bestätigen, was ihr Abschluss gerade beendet
        return (int) DB::transaction(function () use ($class, $batch, $by, $declined): mixed {
            self::assertOpen(TransitionClass::query()->whereKey($class->id)->lockForUpdate()->firstOrFail());

            return self::core('batch', fn () => GuestEntries::confirm(Organization::id(), $batch, $by, $declined));
        });
    }

    /** Freigabe beenden oder offenen Antrag zurückziehen. */
    public static function end(AccessLink $link, User $by): void
    {
        if ($link->guest_access_id !== null) {
            self::endAll([$link->guest_access_id], new Actor('user', $by->id));
        }
    }

    /**
     * Mit dem Abschluss der Klasse endet jede Freigabe; nach dem Wiederöffnen braucht es eine neue (2719). Auch bei ausgeschaltetem
     * Schalter, sonst gälte sie nach dem Einschalten wieder.
     */
    public static function endClass(string $classId, Actor $by): void
    {
        self::endAll(AccessLink::query()->where('transition_class_id', $classId)->whereNotNull('guest_access_id')->pluck('guest_access_id')->all(), $by);
    }

    /**
     * Zuerst die Anträge, dann jede Freigabe: Bestätigt gleichzeitig die zweite Person, endet auch das (2719).
     *
     * @param  array<array-key, string>  $accessIds
     */
    private static function endAll(array $accessIds, Actor $by): void
    {
        // der Core beendet nur bei eingeschaltetem Schalter
        $switch = config('eduksx.guest_access.sensitive_entry');
        config(['eduksx.guest_access.sensitive_entry' => true]);
        try {
            DB::transaction(function () use ($accessIds, $by): void {
                $requested = DB::table(GuestEntries::TABLE)->where('organization_id', Organization::id())->whereIn('guest_access_id', $accessIds)
                    ->where('state', 'requested')->orderBy('id')->lockForUpdate()->get();
                foreach ($requested as $entry) {
                    DB::table(GuestEntries::TABLE)->where('id', $entry->id)->delete();
                    SecurityLog::record('guest_access.entry_withdrawn', Organization::id(), ['guest_access_id' => $entry->guest_access_id, 'batch_id' => $entry->batch_id,
                        'abilities' => array_keys((array) json_decode((string) $entry->abilities, true))], null, $by);
                }
                foreach ($accessIds as $accessId) {
                    GuestEntries::end(Organization::id(), $accessId, $by);
                }
            });
        } finally {
            config(['eduksx.guest_access.sensitive_entry' => $switch]);
        }
    }

    /** @return string der Code, nur dieses eine Mal */
    public static function issueCode(AccessLink $link, string $channel, User $by): string
    {
        if ($link->guest_access_id === null || ! InvitationService::usable($link) || (self::entries(new Collection([$link]))->first()->state ?? null) !== 'active') {
            throw ValidationException::withMessages(['channel' => 'Für diesen Zugang ist die Beilage nicht eingeschaltet.']);
        }

        return GuestStep::issue(Organization::id(), $link->guest_access_id, $channel, new Actor('user', $by->id))
            ?? throw ValidationException::withMessages(['channel' => 'Zurzeit gibt es keinen neuen Code. Bitte warten Sie eine Minute; pro Tag sind es höchstens '.(int) config('eduksx.guest_access.codes_per_day').'.']);
    }

    private static function assertOpen(TransitionClass $class): void
    {
        RoundLock::assertAccessible($class->transition_round_id);
        if ($class->status === ClassStatus::Submitted) {
            throw ValidationException::withMessages(['links' => 'Die Klasse ist abgeschlossen.']);
        }
    }

    /** @return Collection<int, AccessLink> neuster nicht widerrufener Zugang je Lehrperson */
    private static function links(TransitionClass $class): Collection
    {
        return AccessLink::query()->where('transition_class_id', $class->id)->whereNotNull('guest_access_id')->whereNull('revoked_at')
            ->with('teacher')->orderByDesc('created_at')->orderByDesc('id')->get()->unique('transition_teacher_id')
            ->sortBy(fn (AccessLink $link): string => $link->teacher->family_name.' '.$link->teacher->given_name)->values()->toBase();
    }

    /**
     * Offener Antrag oder wirksame Freigabe je Zugang.
     *
     * @param  Collection<int, AccessLink>  $links
     * @return Collection<string, stdClass>
     */
    private static function entries(Collection $links): Collection
    {
        $pending = collect(GuestEntries::open(Organization::id()))->pluck('guest_access_id');

        return DB::table(GuestEntries::TABLE)->where('organization_id', Organization::id())->whereIn('guest_access_id', $links->pluck('guest_access_id')->filter())
            ->whereIn('state', ['requested', 'active'])->orderBy('id')->get()
            ->filter(fn (stdClass $e): bool => $e->state === 'active' || $pending->contains($e->guest_access_id))
            ->keyBy(fn (stdClass $e): string => (string) $e->guest_access_id);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $step
     * @return T
     */
    private static function core(string $field, \Closure $step): mixed
    {
        try {
            return RoleModel::withClaims($step);
        } catch (AuthorizationException) {
            throw ValidationException::withMessages([$field => 'Dafür fehlt Ihnen das Recht.']);
        } catch (InvalidArgumentException $e) {
            // ohne die Kürzel der Regeln, z. B. «(UT9 g, E43)»
            throw ValidationException::withMessages([$field => trim((string) preg_replace('/\s*\([A-Z]{1,2}\d+[^)]*\)/', '', $e->getMessage()))]);
        }
    }
}
