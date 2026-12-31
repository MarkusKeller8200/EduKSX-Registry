<?php

namespace App\Transition\SubjectAccess;

use App\Access\AccountDisclosure;
use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\Learner;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Alle in der Registry erfassten Personen als Einstieg in die Auskunft nach § 20 IDG (#1024, Entscheid U185, Auflagen 2620–2624). Nur Name und
 * Datensatzart. Jede Art verlangt dieselben Rechte wie ihre Auskunft; fehlen sie, nennt die Seite die Art, nie die Personen.
 *
 * @phpstan-type Person array{id: string, kind: string, name: string, sort: string, href: string, blocked: string|null}
 */
final class PersonDirectory
{
    public const PER_PAGE = 50;

    public const STUDENT = 'student';

    public const LEARNER = 'learner';

    public const GUARDIAN = 'guardian';

    public const ACCOUNT = 'account';

    /** Datensatzart → Bezeichnung */
    public const KINDS = [
        self::STUDENT => 'Lernende im Übertritt',
        self::LEARNER => 'Lernende der Schullaufbahn',
        self::GUARDIAN => 'Erziehungsberechtigte',
        ContactDisclosure::TEACHER => 'Lehrpersonen der Primarschule',
        ContactDisclosure::SECOND_TALK => 'Lehrpersonen für Zweitgespräche',
        ContactDisclosure::HEAD => 'Schulleitungen der Primarschule',
        self::ACCOUNT => 'Mitarbeitende mit Konto',
    ];

    /** Rechte zusätzlich zur Zusatzrolle «Auskunft», wie auf der Auskunftsseite der Art */
    private const RIGHTS = [
        self::STUDENT => ['placement_decisions.read'],
        self::LEARNER => ['career_events.read'],
        self::GUARDIAN => ['placement_decisions.read', 'transition_students.read_personal'],
        self::ACCOUNT => ['users.manage'],
    ];

    /** @return list<string> Arten, die das Konto sieht */
    public static function kindsFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::KINDS), fn (string $kind): bool => array_all(self::rights($kind), fn (string $right): bool => AccountRights::has($user, $right))));
    }

    /** Gate mit Eintrag im Protokoll; lässt er sich nicht schreiben, bricht die Seite ab, statt eine Art still wegzulassen (Auflage 1359). */
    public static function allows(User $user, string $kind): bool
    {
        return array_all(self::rights($kind), fn (string $right): bool => AccountRights::grantedOrFail($user, $right));
    }

    /** @return list<string> */
    private static function rights(string $kind): array
    {
        return self::RIGHTS[$kind] ?? ContactDisclosure::RIGHTS[$kind];
    }

    /**
     * Sortiert nach Name, dann Vorname. Gesucht wird nach jedem Wort einzeln, Umlaute auch ausgeschrieben.
     *
     * @param  string|null  $kind  nur diese Art; unbekannt oder nicht erlaubt = alle erlaubten
     * @return LengthAwarePaginator<int, Person>
     */
    public static function search(User $user, string $search, ?string $kind, int $page): LengthAwarePaginator
    {
        $kinds = self::kindsFor($user);
        $people = [];
        foreach ($kind !== null && in_array($kind, $kinds, true) ? [$kind] : $kinds as $each) {
            if (self::allows($user, $each)) {
                array_push($people, ...self::people($user, $each));
            }
        }
        $words = array_map(self::fold(...), preg_split('/[\s\-–]+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($words !== []) {
            $people = array_values(array_filter($people, function (array $person) use ($words): bool {
                $name = self::fold($person['name']);

                return array_all($words, fn (string $word): bool => str_contains($name, $word));
            }));
        }
        usort($people, fn (array $a, array $b): int => [$a['sort'], $a['kind'], $a['id']] <=> [$b['sort'], $b['kind'], $b['id']]);

        $total = count($people);
        $page = max(1, min($page, (int) ceil($total / self::PER_PAGE)));

        return new LengthAwarePaginator(array_slice($people, ($page - 1) * self::PER_PAGE, self::PER_PAGE), $total, self::PER_PAGE, $page);
    }

    /** @return list<Person> */
    private static function people(User $user, string $kind): array
    {
        return match ($kind) {
            self::STUDENT => self::students($user),
            self::LEARNER => self::learners($user),
            self::GUARDIAN => self::guardians($user),
            self::ACCOUNT => self::accounts($user),
            default => self::contacts($kind),
        };
    }

    /** @return list<Person> */
    private static function students(User $user): array
    {
        $rows = [];
        $students = HouseScope::sight($user, 'subject_access.export', ...self::RIGHTS[self::STUDENT])->students(TransitionStudent::query());
        foreach ($students->toBase()->get(['id', 'given_name', 'family_name', 'contact_protected_at']) as $row) {
            $rows[] = self::person((string) $row->id, self::STUDENT, (string) $row->given_name, (string) $row->family_name, "/verwaltung/kinder/{$row->id}/auskunft",
                self::hidden($user, $row->contact_protected_at) ? 'Die Auskunft erstellt die Schulverwaltung.' : null);
        }

        return $rows;
    }

    /** @return list<Person> */
    private static function learners(User $user): array
    {
        $rows = [];
        $learners = HouseScope::sight($user, 'subject_access.export', ...self::RIGHTS[self::LEARNER])->learners(Learner::query());
        foreach ($learners->toBase()->get(['id', 'given_name', 'family_name']) as $row) {
            $rows[] = self::person((string) $row->id, self::LEARNER, (string) $row->given_name, (string) $row->family_name, "/verwaltung/schullaufbahn/{$row->id}/auskunft");
        }

        return $rows;
    }

    /**
     * Ohne Hinweis auf das Kind. Bei geschützten Kontaktangaben fehlen sie, wo die Person diese nicht sieht (Auflage 2623).
     *
     * @return list<Person>
     */
    private static function guardians(User $user): array
    {
        $students = HouseScope::sight($user, 'subject_access.export', ...self::RIGHTS[self::GUARDIAN])->students(TransitionStudent::query());
        if (! AccountRights::has($user, 'transition_rounds.write')) {
            $students->whereNull('contact_protected_at');
        }
        $rows = [];
        foreach (TransitionGuardian::query()->whereIn('transition_student_id', $students->select('transition_students.id'))->toBase()->get(['id', 'transition_student_id', 'position', 'first_name', 'last_name']) as $row) {
            $rows[] = self::person((string) $row->id, self::GUARDIAN, (string) $row->first_name, (string) $row->last_name, "/verwaltung/kinder/{$row->transition_student_id}/auskunft?person=guardian_{$row->position}");
        }

        return $rows;
    }

    /** @return list<Person> auch gesperrte Konten; ohne Test- und Notfallkonten (keine Person) und Konten abgebender Lehrpersonen (erfasst als Lehrperson der Primarschule) */
    private static function accounts(User $user): array
    {
        $rows = [];
        foreach (User::query()->personal()->with('primaryProfile')->get() as $account) {
            $blocked = AccountDisclosure::blockReason($user, $account);
            if ($blocked !== null && ! $user->is($account)) {
                continue;
            }
            // Konten führen den Namen in einem Feld («Vorname Name»): geordnet nach dem letzten Wort, wenn das Profil ihn nicht trennt
            $words = preg_split('/\s+/', trim($account->name)) ?: [];
            $family = $account->primaryProfile->family_name ?? (string) end($words);
            $rows[] = ['id' => $account->id, 'kind' => self::ACCOUNT, 'name' => $account->name, 'sort' => self::sortKey($family, $account->name),
                'href' => "/admin/benutzer/{$account->id}#auskunft-konto", 'blocked' => $blocked];
        }

        return $rows;
    }

    /** @return list<Person> dieselbe Person mehrerer Einschulungen einmal: Ihre Auskunft enthält alle Einträge */
    private static function contacts(string $kind): array
    {
        $rows = [];
        foreach (ContactDisclosure::all($kind) as $record) {
            $key = ContactDisclosure::key($record);
            if (isset($rows[$key])) {
                continue;
            }
            $name = ContactDisclosure::name($record);
            $words = preg_split('/\s+/', trim($name)) ?: [];
            $family = $record instanceof SecondTalkTeacher ? (string) end($words) : $record->family_name;
            $rows[$key] = ['id' => $record->id, 'kind' => $kind, 'name' => $name, 'sort' => self::sortKey($family, $name), 'href' => "/admin/personen/{$kind}/{$record->id}/auskunft", 'blocked' => null];
        }

        return array_values($rows);
    }

    /** @return Person */
    private static function person(string $id, string $kind, string $given, string $family, string $href, ?string $blocked = null): array
    {
        $name = trim($given.' '.$family);

        return ['id' => $id, 'kind' => $kind, 'name' => $name, 'sort' => self::sortKey($family, $name), 'href' => $href, 'blocked' => $blocked];
    }

    private static function sortKey(string $family, string $name): string
    {
        return self::fold($family).' '.self::fold($name);
    }

    /** nur zum Suchen und Ordnen: klein, Umlaute ausgeschrieben, Akzente weg («Zoë» = «zoe»); NameKey lässt seltene Akzentbuchstaben weg */
    private static function fold(string $text): string
    {
        $key = (string) preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($text, 'de')));

        return $key !== '' ? $key : mb_strtolower($text);
    }

    /** wie StudentView::contactsHidden(), ohne je Kind nachzufragen: Die Liste enthält nur Kinder in Reichweite des Kontos */
    private static function hidden(User $user, mixed $protectedAt): bool
    {
        return $protectedAt !== null && ! AccountRights::has($user, 'transition_rounds.write');
    }
}
