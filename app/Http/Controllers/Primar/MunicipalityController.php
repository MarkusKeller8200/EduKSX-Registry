<?php

namespace App\Http\Controllers\Primar;

use App\Access\AccountRights;
use App\Access\MunicipalityHistory;
use App\Access\PrimaryStaff;
use App\Access\RegistryAccounts;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Controller;
use App\Mail\Templates\MailSignatures;
use App\Mail\Templates\MailTemplates;
use App\Models\MunicipalityDelivery;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipalityLogo;
use App\Models\User;
use App\Standards\StandardRules;
use App\Support\Features;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Delivery\DeliveryReviews;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Process\TalkWaiver;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seite «Gemeinde» der Schulverwaltung einer Primarschulgemeinde (#159 Teil A): Angaben der Gemeinde nur lesend und
 * die Personen der eigenen Gemeinde mit Stand. Primar-Admin (primary_staff.manage, frischer zweiter Faktor an der
 * Route): neue Person, bearbeiten ohne E-Mail, Passwort zurücksetzen. Die Gemeinde kommt immer aus dem eigenen Konto
 * (MunicipalityDeliveries::municipalityOf), nie aus der Anfrage; fremde Personen ergeben 404 (Auflage 432).
 * Telefon direkt, «Ansprechperson für» und Notiz sieht nur die eigene Gemeinde (Auflage 430).
 */
class MunicipalityController extends Controller
{
    public function __construct(private readonly PrimaryStaff $staff) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        $people = $municipality === null ? collect() : AccountRights::primaryOffices()
            ->where('sending_municipality_id', $municipality->id)->with('primaryProfile')->orderBy('name')->get();

        $canManage = $municipality !== null && $user->isPrimaryOfficeAdmin() && AccountRights::has($user, 'primary_staff.manage');

        return Inertia::render('primar/gemeinde', [
            'municipality' => $municipality === null ? null : [
                'name' => $municipality->name,
                'domain' => $municipality->domain,
                'contact_email' => $municipality->contact_email,
                'contact_phone' => $municipality->contact_phone,
                // Mail-Signatur (#315): Mails an Klassenlehrpersonen und Eltern dieser Gemeinde
                'mail_signature' => $municipality->mail_signature,
                'secondary_signature' => MailTemplates::secondarySignature(),
                'signature_max' => MailSignatures::MAX,
                // Verzicht auf das Übertrittsgespräch (#879); wirkt nur, wenn die Sekundarschule Deepsign ohne Papier gelten lässt
                'talk_waiver_allowed' => $municipality->talk_waiver_allowed,
                'talk_waiver_ready' => TalkWaiver::ready(),
                // Logos für Briefe und Mail-Signatur (#812)
                'logos' => SendingMunicipalityLogo::describe($municipality->id, route('primar.gemeinde', absolute: false)),
            ],
            'people' => $people->map(function (User $person) use ($user, $canManage): array {
                $profile = $person->primaryProfile;

                return [
                    'id' => $person->id,
                    'name' => $person->name,
                    'email' => $person->email,
                    'given_name' => $profile?->given_name,
                    'family_name' => $profile?->family_name,
                    'function_title' => $profile?->function_title,
                    'contact_for' => $profile?->contact_for,
                    'phone_direct' => $profile?->phone_direct,
                    'note' => $profile?->note,
                    'lock_version' => $profile?->lock_version,
                    'admin' => $person->isPrimaryOfficeAdmin(),
                    'ident' => ! $person->is($user) && AccountRights::managedInIdent($person),
                    'status' => self::status($person),
                    'self' => $person->is($user),
                    // vor dem Zurücksetzen angeben, wie die Anfrage geprüft wurde (ZF11)
                    'check_required' => $canManage && ! $person->is($user) && RegistryAccounts::needsRequestCheck($person),
                ];
            })->values()->all(),
            // Schulhäuser und Klassen je offener Einschulung (#180)
            'rounds' => MunicipalityDeliveries::grantedTo($user)
                ->map(fn (MunicipalityDelivery $d): array => [
                    'name' => $d->round->name, 'classes_url' => route('primar.klassen', $d->round, false),
                ])->values()->all(),
            // Register «Lernende» und «Personal» (#1031, RS12): nur laufende Lieferungen; null = ausgeschaltet
            'lists' => Features::deliveryLists() ? MunicipalityDeliveries::grantedTo($user)->filter(DeliveredState::readable(...))
                ->map(fn (MunicipalityDelivery $d): array => ['id' => $d->transition_round_id, 'name' => $d->round->name, 'classes' => [], 'rights' => DeliveryReviews::rights($user, $d), 'releasable' => DeliveryReviews::available()])->values()->all() : null,
            'can_manage' => $canManage,
            // Verlauf der Änderungen (#918, Auflage 2403): nur wer Personen verwalten darf, erst auf Abruf
            'history' => Inertia::optional(fn (): ?array => $canManage ? MunicipalityHistory::of($municipality) : null),
            'checks' => $canManage ? UserController::requestChecks() : [],
            'pending_days' => PrimaryStaff::PENDING_DAYS,
        ]);
    }

    /**
     * Mail-Signatur der eigenen Gemeinde (#315): nur Primar-Admin (Route), Gemeinde aus dem eigenen Konto, Historie über
     * RecordsDataChanges; im Sicherheitsprotokoll nur, dass sie geändert wurde, nie der Inhalt.
     */
    public function updateSignature(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        if ($municipality === null || ! $user->isPrimaryOfficeAdmin()) {
            abort(403);
        }
        $request->validate(
            ['signature' => ['nullable', 'string', 'max:'.MailSignatures::MAX]],
            ['signature.max' => 'Die Signatur ist zu lang (höchstens '.MailSignatures::MAX.' Zeichen).'],
        );
        $signature = MailSignatures::clean($request->string('signature')->toString());
        // Auflage 1203: keine Links in Mails der Sek, auch nicht über die Signatur der Gemeinde
        if ($signature !== null && MailTemplates::containsUrl($signature)) {
            throw ValidationException::withMessages(['signature' => StandardRules::URL_MESSAGE]);
        }
        if ($signature === $municipality->mail_signature) {
            return back()->with('status', 'Keine Änderung.');
        }
        $municipality->forceFill(['mail_signature' => $signature])->save();
        SecurityLog::record('municipality.mail_signature_changed', $municipality->organization_id, [
            'municipality_id' => $municipality->id, 'cleared' => $signature === null,
        ], actor: new Actor('user', $user->id));

        return back()->with('status', $signature === null ? 'Signatur entfernt; Mails tragen die Signatur der Sekundarschule.' : 'Signatur gespeichert.');
    }

    /** Verzicht auf das Übertrittsgespräch zulassen oder nicht (#879, U135): nur Primar-Admin, nur die eigene Gemeinde. */
    public function updateTalkWaiver(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        if ($municipality === null || ! $user->isPrimaryOfficeAdmin()) {
            abort(403);
        }
        $request->validate(['allowed' => ['required', 'boolean']], ['allowed.*' => 'Bitte Ja oder Nein wählen.']);
        $allowed = $request->boolean('allowed');
        if ($allowed === $municipality->talk_waiver_allowed) {
            return back()->with('status', 'Keine Änderung.');
        }
        $municipality->forceFill(['talk_waiver_allowed' => $allowed])->save();
        SecurityLog::record('municipality.talk_waiver_changed', $municipality->organization_id, [
            'municipality_id' => $municipality->id, 'allowed' => $allowed,
        ], actor: new Actor('user', $user->id));

        return back()->with('status', $allowed
            ? 'Gespeichert. Klassenlehrpersonen können «Kein Gespräch gewünscht» wählen.'
            : 'Gespeichert. Jedes Formular braucht ein Gespräch. Abgeschlossene Formulare bleiben unverändert.');
    }

    /** Musterbrief mit dem gespeicherten Logo (#907): erfundene Angaben, für alle Personen der eigenen Gemeinde. */
    public function sampleLetter(Request $request, ParentLetterPdf $letter): HttpResponse
    {
        $municipality = MunicipalityDeliveries::municipalityOf($this->user($request)) ?? abort(403);

        return FormPdf::download($letter->exampleBytes($municipality), 'musterbrief.pdf');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $this->staff->create($this->user($request), $data);

        return back()->with('status', 'Person erfasst. Sie wartet auf die Bestätigung durch die Sekundarschule.');
    }

    public function update(Request $request, string $person): RedirectResponse
    {
        $actor = $this->user($request);
        $target = $this->person($actor, $person);   // zuerst die eigene Gemeinde, dann die Eingaben
        $data = $this->validated($request, false);
        $this->staff->update($actor, $target, $data, $request->input('lock_version'));

        return back()->with('status', 'Angaben gespeichert.');
    }

    public function resetPassword(Request $request, string $person): RedirectResponse
    {
        $actor = $this->user($request);
        $target = $this->person($actor, $person);
        $this->staff->resetPassword($actor, $target, UserController::requestCheck($request));

        return back()->with('status', 'Passwort zurückgesetzt. '.$target->name.' erhält einen Link per E-Mail.');
    }

    /** Status je Person wie auf «Schulgemeinde». */
    public static function status(User $person): string
    {
        if (PrimaryStaff::isPending($person)) {
            return 'pending';
        }
        if (! $person->isActive()) {
            return $person->primary_access_paused_at !== null ? 'paused' : 'disabled';
        }

        if ($person->isUnconfirmed()) {
            return 'unconfirmed';
        }

        return $person->last_login_on === null ? 'invited' : 'active';
    }

    /** Person der eigenen Gemeinde, sonst 404 (BOLA, Auflage 432). */
    private function person(User $actor, string $id): User
    {
        $municipality = $this->staff->municipalityOfAdmin($actor);

        return AccountRights::primaryOffices()
            ->where('sending_municipality_id', $municipality->id)->whereKey($id)->firstOrFail();
    }

    /** @return array<string, string|null> */
    private function validated(Request $request, bool $withEmail): array
    {
        $rules = [
            'given_name' => ['required', 'string', 'max:60'],
            'family_name' => ['required', 'string', 'max:59'],
            'function_title' => ['nullable', 'string', 'max:80'],
            'contact_for' => ['nullable', 'string', 'max:200'],
            'phone_direct' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\/.\-]{3,40}$/'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
        if ($withEmail) {
            $rules['email'] = ['required', 'string', 'email:rfc', 'max:254'];
        }
        /** @var array<string, string|null> $data */
        $data = $request->validate($rules, [
            'given_name.required' => 'Bitte den Vornamen angeben.',
            'family_name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            'phone_direct.regex' => 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.',
            'note.max' => 'Die Notiz ist zu lang (höchstens 200 Zeichen).',
        ]);
        $length = mb_strlen(trim((string) ($data['given_name'] ?? ''))) + mb_strlen(trim((string) ($data['family_name'] ?? '')));
        if ($length > 119) {
            throw ValidationException::withMessages(['family_name' => 'Vorname und Name zusammen höchstens 119 Zeichen.']);
        }

        return array_intersect_key($data, array_flip([...PrimaryOfficeProfile::EDITABLE, 'email']));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
