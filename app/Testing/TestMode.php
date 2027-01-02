<?php

namespace App\Testing;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Demo\DemoMode;
use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Testmodus (KONZEPT-ADMIN AD23, nur dev): Eine festgelegte Person meldet sich einmal echt an (Passwort und TOTP) und wechselt dann
 * zwischen erfundenen Testpersonen je Rolle bzw. öffnet die Sicht der Primar-Klassenlehrperson. Aktiv nur, wenn
 * REGISTRY_TEST_MODE=true UND die Umgebung local, staging (dev auf Hostinger) oder testing ist UND die Datenbank als
 * «Testinstanz» markiert ist (Auflage 116, `php artisan registry:testinstanz`) – in Produktion und jeder anderen
 * Umgebung hart aus, auch wenn die Variable gesetzt ist; ebenso auf einer Datenbank ohne Markierung (z. B. einer
 * eingespielten Sicherung aus Produktion). Testpersonen haben E-Mails in der reservierten
 * Domain PERSONA_DOMAIN, ein unbekanntes Passwort und ein unbekanntes TOTP-Geheimnis; anmelden lassen sie sich nur
 * über den Wechsel.
 */
final class TestMode
{
    /** Erlaubte Umgebungen; «staging» ist das dev-System (DEPLOY.md). */
    public const ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Reservierte Domain der Testpersonen (.example, RFC 2606). */
    public const PERSONA_DOMAIN = 'testpersonen.registry.example';

    /** Empfänger aller Mails im Testmodus ohne eigenes Test-Postfach (Auflage 114, 281). */
    public const MAIL_RECIPIENT = 'postfach@'.self::PERSONA_DOMAIN;

    /** Hosts des dev-Systems (Auflage 115); ausserhalb davon ist der Testmodus aus. */
    public const HOSTS = ['registry-dev.markussx.ch', 'localhost', '127.0.0.1'];

    /** Sitzung: Sicht der Klassenlehrperson wurde über den Testmodus geöffnet (Auflage 113). */
    public const SESSION_TRANSITION = 'testmode.transition';

    /** Sitzung: ID des Elternzugangs, dessen Sicht der Testmodus geöffnet hat (#804, Auflage 2175). */
    public const SESSION_PARENT = 'testmode.parent';

    /** Sitzung: ID der echten, angemeldeten Tester:in während des Wechsels. */
    public const SESSION_TESTER = 'testmode.tester_id';

    /**
     * Erfundene Testpersonen: Schlüssel (Teil der E-Mail), Name, Rolle, Bezeichnung in der Liste. Reihenfolge nach Umfang der Einsicht
     * (#804, Entscheid Projektverantwortliche:r 28.12.2026); danach mit «more» die übrigen, darunter die zweite Administration, damit der
     * Vier-Augen-Ablauf (Antrag und Bestätigung durch eine zweite Person) testbar ist.
     *
     * @var list<array{key: string, name: string, role: string, label: string, more?: true}>
     */
    public const PERSONAS = [
        // Super-Testperson (Auflagen 410–419): Rechte aller Rollen der Verwaltung Sek zusammen, nicht der Primar-Verwaltung
        ['key' => 'alle', 'name' => 'Test Alle Rollen', 'role' => User::TEST_ALL, 'label' => 'Entwickler (alle Rollen Sek)'],
        ['key' => 'admin', 'name' => 'Test Administration', 'role' => 'admin', 'label' => 'Administrator'],
        ['key' => 'sekretariat', 'name' => 'Test Sekretariat', 'role' => 'secretariat', 'label' => 'Sekundarschule Verwaltung'],
        ['key' => 'schulleitung', 'name' => 'Test Schulleitung', 'role' => 'school_head', 'label' => 'Sekundarschule Schulleitung'],
        // Schulverwaltung Primarschule (#111): an eine aktive Gemeinde gebunden; ohne Gemeinde keine Testperson
        ['key' => 'primar', 'name' => 'Test Primarschulverwaltung', 'role' => 'primary_office', 'label' => 'Primarschule Verwaltung'],
        ['key' => 'admin2', 'name' => 'Test Administration 2', 'role' => 'admin', 'label' => 'Administrator 2 (zweite Person)', 'more' => true],
        ['key' => 'shp', 'name' => 'Test Sonderpädagogik', 'role' => 'special_needs', 'label' => 'Sonderpädagogik', 'more' => true],
        ['key' => 'lesen', 'name' => 'Test Lesen', 'role' => 'reader', 'label' => 'Lesen', 'more' => true],
    ];

    /** Schlüssel der Markierung «Testinstanz» in der Tabelle settings (Auflage 116); nie über die Oberfläche. */
    public const INSTANCE_KEY = 'registry.test_instance';

    /**
     * Eingeschaltet: Schalter gesetzt (configured) UND Datenbank als Testinstanz markiert (Auflagen 115, 116). Ohne
     * Markierung gibt es weder Banner noch Wechsel noch KLP-Sicht.
     */
    public static function enabled(): bool
    {
        return self::configured() && self::instanceMarked();
    }

    /**
     * Schalter gesetzt: nur über config() (auch mit Config-Cache), nur dev-Umgebungen und dev-Hosts (Auflage 115).
     * Reicht für die Schutzmassnahmen (Mails nur an die reservierte Domain), nicht für den Testmodus selbst.
     */
    public static function configured(): bool
    {
        // Demo-Modus (#162, AD25): baut auf dem Testmodus auf, eigene Umgebung und eigener Host (DemoMode::enabled)
        if (DemoMode::enabled()) {
            return true;
        }

        return config('registry.test_mode.enabled') === true
            && app()->environment(self::ENVIRONMENTS)
            && in_array(parse_url((string) config('app.url'), PHP_URL_HOST), self::HOSTS, true);
    }

    /**
     * Mail im Testmodus umleiten (Auflagen 114, 281): nur an die reservierte Domain, ohne Kopie und Blindkopie, Betreff
     * mit «[Test]». Für jeden Mailer (MessageSending), auch die Verbindungen des E-Mail-Versands und die Testmail.
     */
    public static function redirectMessage(Email $message): void
    {
        if (self::$withoutRedirect) {
            return;
        }
        $message->to(new Address(self::mailRecipient()));
        $message->getHeaders()->remove('Cc');
        $message->getHeaders()->remove('Bcc');
        $subject = (string) $message->getSubject();
        if (! str_starts_with($subject, '[Test] ')) {
            $message->subject('[Test] '.$subject);
        }
    }

    /** Während der Testmail einer Mail-Verbindung gesetzt (#320). */
    private static bool $withoutRedirect = false;

    /**
     * Testmail einer Mail-Verbindung (#320, Entscheid Markus 14.12.2026, Auflage 1211): geht auch im Testmodus an die
     * eingegebene Adresse, ohne «[Test]» und ohne Umleitung. Sie enthält keine Personendaten (fester Text, Name der
     * Verbindung) und wird sofort gesendet, nicht über die Warteschlange; die Ausnahme gilt nur für diesen Aufruf.
     *
     * @template T
     *
     * @param  callable(): T  $send
     * @return T
     */
    public static function withoutRedirect(callable $send): mixed
    {
        $before = self::$withoutRedirect;
        self::$withoutRedirect = true;
        try {
            return $send();
        } finally {
            self::$withoutRedirect = $before;
        }
    }

    /**
     * Einziger Empfänger aller Mails im Testmodus (Auflagen 114, 281, 400): das Test-Postfach aus
     * REGISTRY_TEST_MODE_MAIL_TO, damit sich der Versand auf dev wirklich prüfen lässt – ein Mailserver nimmt die
     * reservierte Domain (RFC 2606) nicht an. Nur auf einer als Testinstanz markierten Datenbank (Auflage 116), nur eine
     * gültige Adresse einer Tester:in (REGISTRY_TEST_MODE_TESTERS) aus der nicht leeren Liste erlaubter Domains
     * (Einstellung «Erlaubte Domains der Schule», #320) und nie eine Adresse der Testpersonen; sonst die reservierte Domain.
     */
    public static function mailRecipient(): string
    {
        $to = self::mailbox();

        return $to !== null && self::instanceMarked() ? $to : self::MAIL_RECIPIENT;
    }

    /** Test-Postfach aus der Konfiguration, wenn es die Bedingungen ausser der Markierung erfüllt (Auflage 400). */
    public static function mailbox(): ?string
    {
        $to = Str::lower(trim((string) config('registry.test_mode.mail_to', '')));
        /** @var list<string> $testers */
        $testers = config('registry.test_mode.testers', []);
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false || self::inPersonaDomain($to)
            || AccountAdministration::allowedDomains() === [] || ! AccountAdministration::isAllowedEmail($to)
            || ! in_array($to, $testers, true)) {
            return null;
        }

        return $to;
    }

    /** Datenbank als Testinstanz markiert (Auflage 116). Fehlt die Tabelle (vor der Migration), gilt: nicht markiert. */
    public static function instanceMarked(): bool
    {
        try {
            return DB::table(self::settingsTable())->where('key', self::INSTANCE_KEY)->value('value') === 'true';
        } catch (QueryException) {
            return false;
        }
    }

    /**
     * Datenbank als Testinstanz markieren bzw. die Markierung entfernen (nur über `registry:testinstanz`). Markieren
     * nur, wenn der Schalter auf dem dev-System gesetzt ist (configured); entfernen geht immer.
     */
    public static function markInstance(bool $marked, bool $forced = false): void
    {
        if ($marked && ! self::configured()) {
            throw new \RuntimeException('Als Testinstanz markieren lässt sich nur das dev-System mit REGISTRY_TEST_MODE=true.');
        }
        $settings = DB::table(self::settingsTable());
        if ($marked) {
            $settings->updateOrInsert(['key' => self::INSTANCE_KEY], ['value' => 'true', 'updated_by_id' => null, 'updated_at' => Carbon::now()]);
        } else {
            $settings->where('key', self::INSTANCE_KEY)->delete();
        }
        SecurityLog::record($marked ? 'testmode.instance_marked' : 'testmode.instance_unmarked', Organization::id(), ['forced' => $forced]);
    }

    private static function settingsTable(): string
    {
        return (string) config('eduksx.settings.table', 'settings');
    }

    /**
     * Beim Start (Auflage 115): eingeschaltet in Produktion bzw. ausserhalb von dev ist ein Konfigurationsfehler –
     * die Anwendung startet dann nicht.
     */
    public static function assertNotInProduction(): void
    {
        if (config('registry.test_mode.enabled') === true && ! app()->environment(self::ENVIRONMENTS)) {
            throw new \RuntimeException('REGISTRY_TEST_MODE ist ausserhalb von dev gesetzt. Den Testmodus gibt es nur auf dem dev-System.');
        }
    }

    /** Testperson: Merkmal is_test_persona UND reservierte Domain (Auflage 108). */
    public static function isPersona(User $user): bool
    {
        return $user->is_test_persona === true && self::inPersonaDomain($user->email);
    }

    public static function inPersonaDomain(string $email): bool
    {
        return Str::endsWith(Str::lower(trim($email)), '@'.self::PERSONA_DOMAIN);
    }

    /**
     * Sperren für Konten und Rollenanträge (Auflagen 108, 109): Testpersonen wirken nur auf Testpersonen; Testpersonen
     * behalten ihre reservierte Adresse und lassen sich nicht einladen oder im zweiten Faktor zurücksetzen. Gibt die
     * Meldung zurück oder null.
     */
    public static function denial(User $actor, ?User $target, string $action = 'change'): ?string
    {
        // Demo (#240): Der Besuch arbeitet als «Test Alle Rollen»; dieses Konto bleibt unverändert, sonst sperrt er sich aus
        if ($target !== null && DemoMode::isVisitorAccount($target)) {
            return 'Demo: «Test Alle Rollen» ist das Konto Ihres Besuchs und lässt sich nicht ändern.';
        }
        if (self::isPersona($actor) && ($target === null || ! self::isPersona($target))) {
            return 'Testmodus: Testpersonen ändern nur Testpersonen.';
        }
        if ($target !== null && self::isPersona($target) && in_array($action, ['email', 'invitation', 'two_factor'], true)) {
            return 'Testmodus: Bei Testpersonen sind E-Mail, Einladung und zweiter Faktor fest.';
        }

        return null;
    }

    /** Festgelegtes Testerkonto (REGISTRY_TEST_MODE_TESTERS), nie eine Testperson. */
    public static function isTester(User $user): bool
    {
        // Demo-Modus (#162, #240): «Test Alle Rollen» der Spielwiese übernimmt die Rolle der Tester:in (kein Konto)
        if (DemoMode::enabled()) {
            return self::enabled() && DemoMode::isVisitorAccount($user) && $user->isActive();
        }
        /** @var list<string> $testers */
        $testers = config('registry.test_mode.testers', []);

        return self::enabled() && ! self::isPersona($user) && $user->isActive()
            && in_array(Str::lower($user->email), $testers, true);
    }

    /** Echte Tester:in dieser Sitzung: die angemeldete Person selbst oder die, die gerade eine Testperson nutzt. */
    public static function tester(Request $request): ?User
    {
        if (! self::enabled() || ! $request->hasSession()) {
            return null;
        }
        $user = $request->user();
        $id = $request->session()->get(self::SESSION_TESTER);
        $tester = is_string($id) ? User::query()->find($id) : $user;

        return $tester instanceof User && self::isTester($tester) ? $tester : null;
    }

    /** Darf diese Sitzung der Klassenlehrperson ohne Link und Code bestehen? Nur die Sicht, die eine Tester:in geöffnet hat (Auflage 113). */
    public static function teacherView(Request $request, AccessLink $link): bool
    {
        return $request->hasSession() && $request->session()->get(self::SESSION_TRANSITION) === $link->id && self::tester($request) !== null;
    }

    /** Zugang der laufenden Elternsitzung, wenn der Testmodus sie geöffnet hat; sonst null (Auflage 2175). */
    public static function parentAccessId(Request $request): ?string
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION_PARENT) : null;

        return is_string($id) && (ParentSession::data($request)['access_id'] ?? null) === $id ? $id : null;
    }

    /** Darf diese Elternsitzung ohne Link, Code und bestätigte Adresse bestehen? Nur die Sicht, die eine Tester:in geöffnet hat (Auflage 2174). */
    public static function parentView(Request $request, ParentAccess $access): bool
    {
        return self::parentAccessId($request) === $access->id
            && self::tester($request) !== null
            && ParentAccessService::viewable($access, $access->guardian);
    }

    /**
     * Schulhaus der Testperson Schulleitung bzw. Schulgemeinde der Testperson Primar-Verwaltung setzen (#804, Auflage 2177). Null: passt
     * nicht zur Testperson, archiviert oder unbekannt; dann ändert sich nichts. Bewusst nicht über
     * SecondarySchoolHouseHeads: nur Testpersonen, protokolliert als testmode.switch.
     *
     * @return array<string, mixed>|null Angaben fürs Protokoll, nur IDs
     */
    public static function place(User $persona, ?string $houseId, ?string $municipalityId): ?array
    {
        if (! self::enabled() || ! self::isPersona($persona) || ($houseId !== null && $municipalityId !== null)) {
            return null;
        }
        if ($houseId !== null) {
            if (! AccountRights::isSchoolHead($persona) || SecondarySchoolHouse::query()->whereNull('archived_at')->whereKey($houseId)->doesntExist()) {
                return null;
            }

            return DB::transaction(function () use ($persona, $houseId): array {
                $before = self::clearHouses($persona, $houseId);
                if (! in_array($houseId, $before, true)) {
                    (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $houseId, 'user_id' => $persona->id])->save();
                }

                return ['house_id' => $houseId, 'house_ids_before' => $before];
            });
        }
        if ($municipalityId !== null) {
            if (! $persona->isPrimaryOffice() || SendingMunicipality::query()->whereNull('archived_at')->whereKey($municipalityId)->doesntExist()) {
                return null;
            }
            $before = $persona->sending_municipality_id;
            $persona->forceFill(['sending_municipality_id' => $municipalityId])->save();

            return ['municipality_id' => $municipalityId, 'municipality_id_before' => $before];
        }

        return [];
    }

    /** @return list<string> Schulhäuser der Testperson vor dem Entfernen; $keep bleibt */
    private static function clearHouses(User $persona, ?string $keep = null): array
    {
        $before = [];
        foreach (SecondarySchoolHouseHead::query()->where('user_id', $persona->id)->lockForUpdate()->get() as $head) {
            $before[] = $head->secondary_school_house_id;
            if ($head->secondary_school_house_id !== $keep) {
                $head->delete();
            }
        }

        return $before;
    }

    /** Schulhaus bzw. Schulgemeinde der Testperson für das Banner. */
    public static function scopeLabel(User $persona): ?string
    {
        $names = match (true) {
            AccountRights::isSchoolHead($persona) => SecondarySchoolHouse::query()->whereKey(HouseScope::housesOf($persona))->orderBy('name')->pluck('name')->all(),
            $persona->isPrimaryOffice() => SendingMunicipality::query()->whereKey($persona->sending_municipality_id)->pluck('name')->all(),
            default => [],
        };

        return $names !== [] ? implode(', ', $names) : null;
    }

    /**
     * Eintrag der Testperson in der Liste: Bezeichnung, Gruppe und was dazu zu wählen ist. Hat jemand die Rolle beim Testen geändert,
     * steht ihre heutige Rolle dabei.
     *
     * @return array{label: string, more: bool, needs: string|null}
     */
    public static function choice(User $persona): array
    {
        $entry = array_find(self::PERSONAS, fn (array $p): bool => self::email($p['key']) === $persona->email);
        $role = AccountRights::label($persona);
        $changed = $entry === null || ($role !== User::ROLE_LABELS[$entry['role']] && ! ($entry['key'] === 'primar' && $persona->isPrimaryOffice()));

        return [
            'label' => (($entry['key'] ?? null) === 'alle' && DemoMode::enabled() ? 'Alle Rollen' : ($entry['label'] ?? $persona->name)).($changed ? ', jetzt '.$role : ''),
            'more' => $entry === null || isset($entry['more']),
            'needs' => match (true) {
                AccountRights::isSchoolHead($persona) => 'house',
                $persona->isPrimaryOffice() => 'municipality',
                default => null,
            },
        ];
    }

    private static function email(string $key): string
    {
        return 'test.'.$key.'@'.self::PERSONA_DOMAIN;
    }

    /**
     * Vorhandene Testpersonen in der Reihenfolge von PERSONAS (nur lesen; für das Banner).
     *
     * @return list<User>
     */
    public static function existingPersonas(): array
    {
        $order = array_flip(array_map(self::email(...), array_column(self::PERSONAS, 'key')));

        return array_values(User::query()->where('is_test_persona', true)->orderBy('email')->get()
            ->filter(fn (User $u): bool => self::isPersona($u))
            ->sortBy(fn (User $u): int => $order[$u->email] ?? count($order))->all());
    }

    /**
     * Testpersonen anlegen, soweit sie fehlen (beim ersten Öffnen): unbekanntes Passwort und TOTP-Geheimnis, zweiter
     * Faktor als eingerichtet. Bestehende bleiben unverändert, damit Tests (z. B. ein Rollenwechsel) erhalten bleiben.
     *
     * @return list<User>
     */
    public static function personas(): array
    {
        return self::sync(false);
    }

    /** Testpersonen auf den Ausgangszustand setzen: Rolle gemäss PERSONAS, entsperrt, ohne Sperrfristen und Schulhaus, erste Schulgemeinde. */
    public static function resetPersonas(): void
    {
        self::sync(true);
    }

    /** @return list<User> */
    private static function sync(bool $reset): array
    {
        $users = DB::transaction(function () use ($reset): array {
            $users = [];
            $municipalityId = SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->value('id');
            foreach (self::PERSONAS as $persona) {
                $email = self::email($persona['key']);
                $user = User::query()->where('email', $email)->first();
                $primary = $persona['role'] === User::PRIMARY_OFFICE;
                if ($primary && ! is_string($municipalityId) && $user === null) {
                    continue;
                }
                $restore = $reset;
                if ($user === null) {
                    $user = new User(['email' => $email]);
                    $user->forceFill([
                        'is_test_persona' => true,
                        'password' => Str::random(64),
                        'two_factor_secret' => Totp::secret(),
                        'two_factor_confirmed_at' => Carbon::now(),
                    ]);
                    $restore = true;
                }
                if ($restore) {
                    $user->forceFill([
                        'name' => $persona['name'],
                        'role' => $persona['role'],
                        'sending_municipality_id' => $primary ? ($municipalityId ?? $user->sending_municipality_id) : null,
                        'disabled_at' => null,
                        'role_changed_at' => null,
                        'protected_until' => null,
                    ]);
                }
                if ($user->isDirty()) {
                    $user->save();
                }
                if ($reset) {
                    self::clearHouses($user);
                }
                PersonaFunctions::apply($user, $persona['key'], $restore);
                $users[] = $user;
            }

            return $users;
        });
        $created = array_values(array_filter($users, fn (User $u): bool => $u->wasRecentlyCreated));
        if ($created !== []) {
            SecurityLog::record('testmode.personas_created', Organization::id(), ['persona_ids' => array_map(fn (User $u): string => $u->id, $created)]);
        }

        return $users;
    }
}
