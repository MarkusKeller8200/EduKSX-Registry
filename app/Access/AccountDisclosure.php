<?php

namespace App\Access;

use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReopening;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Data\Purposes;
use App\Models\DeliveryReviewGrant;
use App\Models\LegalBasis;
use App\Models\PlanningConfirmation;
use App\Models\PrimaryOfficeProfile;
use App\Models\RoleRequest;
use App\Models\RoundLegalBasis;
use App\Models\SecondarySchoolHouseHead;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\DisclosureSections;
use App\Transition\Calendar\ScheduleSubscriptions;
use App\Transition\Delivery\DeliveryReviews;
use App\Transition\Planning\PlanningChecklist;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Auskunft nach § 20 IDG zum Konto einer mitarbeitenden Person, auch wenn es gesperrt oder ersetzt ist (#486, Auflagen 1460, 1474,
 * 1489). Feste Feldliste, nie `toArray()`; nur Angaben zum Konto selbst: andere Personen heissen «eine andere Person»,
 * andere Konten «ein anderes Konto». Neue Spalten an `users` gehören hierher oder begründet nach {@see NOT_DISCLOSED}.
 *
 * @phpstan-import-type Section from DisclosureSections
 */
final class AccountDisclosure
{
    /** Spalten von `users`, deren Wert nicht in der Auskunft steht, mit Grund. */
    public const NOT_DISCLOSED = [
        'id' => 'interne Kennung ohne Aussage zur Person',
        'organization_id' => 'gleich für alle Konten dieser Installation',
        'sending_municipality_id' => 'steht als Name der Schulgemeinde bei der Rolle',
        'password' => 'nur als «gesetzt»: Prüfwert der Anmeldung',
        'two_factor_secret' => 'Geheimnis der Anmeldung; die Einrichtung steht als Datum',
        'two_factor_recovery_codes' => 'Geheimnis der Anmeldung',
        'two_factor_last_step' => 'Zeitschritt des letzten Codes, nur gegen dessen Wiederverwendung; genannt wird die letzte Anmeldung',
        'created_by_id' => 'andere Person; steht als «eine andere Person»',
        'deletion_requested_by_id' => 'andere Person; steht als «eine andere Person»',
        'reopening_requested_by_id' => 'andere Person; steht als «eine andere Person»',
        'locked_by_id' => 'andere Person; steht als «eine andere Person»',
        'emergency_no' => 'Notfallkonten gehören keiner Person',
        'is_test_persona' => 'Testkonten gehören keiner Person',
    ];

    private const SECURITY = '§ 7 IDG (Informationssicherheit)';

    /** Für die betroffene Person verständlich, inhaltlich wie {@see Purposes}: Zweck, Grundlage und Aufbewahrung (Fristen sind Vorschläge). */
    private const PURPOSES = [
        'account' => ['Anmeldung bei der Registry und Zuordnung Ihrer Rechte.', '§ 7 IDG (Informationssicherheit), § 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis das Konto gelöscht wird. Ungenutzte Konten werden gesperrt. Konten der Schulverwaltung löscht die Schule erst nach einer Prüfung, Konten der Primarschulgemeinden werden 12 Monate nach der letzten Anmeldung gelöscht, unbestätigte ohne Anmeldung nach 30 Tagen. Konten abgebender Klassenlehrpersonen und jene der Leitungen, die mit einem Zugang über EduKSX-Ident entstanden sind, werden ohne Zugang 30 Tage nach der letzten Anmeldung gelöscht, ein dabei ersetztes Konto 30 Tage nach der Sperre.'],
        'lock' => ['Verhindern, dass ein nicht mehr benötigtes Konto offen bleibt, und nachvollziehen, warum es gesperrt ist und wie es sich wieder öffnen lässt; mit einer Funktion nur für den Halt allein dessen Seiten offen lassen.', self::SECURITY, 'Die Frist bis zu ihrem Ablauf, zu Ihrer nächsten Anmeldung mit einer Funktion der Schulverwaltung oder zum Ende der Zuordnung der Schule zu EduKSX-Ident, Zahl der Öffnungen und Ruhetage bis zu Ihrer nächsten Anmeldung über EduKSX-Ident mit einer Funktion der Schulverwaltung, spätestens 12 Monate nach dem Ende dieser Zuordnung oder mit dem Konto, Anträge bis zum Entscheid, höchstens 7 Tage, der Beginn der Anmeldungen nur für den Halt bis zur nächsten Anmeldung mit einer Funktion der Schulverwaltung, zur Sperre oder zum Ende der Zuordnung, alles andere bis zum Öffnen oder Löschen des Kontos.'],
        'profile' => ['Kontakt zwischen der Primarschulgemeinde und der Sekundarschule beim Übertritt.', '§ 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis das Konto gelöscht wird; unbestätigte Personen ohne Anmeldung nach 30 Tagen, samt Konto.'],
        'house' => ['Anfragen zu Zweitgesprächen an die zuständige Schulleitung weiterleiten.', '§ 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis die Zuordnung endet, spätestens mit dem Konto.'],
        'links' => ['Anmeldung über EduKSX-Ident.', '§ 7 IDG (Informationssicherheit), § 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis die Verknüpfung gelöst wird, spätestens mit dem Konto.'],
        'absence' => ['Den Zugang ruhen lassen, wenn EduKSX-Ident das Konto oder die Funktion nicht mehr bestätigt.', self::SECURITY, 'Bis EduKSX-Ident die Person wieder bestätigt oder die Schule entscheidet, spätestens mit dem Konto.'],
        'blocks' => ['Verhindern, dass sich eine falsche Person mit dem Konto verknüpft oder ein zweites Konto entsteht.', self::SECURITY, 'Bis zur neuen Verknüpfung, der Prüfwert höchstens 12 Monate, spätestens mit dem Konto.'],
        'requests' => ['Ihre Anmeldung dem richtigen Konto zuordnen.', self::SECURITY, 'Bis zur neuen Verknüpfung, höchstens 7 Tage.'],
        'planning' => ['Verantwortliche Personen je Einschulung benennen und die Planung vor dem Eröffnen sowie die Freigabe der Rechtsgrundlagen nachweisen; Funktion und Telefon erscheinen in Briefen an Primarschulen.', '§ 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis 30 Tage nach dem Stichtag der Einschulung, spätestens mit dem Konto.'],
        'factor_resets' => ['Einen verlorenen zweiten Faktor sicher ersetzen.', self::SECURITY, 'Anträge höchstens 7 Tage, abgeschlossene Vorgänge 30 Tage, der letzte bis zum neuen zweiten Faktor, spätestens mit dem Konto.'],
        'restriction' => ['Ihr Konto nicht löschen, solange seine Bearbeitung eingeschränkt ist.', '§ 8 IDG (gesetzliche Aufgabe der Schule)', '30 Tage nach dem Ende der Einschränkung, spätestens mit dem Konto.'],
        'functions' => ['Rechte vergeben und nachweisen, wer wann welche hatte.', self::SECURITY, '5 Jahre nach dem Ende der Funktion oder der Ablehnung.'],
        'transition_access' => ['Zugang zum Übertritt über EduKSX-Ident, als Leitung der Schulverwaltung oder als Klassenlehrperson.', '§ 8 IDG (gesetzliche Aufgabe der Schule)', 'Bis der Zugang endet, längstens bis zum Enddatum oder zum Abschluss der Einschulung.'],
        'delivery_reviews' => ['Geschützte Angaben der eigenen Lieferung nur mit Zustimmung einer zweiten Person zeigen.', self::SECURITY, '1 Jahr nach dem Ende, spätestens mit dem Konto oder der Einschulung.'],
        'role_requests' => ['Erweiterte Rechte nur mit Zustimmung einer zweiten Person vergeben.', self::SECURITY, '1 Jahr nach dem Entscheid, spätestens mit dem Konto.'],
    ];

    private const SOMEONE = 'eine andere Person';

    /** `decided_by_id`, wenn der Core einen offenen Antrag verfallen lässt (Core 0.22.0, `RequestExpiry`); niemand hat entschieden. */
    private const REQUEST_EXPIRED = 'system:request_expired';

    /** Weshalb es zu diesem Konto keine Auskunft auf diesem Weg gibt; null = möglich. */
    public static function blockReason(User $actor, User $target): ?string
    {
        return match (true) {
            $actor->is($target) => 'Auskunft zum eigenen Konto gibt eine andere Person der Administration.',
            $target->is_test_persona || $target->isEmergency() => 'Dieses Konto gehört keiner Person.',
            default => null,
        };
    }

    /** @return list<Section> nur Gruppen mit Angaben */
    public static function of(User $user): array
    {
        return array_values(array_filter([
            self::section('account', 'Konto', [self::account($user)]),
            self::section('lock', 'Sperre, Fristen und offene Anträge', [self::lock($user)]),
            self::section('profile', 'Angaben zur Schulverwaltung der Primarschulgemeinde', [self::profile($user)]),
            self::section('house', 'Leitung von Schulhäusern', self::houses($user)),
            self::section('links', 'Verknüpfung mit EduKSX-Ident', self::links($user)),
            self::section('absence', 'Vermerk aus dem Bestandsabgleich mit EduKSX-Ident', self::marks($user)),
            self::section('blocks', 'Gelöste Verknüpfung', self::blocks($user)),
            self::section('requests', 'Anfrage zur Zuordnung der Anmeldung', self::linkRequests($user)),
            self::section('planning', 'Planung der Einschulungen', self::planning($user)),
            self::section('factor_resets', 'Zurücksetzen des zweiten Faktors', self::factorResets($user)),
            self::section('restriction', 'Eingeschränkte Bearbeitung', array_map(fn (array $period): array => [
                'Eingeschränkt seit' => self::time($period['from']), 'Aufgehoben am' => self::time($period['to'])], RestrictionHold::periodsOf(RestrictionHold::ACCOUNTS, $user->id))),
            self::section('functions', 'Funktionen', self::functions($user)),
            self::section('transition_access', 'Zugang zum Übertritt über EduKSX-Ident', self::transitionAccess($user)),
            self::section('role_requests', 'Rollenanträge', self::roleRequests($user)),
            self::section('delivery_reviews', 'Freigaben geschützter Angaben der Lieferung', self::deliveryReviews($user)),
        ], fn (?array $section): bool => $section !== null));
    }

    /**
     * @param  list<array<string, string|null>>  $entries
     * @return Section|null
     */
    private static function section(string $key, string $title, array $entries): ?array
    {
        return DisclosureSections::make($key, $title, self::PURPOSES[$key], $entries);
    }

    /**
     * Bindungen der Leitung und der Lehrperson, dazu offene Einladungen an die Adresse dieses Kontos (#510, Auflage 1542).
     *
     * @return list<array<string, string|null>>
     */
    private static function transitionAccess(User $user): array
    {
        $rows = [];
        foreach (TransitionLeadInvitation::query()->with('municipality.municipality')->orderBy('created_at')->get() as $invitation) {
            // verschlüsselt gespeichert: Vergleichen geht nur nach dem Lesen; es sind höchstens drei je Gemeinde
            if ($invitation->email !== mb_strtolower($user->email)) {
                if ($invitation->replaces_user_id === $user->id) {
                    // die Adresse nicht nennen: Bei einer falschen Angabe wäre es die einer anderen Person
                    $rows[] = ['Einladung' => 'als bisheriges Konto der eingeladenen Leitung genannt', 'Schulgemeinde' => $invitation->municipality->municipality->name, 'Gilt bis' => self::time($invitation->expires_at)];
                }
            } else {
                $rows[] = ['Einladung' => 'Leitung der Schulverwaltung', 'Schulgemeinde' => $invitation->municipality->municipality->name, 'E-Mail-Adresse' => $invitation->email,
                    'Eingeladen am' => self::time($invitation->created_at), 'Gilt bis' => self::time($invitation->expires_at), 'Versendete Codes' => (string) $invitation->codes_sent];
            }
        }
        foreach (TransitionLeadBinding::query()->where('user_id', $user->id)->with('municipality.municipality')->orderBy('created_at')->get() as $lead) {
            $rows[] = ['Zugang' => 'Leitung der Schulverwaltung', 'Schulgemeinde' => $lead->municipality?->municipality->name] + self::binding($lead);
        }
        foreach (TransitionAssignmentBinding::query()->where('user_id', $user->id)->with('transitionClass.school')->orderBy('created_at')->get() as $binding) {
            $class = $binding->transitionClass;
            $rows[] = ['Zugang' => 'Klassenlehrperson', 'Klasse' => $class->name.' ('.$class->school->name.')'] + self::binding($binding);
        }

        return $rows;
    }

    /** @return array<string, string|null> */
    private static function binding(TransitionLeadBinding|TransitionAssignmentBinding $binding): array
    {
        return [
            'Seit' => self::time($binding->created_at),
            'Gilt bis' => self::date($binding->ends_on),
            'Gesperrt nach dem Zurückspielen einer Sicherung seit' => self::time($binding->held_at),
            'Kennung des Zugangs bei EduKSX-Ident' => $binding->assignment_id,
        ];
    }

    /** @return array<string, string|null> */
    private static function account(User $user): array
    {
        return [
            'Name' => $user->name,
            'E-Mail-Adresse' => $user->email,
            'Rolle' => AccountRights::label($user).($user->isPrimaryOffice() && $user->municipality !== null ? ' – '.$user->municipality->name : ''),
            'Gespeicherte Rolle' => User::ROLE_LABELS[$user->role] ?? $user->role,
            'Rolle geändert am' => self::time($user->role_changed_at),
            'Zusatzrolle «Auskunft» seit' => self::time($user->subject_access_at),
            'Erweiterte Rechte verloren oder Verknüpfung gelöst am' => self::time($user->protected_at),
            'Angelegt am' => self::time($user->created_at),
            'Ohne eigenes Passwort seit' => self::time($user->ident_only_at),
            'Angelegt durch' => $user->isIdentOnly() ? 'erste Anmeldung über EduKSX-Ident' : ($user->created_by_id !== null ? self::SOMEONE : null),
            'Bestätigung der E-Mail-Adresse steht aus seit' => self::time($user->email_unconfirmed_since),
            'Bisherige E-Mail-Adresse, bis die neue bestätigt ist' => $user->confirmed_email,
            'E-Mail-Adresse zuletzt geändert' => self::time($user->email_changed_at),
            'Passwort zuletzt über einen Link oder durch eine andere Person gesetzt' => self::time($user->password_set_by_other_at),
            'Zuletzt geändert am' => self::time($user->updated_at),
            'Letzte Anmeldung am' => self::date($user->last_login_on) ?? 'noch nie',
            'Erster Zugang im Übertritt über EduKSX-Ident am' => self::date($user->transition_linked_on),
            'Passwort' => $user->isIdentOnly() ? 'keines, Anmeldung nur über EduKSX-Ident' : 'gesetzt (nur als Prüfwert gespeichert)',
            'Zweiter Faktor eingerichtet am' => self::time($user->two_factor_confirmed_at),
            'Kalenderabo des Terminplans seit' => self::time(ScheduleSubscriptions::of($user)?->created_at),
            'Offene Sitzungen' => (string) DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->count(),
        ];
    }

    /** @return array<string, string|null> */
    private static function lock(User $user): array
    {
        return [
            'Zugang ruht nach dem Bestandsabgleich' => IdentAbsence::pauses($user) ? 'ja' : null,
            'Gesperrt seit' => self::time($user->disabled_at),
            'Grund der Sperre' => $user->isActive() ? null : match ($user->lock_reason) {
                IdentReturn::ROLE_ENDED => 'Funktion in EduKSX-Ident entfallen',
                IdentReturn::UNUSED => '12 Monate ohne Anmeldung',
                IdentReturn::NOT_RETURNED => 'nach dem Öffnen nicht rechtzeitig angemeldet',
                IdentReturn::REPLACED => 'durch ein neues Konto ersetzt',
                default => match (true) {
                    $user->lock_cause !== null => 'von der Schule gesperrt: '.RegistryAccounts::causeLabel($user),
                    $user->ident_locked_at !== null => 'von EduKSX-Ident gesperrt',
                    default => 'von der Schule gesperrt oder nach einer Meldung aus EduKSX-Ident',
                },
            },
            'Von EduKSX-Ident gesperrt seit' => self::time($user->ident_locked_at),
            'Gesperrt durch' => $user->locked_by_id !== null ? self::SOMEONE : null,
            'Zugang der Primarschule endet am' => self::date($user->primary_access_ends_on),
            'Danach wird der Zugang' => match ($user->primary_access_end) {
                'pause' => 'ausgesetzt',
                'delete' => 'gelöscht',
                default => null,
            },
            'Zugang ausgesetzt seit' => self::time($user->primary_access_paused_at),
            'Meldung aus EduKSX-Ident' => match ($user->ident_held) {
                IdentHeld::DELETE => 'Konto gelöscht',
                null => null,
                default => 'Konto gesperrt',
            },
            'Gemeldet am' => self::time($user->ident_held_at),
            'Ende der Zugehörigkeit gemeldet am' => self::time($user->ident_ended_at),
            'Zugang ruhte vor der Sperre seit' => self::time($user->ident_rested_at),
            'Nach einer Löschmeldung behalten am' => self::time($user->ident_kept_at),
            'Grund zum Behalten' => $user->ident_kept_reason !== null ? AccountErasure::KEEP_REASONS[$user->ident_kept_reason] ?? $user->ident_kept_reason : null,
            'Gilt als Konto mit erweiterten Rechten bis' => self::time($user->protected_until),
            'Anmeldung mit einer Funktion der Schulverwaltung nötig bis' => self::date($user->ident_login_due_on),
            'Nur noch mit einer Funktion für den Halt angemeldet, nur dessen Seiten offen, seit' => self::date($user->ident_hold_only_on),
            'Tage, an denen diese Frist ruhte' => $user->ident_login_paused_days > 0 ? (string) $user->ident_login_paused_days : null,
            'Letzter gezählter Ruhetag' => self::date($user->ident_login_paused_on),
            'Von Hand mit Frist geöffnet seit der letzten Anmeldung über EduKSX-Ident mit einer Funktion der Schulverwaltung' => $user->ident_reopened_count !== null ? $user->ident_reopened_count.'-mal' : null,
            'Letztes Öffnen von Hand' => $user->ident_last_reopening ? 'gebraucht' : null,
            'Öffnen nach Prüfung' => $user->ident_reviewed_reopening ? 'gebraucht' : null,
            'Öffnen nach Prüfung beantragt am' => self::time($user->reopening_requested_at),
            'Öffnen beantragt durch' => $user->reopening_requested_at !== null ? self::SOMEONE : null,
            'Grund des Antrags auf Öffnen' => $user->reopening_reason !== null ? IdentReopening::REASONS[$user->reopening_reason] : null,
            'Löschung beantragt am' => self::time($user->deletion_requested_at),
            'Löschung beantragt durch' => $user->deletion_requested_at !== null ? self::SOMEONE : null,
            'Geschäftsnummer der Löschung' => $user->deletion_reference,
            'Löschung ohne Wartezeit beantragt' => $user->deletion_learner ? 'ja, als Konto einer lernenden Person' : null,
        ];
    }

    /** @return array<string, string|null> */
    private static function profile(User $user): array
    {
        $profile = PrimaryOfficeProfile::query()->where('user_id', $user->id)->first();

        return $profile === null ? [] : [
            'Vorname' => $profile->given_name,
            'Name' => $profile->family_name,
            'Funktion' => $profile->function_title,
            'Zuständig für' => $profile->contact_for,
            'Telefon direkt' => $profile->phone_direct,
            'Notiz' => $profile->note,
            'Beantragt durch' => $profile->requested_by_id !== null ? self::SOMEONE : null,
            'Bestätigt am' => self::time($profile->confirmed_at),
            'Bestätigt durch' => $profile->confirmed_by_id !== null ? self::SOMEONE : null,
        ];
    }

    /** @return list<array<string, string|null>> */
    private static function houses(User $user): array
    {
        return array_values(SecondarySchoolHouseHead::query()->with('house')->where('user_id', $user->id)->orderBy('created_at')->get()
            ->map(fn (SecondarySchoolHouseHead $head): array => ['Schulhaus' => $head->house->name, 'Seit' => self::time($head->created_at)])->all());
    }

    /** @return list<array<string, string|null>> */
    private static function planning(User $user): array
    {
        $entries = [];
        $rounds = TransitionRound::query()->withTrashed()
            ->where(fn ($q) => $q->where('administration_contact_id', $user->id)->orWhere('technology_contact_id', $user->id))
            ->orderBy('school_year_start')->get();
        foreach ($rounds as $round) {
            foreach (['administration' => 'Administration', 'technology' => 'Technik'] as $role => $label) {
                if ($round->getAttribute($role.'_contact_id') === $user->id) {
                    $entries[] = [
                        'Einschulung' => $round->name,
                        'Verantwortlich für' => $label,
                        'Funktion' => $round->getAttribute($role.'_contact_function'),
                        'Telefon' => $round->getAttribute($role.'_contact_phone'),
                    ];
                }
            }
        }
        $confirmations = PlanningConfirmation::query()->where('confirmed_by_id', $user->id)->orderBy('confirmed_at')->get();
        $names = TransitionRound::query()->withTrashed()->whereKey($confirmations->pluck('transition_round_id'))->pluck('name', 'id');
        foreach ($confirmations as $confirmation) {
            $entries[] = [
                'Einschulung' => (string) ($names[$confirmation->transition_round_id] ?? ''),
                'Bestätigt' => PlanningChecklist::POINTS[$confirmation->point] ?? $confirmation->point,
                'Bestätigt am' => self::time($confirmation->confirmed_at),
            ];
        }
        $releases = RoundLegalBasis::query()->where('released_by_id', $user->id)->orderBy('released_at')->get();
        $names = TransitionRound::query()->withTrashed()->whereKey($releases->pluck('transition_round_id'))->pluck('name', 'id');
        foreach ($releases as $release) {
            $entries[] = [
                'Einschulung' => (string) ($names[$release->transition_round_id] ?? ''),
                'Rechtsgrundlagen freigegeben' => $release->label,
                'Freigegeben am' => self::time($release->released_at),
            ];
        }
        foreach (LegalBasis::query()->where(fn ($q) => $q->where('created_by_id', $user->id)->orWhere('updated_by_id', $user->id))->orderBy('created_at')->get() as $basis) {
            $entries[] = [
                'Rechtsgrundlagen, eigene Fassung' => $basis->label,
                'Angelegt oder geändert' => self::time($basis->updated_by_id === $user->id ? $basis->updated_at : $basis->created_at),
            ];
        }

        return $entries;
    }

    /** @return list<array<string, string|null>> */
    private static function links(User $user): array
    {
        return array_map(fn (array $link): array => ['Aussteller' => $link['issuer'], 'Kennung der Person bei EduKSX-Ident' => $link['subject'], 'Verknüpft am' => self::date($link['linked_at'])], IdentLinks::of($user));
    }

    /** @return list<array<string, string|null>> */
    private static function marks(User $user): array
    {
        return array_values(DB::table('ident_reconciliation_marks')->where('account_id', $user->id)->orderBy('created_at')->get(['status', 'first_seen_at', 'created_at', 'updated_at'])
            ->map(fn (object $mark): array => [
                'Status' => match ((string) $mark->status) {
                    'unknown' => 'in EduKSX-Ident nicht gefunden',
                    'removed' => 'Zugehörigkeit zur Schule beendet',
                    'unassigned' => 'keine Funktion in der Registry mehr',
                    default => (string) $mark->status,
                },
                // der Core speichert diese Zeiten in UTC; `first_seen_at` beginnt mit jeder neuen Bestätigung von vorn
                'Festgestellt am' => self::utc($mark->created_at),
                'Bestätigung läuft seit' => self::utc($mark->first_seen_at),
                'Zuletzt geändert am' => self::utc($mark->updated_at),
            ])->all());
    }

    /** @return list<array<string, string|null>> */
    private static function blocks(User $user): array
    {
        return array_map(fn (array $block): array => [
            'Aussteller' => $block['issuer'],
            'Gelöst oder gesperrt am' => self::time($block['blocked_at']),
            'Freigegeben, die Zuordnung wird geklärt, bis' => self::time($block['released_until']),
            'Zuordnung ungeklärt' => $block['unclear'] ? 'ja' : null,
            'Prüfwert der gelösten Kennung gespeichert bis' => self::time($block['identity_until']),
        ], IdentityLinks::blocksOf($user->id));
    }

    /**
     * Ohne Code, Prüfwerte und Angaben zum anderen Konto (1463).
     *
     * @return list<array<string, string|null>>
     */
    private static function linkRequests(User $user): array
    {
        $decision = IdentReplacement::decision($user);
        $awaited = IdentReplacement::awaitedUntil($user);

        return array_values(array_filter([
            $decision === null ? [] : [
                'Entscheid' => match ($decision['decision']) {
                    LinkRequests::NEW_ACCOUNT => 'ein neues Konto darf entstehen',
                    LinkRequests::ACCOUNT => 'das bisherige Konto ist bestätigt',
                    default => 'die Anmeldung gehört nicht zu diesem Konto',
                },
                'Gültig bis' => $decision['until'],
            ],
            $awaited === null ? [] : ['Entscheid' => 'dieses Konto ist für die Verknüpfung mit EduKSX-Ident freigegeben', 'Gültig bis' => $awaited],
        ]));
    }

    /** @return list<array<string, string|null>> */
    private static function functions(User $user): array
    {
        return array_values(DB::table('access_assignments')->where('actor', Assignment::PERSON)->where('subject', $user->id)->orderBy('created_at')
            ->get()
            ->map(fn (object $row): array => [
                'Funktion' => AccessFunctions::label((string) $row->function_role).(isset(((array) json_decode((string) $row->scopes, true))['transition']) ? ' (nur für eine Freigabe der Listen)' : ''),
                'Stand' => match ((string) $row->state) {
                    // verfallen gilt sofort, der tägliche Lauf hält es erst danach fest
                    Assignments::REQUESTED => self::fromUtc($row->created_at)->addDays(Assignments::REQUEST_DAYS)->isPast() ? 'verfallen' : 'beantragt',
                    Assignments::ACTIVE => match (true) {
                        $row->valid_until !== null && self::fromUtc($row->valid_until)->isPast() => 'abgelaufen',
                        $row->dormant_at !== null => 'ruht',
                        self::fromUtc($row->valid_from)->isFuture() => 'vergeben, gilt noch nicht',
                        default => 'gilt',
                    },
                    Assignments::SUSPENDED => 'ausgesetzt',
                    Assignments::REJECTED => $row->decided_by_id === self::REQUEST_EXPIRED ? 'verfallen' : 'abgelehnt',
                    Assignments::REVOKED => 'beendet',
                    default => (string) $row->state,
                },
                'Geltungsbereich' => self::scopes($row->scopes),
                'Beantragt am' => self::utc($row->created_at),
                'Entschieden am' => $row->decided_by_id === self::REQUEST_EXPIRED ? null : self::utc($row->decided_at),
                'Gilt ab' => self::utc($row->valid_from),
                'Gilt bis' => self::utc($row->valid_until),
                'Grundlage' => is_string($row->basis) ? $row->basis : null,
                'Ruht seit' => self::utc($row->dormant_at),
                'Grund des Ruhens' => match ($row->dormant_reason) {
                    null => null,
                    'linked' => 'Funktionen kommen aus EduKSX-Ident',
                    default => 'Umstellung der Rechte',
                },
                'Gilt wieder seit' => self::utc($row->resumed_at),
                'Stellvertretung' => $row->substitute_for !== null ? 'für '.self::SOMEONE : null,
                'Übertragen' => $row->delegated_from !== null ? 'von '.self::SOMEONE : null,
                'Überprüft am' => self::utc($row->reviewed_at),
                'Beendet am' => self::utc($row->ended_at),
            ])->all());
    }

    /** @return list<array<string, string|null>> */
    private static function deliveryReviews(User $user): array
    {
        return array_values(DeliveryReviewGrant::query()->where('user_id', $user->id)->orderBy('created_at')->get()
            ->map(fn (DeliveryReviewGrant $grant): array => [
                'Angaben' => DeliveryReviews::labels($grant->groups),
                'Beantragt am' => self::time($grant->created_at),
                'Beantragt durch' => self::SOMEONE,
                'Geschäftsnummer' => $grant->mandate_reference,
                'Stand' => match ($grant->status) {
                    'pending' => $grant->isOpen() ? 'offen' : 'verfallen',
                    'approved' => 'freigegeben',
                    'rejected' => 'abgelehnt',
                    'ended' => 'beendet',
                    default => 'verfallen',
                },
                'Entschieden am' => self::time($grant->decided_at),
                'Beendet am' => self::time($grant->ended_at),
            ])->all());
    }

    /** @return list<array<string, string|null>> */
    private static function roleRequests(User $user): array
    {
        return array_values(RoleRequest::query()->where('target_user_id', $user->id)->orderBy('created_at')->get()
            ->map(fn (RoleRequest $request): array => [
                'Beantragte Rolle' => User::ROLE_LABELS[$request->requested_role] ?? $request->requested_role,
                'Bisherige Rolle' => User::ROLE_LABELS[$request->previous_role] ?? $request->previous_role,
                'Beantragt am' => self::time($request->created_at),
                'Beantragt durch' => self::SOMEONE,
                'Geschäftsnummer' => $request->mandate_reference,
                'Stand' => match ($request->status) {
                    'pending' => $request->isOpen() ? 'offen' : 'verfallen',
                    'approved' => 'bestätigt',
                    'rejected' => 'abgelehnt',
                    default => 'verfallen',
                },
                'Entschieden am' => self::time($request->decided_at),
            ])->all());
    }

    /** @return list<array<string, string|null>> ohne die Prüfwerte von Link und Code */
    private static function factorResets(User $user): array
    {
        return array_values(FactorReset::query()->where('account_id', $user->id)->orderBy('created_at')->get()
            ->map(fn (FactorReset $reset): array => [
                'Begonnen am' => self::time($reset->created_at),
                'Beantragt durch' => $reset->requested_by_id !== null ? self::SOMEONE : 'den Betrieb auf dem Server',
                'Bestätigt durch' => $reset->confirmed_by_id !== null ? self::SOMEONE : null,
                'Zurückgesetzt am' => self::time($reset->reset_at),
                'Gültig bis' => self::time($reset->expires_at),
                'Fehlversuche' => $reset->attempts > 0 ? (string) $reset->attempts : null,
                'Stand' => match ($reset->status) {
                    'pending' => 'wartet auf Bestätigung',
                    'issued' => 'Link versendet',
                    'used' => 'neu eingerichtet',
                    'rejected' => 'abgelehnt oder zurückgezogen',
                    default => 'verfallen',
                },
            ])->all());
    }

    private static function date(mixed $at): ?string
    {
        return DisclosureSections::date($at);
    }

    private static function time(mixed $at): ?string
    {
        return DisclosureSections::time($at);
    }

    /** Die Zeiten der Zuweisungen speichert der Core in UTC. */
    private static function utc(mixed $at): ?string
    {
        return $at === null ? null : self::time(self::fromUtc($at));
    }

    private static function fromUtc(mixed $at): Carbon
    {
        return Carbon::parse(substr((string) $at, 0, 19), 'UTC');
    }

    private static function scopes(mixed $scopes): string
    {
        $types = array_keys((array) json_decode((string) $scopes, true));

        return $types === [] || $types === ['organization'] ? 'ganze Schule' : 'eingeschränkt: '.implode(', ', array_map(fn (int|string $type): string => match ($type) {
            'organization' => 'Schule', 'municipality' => 'Schulgemeinde', 'class' => 'Klasse', 'group' => 'Gruppe', 'level' => 'Stufe', 'site' => 'Schulhaus', default => (string) $type,
        }, $types));
    }
}
