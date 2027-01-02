<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Auth\TwoFactor;
use App\Documents\MunicipalityAgreement;
use App\Escola\Lists\EscolaLists;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Verwaltung\IdentOrganizationController;
use App\Http\Controllers\Verwaltung\MunicipalityListController;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityImage;
use App\Models\SendingMunicipalityLogo;
use App\Models\User;
use App\Support\Features;
use App\Support\MunicipalityDirectory;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportProfileAreas;
use App\Transition\Import\ImportStarter;
use App\Transition\Manual\MunicipalityClasses;
use App\Transition\Manual\MunicipalityPeople;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Primarschulgemeinden (AD15) (#44, Stories A12, A14; KONZEPT-ADMIN AD14, AD15, Auflage 97), seit #158
 * unter «Vorbereitung und Planung» › Schulgemeinde (/verwaltung/schulen; die Liste liefert
 * PrimaryOfficeController). Lesen und Schreiben mit `organizations.write` (admin und seit #158 die Schulverwaltung Sek).
 * Nur Funktionsadressen und Domain, Vereinbarung nur ja/nein mit Datum und Ablageort, Importprofil nur Spaltennamen
 * (eigene Unterseite). Historie über data_changes (Modell). Löschen nur ohne Schulen und Importe.
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly AccountAdministration $accounts) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('sending_municipalities', 'name')->where('organization_id', Organization::id())],
        ], ['name.unique' => 'Diese Schulgemeinde besteht schon.']);
        $municipality = SendingMunicipality::query()->create(['name' => trim((string) $data['name'])]);

        return redirect()->route('verwaltung.schulen.show', $municipality)->with('status', 'Schulgemeinde angelegt.');
    }

    /** Aus dem Gemeindeverzeichnis anlegen (#967): nur die gewählten, nur mit dem Namen */
    public function storeFromDirectory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'numbers' => ['required', 'array', 'list', 'max:'.count(MunicipalityDirectory::all())],
            'numbers.*' => ['required', 'integer', Rule::in(array_keys(MunicipalityDirectory::all()))],
        ], ['numbers' => 'Bitte mindestens eine Gemeinde aus dem Verzeichnis wählen.', 'numbers.*' => 'Diese Gemeinde steht nicht im Verzeichnis.']);
        $added = MunicipalityDirectory::add(array_values(array_map(intval(...), $data['numbers'])));

        return back()->with('status', match ($added) {
            0 => 'Diese Schulgemeinden sind schon erfasst.',
            1 => '1 Schulgemeinde angelegt.',
            default => "{$added} Schulgemeinden angelegt.",
        });
    }

    public function show(Request $request, SendingMunicipality $municipality, MunicipalityClasses $classes, MunicipalityPeople $people): Response
    {
        $overview = $classes->overview($municipality);
        $actor = $request->user();

        return Inertia::render('verwaltung/schulen/show', [
            'municipality' => [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'contact_email' => $municipality->contact_email ?? '',
                'domain' => $municipality->domain ?? '',
                'invite_domain' => AccountAdministration::primaryDomain($municipality),
                'teacher_email_domains' => implode(', ', TeacherEmailDomains::split($municipality->teacher_email_domains)),
                // Domains, die heute für die Klassenlehrpersonen gelten (#320): eigene Domains, Domain, Funktionsadresse
                'teacher_domains_effective' => TeacherEmailDomains::own($municipality),
                'escola_key' => $municipality->escola_key ?? '',
                'contact_phone' => $municipality->contact_phone ?? '',
                'postal_name' => $municipality->postal_name ?? '',
                'postal_street' => $municipality->postal_street ?? '',
                'postal_locality' => $municipality->postal_locality ?? '',
                'school_head_emails' => implode(', ', self::emails($municipality->school_head_emails)),
                'has_agreement' => $municipality->has_agreement,
                'agreement_signed_on' => $municipality->agreement_signed_on?->toDateString() ?? '',
                'agreement_location' => $municipality->agreement_location ?? '',
                'platform_id' => $municipality->platform_id ?? '',
                'archived' => $municipality->archived_at !== null,
                'sort_order' => $municipality->sort_order,
                'lock_version' => $municipality->lock_version,
                'can_delete' => ! $this->inUse($municipality),
            ],
            // Eigenes Bild im Seitenkopf (#621); null = gezeichnete Schullandschaft
            'image_url' => SendingMunicipalityImage::url($municipality),
            // Logos für Briefe und Mail-Signatur (#812)
            'logos' => SendingMunicipalityLogo::describe($municipality->id, route('verwaltung.schulen.show', $municipality, false)),
            'has_signature' => trim((string) $municipality->mail_signature) !== '',
            'show_details' => RegistrySettings::municipalityDetails(),
            // Organisation in EduKSX-Ident (#1045)
            'ident_organization' => IdentOrganizationController::props($municipality),
            // Kürzel für «Aus Escola laden» (#896), nur mit Schalter
            'show_escola' => Features::enabled(Features::ESCOLA_LISTS),
            // Vereinbarung aus der Vorlage (#585): was fehlt, und wann sie zuletzt versendet wurde
            'agreement' => MunicipalityAgreement::problems($municipality) + [
                'blocked' => MunicipalityAgreement::blocked($municipality),
                'sent_at' => $municipality->agreement_sent_at?->toIso8601String(),
                'can_edit_template' => AccountRights::granted(request()->user(), 'settings.write'),
            ],
            // Schulhäuser und 6. Klassen (#596, AD48): ohne Kinder (Auflage 1592)
            'school_classes' => $overview,
            // Lehrpersonen und Schulleitungen nur mit invitations.write (Auflagen 1595, 1596), sonst null
            'people' => $actor instanceof User && AccountRights::granted($actor, 'invitations.write')
                ? (object) $people->overview($municipality, array_column($overview['rounds'], 'id')) : null,
            // Freigaben geschützter Angaben in den Listen der Gemeinde (#1031)
            'can_release' => Features::deliveryListsProtected() && $actor instanceof User && AccountRights::has($actor, 'users.manage'),
            // Register «Lernende» und «Personal» (#1029): nur die Rechte, die Daten kommen auf Abruf (MunicipalityListController)
            'lists' => [
                'students' => $actor instanceof User && AccountRights::has($actor, 'transition_students.read_personal'),
                'staff' => $actor instanceof User && AccountRights::has($actor, 'invitations.write'),
                'protected' => $actor instanceof User && array_all(MunicipalityListController::PROTECTED, fn (string $ability): bool => AccountRights::has($actor, $ability)),
                'export' => $actor instanceof User && AccountRights::has($actor, 'student_lists.export'),
            ],
        ]);
    }

    /** Importprofil als Unterseite (#158): Spaltennamen je Feld, keine Werte (Auflage 97). */
    public function profilePage(SendingMunicipality $municipality): Response
    {
        return Inertia::render('verwaltung/schulen/importprofil', [
            'municipality' => ['id' => $municipality->id, 'name' => $municipality->name, 'lock_version' => $municipality->lock_version],
            'areas' => ImportProfileAreas::build($municipality->import_column_map ?? []),
        ]);
    }

    public function update(Request $request, SendingMunicipality $municipality): RedirectResponse|HttpResponse
    {
        foreach (['domain', 'platform_id', 'escola_key'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => strtolower(trim($request->input($field)))]);
            }
        }
        // «Weitere Angaben» ausgeschaltet (#581): Plattform-ID und Reihenfolge weder prüfen noch ändern
        $details = RegistrySettings::municipalityDetails();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('sending_municipalities', 'name')
                ->where('organization_id', Organization::id())->ignore($municipality->id)],
            'contact_email' => ['nullable', 'string', 'email', 'max:254'],
            // Domain für Konten der Schulverwaltung (#158): nur Kleinbuchstaben, keine Freemail-Domain
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::notIn(AccountAdministration::FREEMAIL_DOMAINS)],
            // E-Mail-Domains der Klassenlehrpersonen (#320): kommagetrennt, keine Freemail-Domain
            'teacher_email_domains' => ['nullable', 'string', 'max:1000', 'regex:'.TeacherEmailDomains::LIST_PATTERN,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $freemail = array_intersect(TeacherEmailDomains::split((string) $value), AccountAdministration::FREEMAIL_DOMAINS);
                    if ($freemail !== []) {
                        $fail('Keine Freemail-Domain ('.implode(', ', $freemail).'): nur Domains der Schule bzw. Schulgemeinde.');
                    }
                }],
            // bestimmt, wohin die Primarschule Benutzername und Passwort schickt (#896): nur ein Kürzel, nie eine Adresse
            'escola_key' => [Rule::excludeIf(! Features::enabled(Features::ESCOLA_LISTS)), 'nullable', 'string', 'regex:'.EscolaLists::KEY_PATTERN],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\/.\-]{3,40}$/'],
            // Anschrift für Briefe (#581): nur Funktionsangaben, je eine Zeile
            'postal_name' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F]/'],
            'postal_street' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F]/'],
            'postal_locality' => ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1F]/'],
            'school_head_emails' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                foreach (self::emails((string) $value) as $email) {
                    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                        $fail('Bitte nur E-Mail-Adressen angeben, mehrere mit Komma getrennt.');

                        return;
                    }
                    if (in_array(TeacherEmailDomains::domain($email), AccountAdministration::FREEMAIL_DOMAINS, true)) {
                        $fail('Keine privaten Adressen (z. B. gmail.com): nur Funktionsadressen der Schule bzw. Schulgemeinde.');

                        return;
                    }
                }
            }],
            'has_agreement' => ['required', 'boolean'],
            'agreement_signed_on' => ['nullable', 'date', 'required_if:has_agreement,true,1', 'before_or_equal:today'],
            'agreement_location' => ['nullable', 'string', 'max:200'],
            // bestimmt mit Rollen aus Ident, für wen eine Funktion gilt (#433, Auflage 1404): nie zweimal
            'platform_id' => [Rule::excludeIf(! $details), 'nullable', 'uuid', Rule::unique('sending_municipalities', 'platform_id')->where('organization_id', $municipality->organization_id)->ignore($municipality->id)],
            'archived' => ['required', 'boolean'],
            'sort_order' => [Rule::excludeIf(! $details), 'required', 'integer', 'between:0,9999'],
            'lock_version' => ['required', 'integer'],
        ], [
            'contact_phone.regex' => 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.',
            'postal_name.not_regex' => 'Bitte nur eine Zeile angeben.',
            'postal_street.not_regex' => 'Bitte nur eine Zeile angeben.',
            'postal_locality.not_regex' => 'Bitte nur eine Zeile angeben.',
            'platform_id.unique' => 'Diese Plattform-ID ist schon bei einer anderen Schulgemeinde eingetragen.',
            'domain.regex' => 'Bitte nur die Domain angeben, z. B. schule-beispiel.ch (ohne «@», ohne https://).',
            'teacher_email_domains.regex' => 'Bitte nur Domains angeben, kommagetrennt, z. B. schule-beispiel.ch (ohne «@», ohne https://).',
            'escola_key.regex' => 'Bitte nur das Kürzel angeben (2 bis 40 Kleinbuchstaben, Ziffern oder Bindestriche), keine Adresse.',
            'domain.not_in' => 'Keine Freemail-Domain: Konten nur mit Adressen der Schule bzw. Schulgemeinde.',
            'agreement_signed_on.required_if' => 'Bitte das Datum der Vereinbarung angeben.',
        ]);
        $agreement = (bool) $data['has_agreement'];
        $archiving = (bool) $data['archived'] && $municipality->archived_at === null;
        $platformBefore = $municipality->platform_id;
        $domainBefore = $municipality->domain;
        $escolaBefore = $municipality->escola_key;
        $teacherDomainsBefore = $municipality->teacher_email_domains;
        $teacherDomains = TeacherEmailDomains::split(isset($data['teacher_email_domains']) ? (string) $data['teacher_email_domains'] : null);

        $heads = self::emails(isset($data['school_head_emails']) ? (string) $data['school_head_emails'] : null);

        // Bestimmt, wer ein Konto erhält oder Mails bekommt, bzw. sperrt Konten (Auflage 423): frischer zweiter Faktor;
        // Name, Telefon, Anschrift, Vereinbarung und Reihenfolge ohne (#590)
        $sensitive = [
            'contact_email' => self::nullable($data['contact_email'] ?? null),
            'domain' => self::nullable($data['domain'] ?? null),
            'teacher_email_domains' => $teacherDomains === [] ? null : implode(',', $teacherDomains),
            'school_head_emails' => $heads === [] ? null : implode(',', $heads),
        ] + ($details ? ['platform_id' => self::nullable($data['platform_id'] ?? null)] : [])
            + (Features::enabled(Features::ESCOLA_LISTS) ? ['escola_key' => self::nullable($data['escola_key'] ?? null)] : []);
        $changed = (bool) $data['archived'] !== ($municipality->archived_at !== null)
            || array_filter($sensitive, fn (?string $value, string $field): bool => $value !== $municipality->getAttribute($field), ARRAY_FILTER_USE_BOTH) !== [];
        if ($changed && ! TwoFactor::isFresh($request, TwoFactor::minutes())) {
            return EnsureRecentTwoFactor::stepUp($request);
        }

        DB::transaction(function () use ($request, $municipality, $data, $agreement, $teacherDomains, $heads, $details, $platformBefore, $sensitive): void {
            $this->save($municipality, (int) $data['lock_version'], [
                'name' => trim((string) $data['name']),
                'contact_email' => self::nullable($data['contact_email'] ?? null),
                'domain' => self::nullable(isset($data['domain']) ? strtolower((string) $data['domain']) : null),
                'teacher_email_domains' => $teacherDomains === [] ? null : implode(',', $teacherDomains),
                'escola_key' => array_key_exists('escola_key', $sensitive) ? $sensitive['escola_key'] : $municipality->escola_key,
                'contact_phone' => self::nullable($data['contact_phone'] ?? null),
                'postal_name' => self::nullable($data['postal_name'] ?? null),
                'postal_street' => self::nullable($data['postal_street'] ?? null),
                'postal_locality' => self::nullable($data['postal_locality'] ?? null),
                'school_head_emails' => $heads === [] ? null : implode(',', $heads),
                'has_agreement' => $agreement,
                'agreement_signed_on' => $agreement ? ($data['agreement_signed_on'] ?? null) : null,
                'agreement_location' => $agreement ? self::nullable($data['agreement_location'] ?? null) : null,
                'archived_at' => (bool) $data['archived'] ? ($municipality->archived_at ?? now()) : null,
            ] + ($details ? [
                'platform_id' => self::nullable($data['platform_id'] ?? null),
                'sort_order' => (int) $data['sort_order'],
            ] : []));
            // Plattform-ID ordnet die Gemeinde auf der Plattform zu (Auflage 1404; für Rollen aus Ident zählt sie seit #510 nicht mehr): Sicherheitsereignis in derselben Transaktion, nur IDs
            if ($municipality->platform_id !== $platformBefore) {
                $actor = $request->user();
                SecurityLog::record('municipality.platform_id_changed', $municipality->organization_id, ['municipality_id' => $municipality->id],
                    actor: new Actor('user', $actor instanceof User ? $actor->id : ''));
            }
        });
        if ($archiving) {
            $this->disablePrimaryOffices($request, $municipality);
        }
        // Domains der Lehrpersonen bestimmen, wohin Mitteilungen gehen (#320, Auflage 137): Sicherheitsereignis, nur IDs
        if ($municipality->teacher_email_domains !== $teacherDomainsBefore) {
            $actor = $request->user();
            SecurityLog::record('municipality.teacher_domains_changed', $municipality->organization_id, ['municipality_id' => $municipality->id],
                actor: new Actor('user', $actor instanceof User ? $actor->id : ''));
        }
        // Kürzel bestimmt, bei welcher Escola sich die Primarschule anmeldet (#896, Auflage 2282)
        if ($municipality->escola_key !== $escolaBefore) {
            $actor = $request->user();
            SecurityLog::record('municipality.escola_key_changed', $municipality->organization_id, ['municipality_id' => $municipality->id],
                actor: new Actor('user', $actor instanceof User ? $actor->id : ''));
        }
        // Domain bestimmt, wer ein Konto erhält (Auflage 253): Änderung als Sicherheitsereignis, nur mit IDs
        if ($municipality->domain !== $domainBefore) {
            $actor = $request->user();
            SecurityLog::record('municipality.domain_changed', $municipality->organization_id, ['municipality_id' => $municipality->id],
                actor: new Actor('user', $actor instanceof User ? $actor->id : ''));
            // Auflage 424: aktive Konten mit Adressen ausserhalb der neuen Domain nennen (Zahl; sperren in der Benutzerverwaltung)
            $outside = User::query()->where('sending_municipality_id', $municipality->id)->whereNull('disabled_at')->get(['id', 'email'])
                ->reject(fn (User $user): bool => AccountAdministration::isAllowedPrimaryEmail($municipality, $user->email))->count();
            if ($outside > 0) {
                return back()->with('status', "Schulgemeinde gespeichert. {$outside} aktive Konten der Schulverwaltung haben eine Adresse ausserhalb der neuen Domain; bitte prüfen und bei Bedarf sperren.");
            }
        }

        return back()->with('status', 'Schulgemeinde gespeichert.');
    }

    /** Import-Profil: nur bekannte Zielfelder und Spaltennamen (keine Werte, Auflage 97). */
    public function profile(Request $request, SendingMunicipality $municipality): RedirectResponse
    {
        $data = $request->validate([
            'columns' => ['present', 'array'],
            'columns.*' => ['nullable', 'string', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                // nie eine AHV-Nummer als Spaltenname speichern (#1010, Auflage 2500)
                if (is_string($value) && ImportStarter::hasAhv($value)) {
                    $fail('Das ist eine AHV-Nummer. Bitte nur den Namen der Spalte eintragen, nie Angaben zu einer Person.');
                }
            }],
            'lock_version' => ['required', 'integer'],
        ]);
        $profile = [];
        foreach ((array) $data['columns'] as $key => $column) {
            $column = trim((string) $column);
            if ($column !== '' && isset(ImportFields::all()[(string) $key])) {
                $profile[(string) $key] = $column;
            }
        }
        $this->save($municipality, (int) $data['lock_version'], ['import_column_map' => $profile === [] ? null : $profile]);

        return back()->with('status', 'Importprofil gespeichert.');
    }

    public function destroy(SendingMunicipality $municipality): RedirectResponse
    {
        if ($this->inUse($municipality)) {
            throw ValidationException::withMessages(['municipality' => 'Die Schulgemeinde hat Schulen, Importe, Lieferaufträge oder Konten der Schulverwaltung und lässt sich nicht löschen. Archivieren Sie sie stattdessen.']);
        }
        $municipality->delete();

        return redirect()->route('verwaltung.schulen.index')->with('status', 'Schulgemeinde gelöscht.');
    }

    private function inUse(SendingMunicipality $municipality): bool
    {
        return $municipality->schools()->exists() || $municipality->importRuns()->exists()
            || MunicipalityDelivery::query()->where('sending_municipality_id', $municipality->id)->exists()
            || User::query()->where('sending_municipality_id', $municipality->id)->exists();
    }

    /** Archivieren sperrt die Konten der Schulverwaltung der Gemeinde (#111, Auflage 258). */
    private function disablePrimaryOffices(Request $request, SendingMunicipality $municipality): void
    {
        $actor = $request->user();
        $users = User::query()->where('sending_municipality_id', $municipality->id)->whereNull('disabled_at')->get();
        foreach ($users as $user) {
            $user->forceFill(['disabled_at' => now()])->save();
            $this->accounts->endSessions($user);
            AccountLog::log('account.disabled', $user->organization_id, new Actor('user', $actor instanceof User ? $actor->id : $user->id), [
                'user_id' => $user->id, 'via' => 'municipality_archived',
            ]);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function save(SendingMunicipality $municipality, int $lockVersion, array $values): void
    {
        try {
            $municipality->assertLockVersion($lockVersion);
            $municipality->forceFill($values)->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Schulgemeinde wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    /** @return list<string> kommagetrennte Adressen in Kleinbuchstaben, ohne Doppelte */
    private static function emails(?string $list): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', strtolower((string) $list), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    private static function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
