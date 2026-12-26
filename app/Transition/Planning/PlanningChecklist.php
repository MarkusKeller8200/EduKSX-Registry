<?php

namespace App\Transition\Planning;

use App\Access\AccountRights;
use App\Demo\DemoMode;
use App\Models\PlanningConfirmation;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\HashKey;
use App\Support\MailRouting;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\Process\RoundSchedule;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Planung vor dem Eröffnen bestätigen (#571): fünf Punkte. Gespeichert werden nur die Bestätigungen mit einem Prüfwert
 * über die bestätigten Angaben; der Stand ergibt sich beim Lesen aus dem Vergleich mit den heutigen Angaben. So gilt
 * eine Änderung an anderer Stelle (Terminplan, Konto, Mail-Verbindung) ohne weiteres Zutun. Ab Beginn des
 * Sek-Schuljahres wird nicht mehr verglichen (die Personenangaben sind dann gelöscht oder werden es).
 */
final class PlanningChecklist
{
    /** Punkt → Bezeichnung (CHECK in der Migration). */
    public const POINTS = [
        'schedule' => 'Terminplan',
        'school_model' => 'Modell der Sekundarstufe',
        'administration_contact' => 'Verantwortliche Person Administration',
        'technology_contact' => 'Verantwortliche Person Technik',
        'mail_server' => 'Mailserver',
    ];

    /** Punkte mit verantwortlicher Person → Präfix der Spalten an transition_rounds. */
    public const CONTACTS = ['administration_contact' => 'administration', 'technology_contact' => 'technology'];

    public const FUNCTION_MAX = 80;

    public const OPEN = 'open';

    public const CONFIRMED = 'confirmed';

    public const CHANGED = 'changed';

    /**
     * Stand je Punkt. `fingerprint` gehört zu den heutigen Angaben und geht beim Bestätigen mit zurück.
     *
     * @return array<string, array{key: string, label: string, state: string, missing: list<string>, fingerprint: string|null, simulated: bool, confirmation: PlanningConfirmation|null}>
     */
    public static function evaluate(TransitionRound $round): array
    {
        $confirmations = PlanningConfirmation::query()->with('confirmedBy')->where('transition_round_id', $round->id)->get()->keyBy('point');
        $frozen = $round->accessEnded();
        $points = [];
        foreach (self::POINTS as $key => $label) {
            $confirmation = $confirmations->get($key);
            [$data, $missing, $simulated] = self::current($round, $key);
            $fingerprint = $data === null ? null : self::fingerprint($key, $data);
            $state = match (true) {
                $confirmation === null => self::OPEN,
                $frozen || ($missing === [] && hash_equals($confirmation->fingerprint, (string) $fingerprint)) => self::CONFIRMED,
                // Konto weg oder gesperrt: wieder offen
                isset(self::CONTACTS[$key]) && $data === null => self::OPEN,
                default => self::CHANGED,
            };
            $points[$key] = [
                'key' => $key, 'label' => $label, 'state' => $state, 'missing' => $frozen ? [] : $missing,
                'fingerprint' => $fingerprint, 'simulated' => $simulated, 'confirmation' => $confirmation,
            ];
        }

        return $points;
    }

    /** @return list<string> Bezeichnungen der nicht bestätigten Punkte */
    public static function unconfirmed(TransitionRound $round): array
    {
        return array_values(array_map(fn (array $point): string => $point['label'], array_filter(self::evaluate($round), fn (array $point): bool => $point['state'] !== self::CONFIRMED)));
    }

    public static function confirm(TransitionRound $round, string $point, User $user, string $fingerprint): PlanningConfirmation
    {
        return PlanningConfirmation::query()->updateOrCreate(
            ['transition_round_id' => $round->id, 'point' => $point],
            ['confirmed_by_id' => $user->id, 'confirmed_at' => Carbon::now(), 'fingerprint' => $fingerprint],
        );
    }

    /**
     * Wählbare Konten: aktive Konten der Verwaltung Sek, ohne Primar-Verwaltung, Notfall- und gesperrte Konten; im
     * Testmodus und in der Demo auch die Testpersonen.
     *
     * @return Builder<User>
     */
    public static function candidates(): Builder
    {
        return AccountRights::staffAccounts(DemoMode::enabled() || TestMode::enabled())->inUse()->orderBy('name')->orderBy('id');
    }

    /** Gewählte Person, solange ihr Konto wählbar ist. */
    public static function contact(TransitionRound $round, string $role): ?User
    {
        $id = $round->getAttribute($role.'_contact_id');

        return is_string($id) ? self::candidates()->whereKey($id)->first() : null;
    }

    /**
     * Testmail simulieren: in den Umgebungen local, staging und testing (unabhängig vom Testmodus) und in der Demo, in
     * production nie.
     */
    public static function simulationAllowed(): bool
    {
        return DemoMode::enabled() || app()->environment(TestMode::ENVIRONMENTS);
    }

    /** Hat die Einschulung Personenangaben der Planung? Für den Lösch-Job. */
    public static function hasPersons(TransitionRound $round): bool
    {
        foreach (self::CONTACTS as $role) {
            foreach (['_contact_id', '_contact_function', '_contact_phone'] as $column) {
                if ($round->getAttribute($role.$column) !== null) {
                    return true;
                }
            }
        }

        return PlanningConfirmation::query()->where('transition_round_id', $round->id)->whereNotNull('confirmed_by_id')->exists();
    }

    /** Verweise auf Personen, Funktion und Telefon leeren (30 Tage nach dem Stichtag bzw. «Übertrittsdaten löschen»). */
    public static function clearPersons(TransitionRound $round): void
    {
        foreach (self::CONTACTS as $role) {
            $round->forceFill([$role.'_contact_id' => null, $role.'_contact_function' => null, $role.'_contact_phone' => null]);
        }
        $round->save();
        PlanningConfirmation::query()->where('transition_round_id', $round->id)->whereNotNull('confirmed_by_id')->get()
            ->each(fn (PlanningConfirmation $confirmation) => $confirmation->update(['confirmed_by_id' => null]));
    }

    /**
     * Heutige Angaben eines Punktes: Werte für den Prüfwert (null = nichts da), was noch fehlt, simuliert.
     *
     * @return array{array<array-key, mixed>|null, list<string>, bool}
     */
    private static function current(TransitionRound $round, string $point): array
    {
        return match ($point) {
            'schedule' => self::schedule($round),
            'school_model' => [[$round->divisions, $round->level_subjects, $round->levels], [], false],
            'mail_server' => self::mailServer($round),
            default => self::person($round, self::CONTACTS[$point]),
        };
    }

    /** @return array{array<string, string|null>, list<string>, bool} */
    private static function schedule(TransitionRound $round): array
    {
        // das Schuljahr gehört dazu: Die Termine gelten für diesen Jahrgang
        $dates = ['school_year_start' => (string) $round->school_year_start];
        $missing = [];
        foreach ([...RoundSchedule::FIELDS, ...RoundSchedule::DEADLINES] as $field => $label) {
            $value = $round->getAttribute($field);
            $dates[$field] = $value instanceof Carbon ? $value->toDateString() : null;
            if ($dates[$field] === null && ! in_array($field, RoundSchedule::OPTIONAL, true)) {
                $missing[] = $label;
            }
        }

        return [$dates, $missing, false];
    }

    /** @return array{array<int, string|null>|null, list<string>, bool} */
    private static function person(TransitionRound $round, string $role): array
    {
        $user = self::contact($round, $role);
        if ($user === null) {
            return [null, [$round->getAttribute($role.'_contact_id') === null ? 'Person wählen' : 'Das Konto der gewählten Person ist nicht mehr aktiv; bitte neu wählen'], false];
        }

        return [[$user->id, $user->name, $user->email, $round->getAttribute($role.'_contact_function'), $round->getAttribute($role.'_contact_phone')], [], false];
    }

    /**
     * Erfüllt mit einer Standard-Verbindung, die versendet (aktiv und mit Testmail geprüft); wo simuliert werden darf
     * ({@see simulationAllowed()}), auch mit simulierter Testmail.
     *
     * @return array{array<array-key, mixed>|null, list<string>, bool}
     */
    private static function mailServer(TransitionRound $round): array
    {
        $active = MailRouting::activeConnection();
        $simulated = $active === null && $round->mail_test_simulated_at !== null && self::simulationAllowed();
        if ($active === null && ! $simulated) {
            // fest über die Server-Einstellung: Es gibt weder Verbindung noch Testmail
            $missing = MailConnections::locked() && ! self::simulationAllowed()
                ? 'Mail-Verbindung mit Testmail. Der Versand ist fest über die Server-Einstellung vorgegeben: Zuerst diese aufheben lassen (Betrieb, EDUKSX_MAIL_ENVIRONMENT=false), dann unter Administration › Mail - Kommunikation eine Verbindung einrichten und mit einer Testmail prüfen'
                : 'Mail-Verbindung als Standard einrichten und mit einer Testmail prüfen';

            return [null, [$missing], false];
        }
        $connection = $active ?? RegistrySettings::defaultConnection();

        return [[
            $simulated ? 'simulated' : 'tested',
            $connection?->only(['id', 'provider', 'host', 'port', 'encryption', 'username', 'tenant_id', 'client_id', 'credentials', 'from_address', 'from_name', 'reply_to']),
        ], [], $simulated];
    }

    /** @param  array<array-key, mixed>  $data */
    private static function fingerprint(string $point, array $data): string
    {
        return hash_hmac('sha256', (string) json_encode([$point, $data], JSON_THROW_ON_ERROR), HashKey::get());
    }
}
