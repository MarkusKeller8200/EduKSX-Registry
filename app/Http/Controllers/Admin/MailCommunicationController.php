<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Auth\TwoFactor;
use App\Documents\DocumentTemplateCatalog;
use App\Http\Controllers\Controller;
use App\Mail\IdentHandoverMail;
use App\Mail\MailSettingsChangedMail;
use App\Mail\RoleModelMail;
use App\Mail\Templates\MailMarkup;
use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\MailTemplates;
use App\Models\EmailDispatch;
use App\Models\SendingMunicipality;
use App\Support\MailRoutes;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Testing\TestMode;
use App\Transition\CurrentRound;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Administration › Mail - Kommunikation (#315, Wunsch Markus 14.12.2026): alles rund um Mails an einem Ort.
 *
 * - Verbindungen: Mail-Verbindungen und Testmail (#107, #108, Baustein von eduksx/core), Absender für die
 *   Server-Einstellung (Rückfall, `mail.from_*`) und Anzeige der Testmodus-Umleitung (ohne Adresse).
 * - Versand nach Mailart (#131).
 * - Vorlagen: Betreff und Text jeder Mail mit Platzhaltern (`MailTemplates`), Signatur der Schulverwaltung Sek;
 *   Signaturen der Gemeinden nur als Übersicht (gesetzt ja/nein), gepflegt von der Schulverwaltung Primar.
 * - Mail-Protokoll (aus System, AD11, Auflage 187): nur dienstlicher Empfänger, Zeit, Art, Status und Versandweg.
 *
 * Recht `settings.write` (Protokoll `system.read`); Änderungen nur mit frisch bestätigtem zweitem Faktor (Routen) und
 * im Sicherheitsprotokoll nur mit Schlüsseln, nie mit Inhalten.
 */
class MailCommunicationController extends Controller
{
    private const MAIL_SENDER_KEYS = ['mail.from_name', 'mail.from_address'];

    private const MAIL_TYPES = [
        'access_link' => 'Zugang',
        'one_time_code' => 'Einmalcode',
        'access_code' => 'Code EduKSX-Ident',
        'reminder' => 'Erinnerung',
        'signature_reminder' => 'Erinnerung Unterschriften',
        'task_reminder' => 'Erinnerung Termine',
        'query_notice' => 'Rückfrage zum Formular',
        'parent_address_notice' => 'Neue E-Mail-Adresse von Eltern',
        'second_talk_notice' => 'Zweites Gespräch',
        'hearing_invitation' => 'Gesprächstermin Übertritt',
        'decision_pdf_parents' => 'Dokument an Eltern',
        // Zweitgespräch (#229, #230)
        'second_talk_request' => 'Anfrage Zweitgespräch',
        'second_talk_invite' => 'Einladung Eltern Zweitgespräch',
        // Elternzugang (#739)
        'parent_class' => 'Neue Angaben im Elternzugang',
        // Standortgespräch (#744)
        'parent_talk_date' => 'Datum Standortgespräch an Eltern',
        'talk_date_notice' => 'Datum Standortgespräch an die Sek',
    ];

    private const MAIL_STATUS = [
        'queued' => 'in der Warteschlange',
        'sent' => 'versandt',
        'failed' => 'fehlgeschlagen',
    ];

    public function connections(Request $request, Settings $settings): Response
    {
        $connection = RegistrySettings::senderFromSettings() ? null : MailRouting::activeConnection();
        $sender = [];
        foreach (self::MAIL_SENDER_KEYS as $key) {
            $definition = $settings->definition($key);
            $sender[] = [
                'key' => $key,
                'label' => $definition->label,
                'type' => $definition->type,
                'hint' => $connection !== null
                    ? 'Massgebend ist der Absender der geprüften Standard-Verbindung «'.$connection->name.'».'
                    : $definition->hint,
                'value' => $connection !== null
                    ? ($key === 'mail.from_address' ? $connection->from_address : (string) ($connection->from_name ?? config('app.name')))
                    : (string) $settings->get($key),
                'locked' => $connection !== null || $settings->source($key) === SettingSource::Environment,
            ];
        }
        $testMode = TestMode::enabled();

        return Inertia::render('admin/mail/verbindungen', [
            'mail' => $this->mailProps($request),
            'sender' => $sender,
            // Testmodus-Umleitung (#136): nur ob und wohin grundsätzlich, nie die Adresse
            'test_mode' => $testMode ? [
                'mailbox' => TestMode::mailbox() !== null && TestMode::instanceMarked(),
            ] : null,
        ]);
    }

    /** Absender für die Server-Einstellung (Rückfall): nur solange keine geprüfte Standard-Verbindung versendet. */
    public function updateSender(Request $request, Settings $settings): RedirectResponse
    {
        if (! RegistrySettings::senderFromSettings()) {
            return redirect()->route('admin.mail.verbindungen')->with('status', 'Massgebend ist der Absender der Standard-Verbindung.');
        }
        // Schlüssel enthalten Punkte: nicht über `values.<key>` lesen (Punkt-Schreibweise)
        $all = $request->input('values');
        $all = is_array($all) ? $all : [];
        $values = [];
        $errors = [];
        foreach (self::MAIL_SENDER_KEYS as $key) {
            $input = $all[$key] ?? null;
            if ($input === null || $settings->locked($key) !== null) {
                continue;
            }
            $definition = $settings->definition($key);
            try {
                $value = $definition->validate(trim(is_scalar($input) ? (string) $input : ''));
            } catch (InvalidArgumentException $e) {
                $errors['values.'.$key] = $e->getMessage();

                continue;
            }
            // nur Adressen der erlaubten Domains (Auflage 186)
            if ($key === 'mail.from_address' && $value !== '' && ! AccountAdministration::isAllowedEmail((string) $value)) {
                $errors['values.'.$key] = '«'.$definition->label.'»: nur Adressen der Domains '.implode(', ', AccountAdministration::allowedDomains()).'.';

                continue;
            }
            $values[$key] = $value;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $changed = $settings->set($values, (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_sender_changed' => true]);
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.verbindungen')->with('status', $changed === [] ? 'Keine Änderung.' : 'Absender gespeichert.');
    }

    public function routes(Request $request): Response
    {
        return Inertia::render('admin/mail/versand', ['mail' => $this->mailProps($request)]);
    }

    /** Versand nach Mailart speichern (#131, Auflagen 550–553): frischer zweiter Faktor (Route). */
    public function updateRoutes(Request $request): RedirectResponse
    {
        $input = $request->input('routes');
        if (! is_array($input)) {
            throw ValidationException::withMessages(['routes' => 'Keine Werte erhalten.']);
        }
        /** @var array<string, mixed> $input */
        $result = MailRoutes::save($input, (string) $request->user()?->getAuthIdentifier());
        if ($result['errors'] !== []) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $group): string => 'routes.'.$group, array_keys($result['errors'])),
                array_values($result['errors']),
            ));
        }

        if ($result['changed'] !== []) {
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.versand')
            ->with('status', $result['changed'] === [] ? 'Keine Änderung.' : 'Versand nach Mailart gespeichert.');
    }

    /** Zweiten Faktor vor Änderungen bestätigen (Route mit `two-factor.fresh`), danach zurück zur Seite. */
    public function stepUp(Request $request): RedirectResponse
    {
        $back = (string) $request->query('zurueck', 'verbindungen');
        // zurück zur Vorlage, von der man kam (nur Vorlagen und Fassungen aus dem Katalog)
        $template = MailTemplateCatalog::get((string) $request->query('vorlage', ''));
        if ($back === 'vorlagen' && $template !== null) {
            $variant = (string) $request->query('fassung', '');

            return redirect()->route('admin.mail.vorlage', array_key_exists($variant, $template['variants']) && count($template['variants']) > 1
                ? ['key' => (string) $request->query('vorlage'), 'variant' => $variant]
                : ['key' => (string) $request->query('vorlage')]);
        }

        if ($back === 'dokumente' && DocumentTemplateCatalog::get((string) $request->query('vorlage', '')) !== null) {
            return redirect()->route('admin.mail.dokument', ['key' => (string) $request->query('vorlage')]);
        }

        return redirect()->route(in_array($back, ['versand', 'vorlagen', 'dokumente', 'briefpapier'], true) ? 'admin.mail.'.$back : 'admin.mail.verbindungen');
    }

    public function templates(Request $request, Settings $settings): Response
    {
        $groups = [];
        foreach (MailTemplateCatalog::all() as $key => $template) {
            $group = $template['group'];
            $groups[$group->value] ??= ['key' => $group->value, 'label' => $group->label(), 'hint' => $group->hint(), 'templates' => []];
            $groups[$group->value]['templates'][] = [
                'key' => $key,
                'label' => $template['label'],
                'recipients' => $template['recipients'],
                'variants' => count($template['variants']),
                'customized' => $this->customized($settings, $key),
                'signature' => $template['signature'],
            ];
        }
        $signature = trim($settings->string(MailTemplates::SIGNATURE_SECONDARY));

        return Inertia::render('admin/mail/vorlagen', [
            'groups' => array_values($groups),
            'signature' => [
                'value' => $signature !== '' ? $signature : MailTemplates::DEFAULT_SIGNATURE,
                'default' => MailTemplates::DEFAULT_SIGNATURE,
                'preview' => MailTemplates::secondarySignature(),
                'customized' => $settings->source(MailTemplates::SIGNATURE_SECONDARY) === SettingSource::Administration,
                'max' => MailTemplates::MAX_SIGNATURE,
                'placeholders' => $this->placeholderList(MailTemplates::SIGNATURE_PLACEHOLDERS, []),
            ],
            // Signaturen der Gemeinden nur als Übersicht (Inhalt pflegt die Schulverwaltung Primar)
            'municipalities' => SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'mail_signature'])
                ->map(fn (SendingMunicipality $m): array => ['id' => $m->id, 'name' => $m->name, 'has_signature' => trim((string) $m->mail_signature) !== ''])
                ->values()->all(),
            'step_up_fresh' => $this->fresh($request, extended: true),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => 'vorlagen'], absolute: false),
        ]);
    }

    public function updateSignature(Request $request, Settings $settings): RedirectResponse
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string) $request->input('signature', '')));
        if (mb_strlen($text) > MailTemplates::MAX_SIGNATURE) {
            throw ValidationException::withMessages(['signature' => 'Die Signatur ist zu lang (höchstens '.MailTemplates::MAX_SIGNATURE.' Zeichen).']);
        }
        $unknown = MailTemplates::unknown($text, MailTemplates::SIGNATURE_PLACEHOLDERS);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['signature' => self::unknownMessage($unknown)]);
        }
        if (MailTemplates::containsUrl($text)) {
            throw ValidationException::withMessages(['signature' => self::URL_MESSAGE]);
        }
        $changed = $settings->set([MailTemplates::SIGNATURE_SECONDARY => $text === '' ? MailTemplates::DEFAULT_SIGNATURE : $text], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_template_changed' => true]);
            MailSettingsChangedMail::notify();
        }

        return redirect()->route('admin.mail.vorlagen')->with('status', $changed === [] ? 'Keine Änderung.' : 'Signatur gespeichert.');
    }

    public function template(Request $request, Settings $settings, string $key, ?string $variant = null): Response
    {
        $template = MailTemplateCatalog::get($key) ?? abort(404);
        $variant ??= (string) array_key_first($template['variants']);
        $default = $template['variants'][$variant] ?? abort(404);
        $texts = MailTemplates::texts($key, $variant);
        [$subjectKey, $bodyKey] = MailTemplates::keys($key, $variant);
        $connection = MailRouting::activeConnection();

        return Inertia::render('admin/mail/vorlage', [
            'template' => [
                'key' => $key,
                'label' => $template['label'],
                'group' => $template['group']->label(),
                'recipients' => $template['recipients'],
                'trigger' => $template['trigger'],
                'signature' => match ($template['signature']) {
                    'municipality' => 'Signatur der Schulverwaltung Primar der Schulgemeinde (ohne eigene: Signatur der Sek)',
                    default => 'Signatur der Schulverwaltung Sek',
                },
                'variant' => ['key' => $variant, 'label' => $default['label']],
                'variants' => array_map(fn (string $k, array $v): array => ['key' => $k, 'label' => $v['label']], array_keys($template['variants']), array_values($template['variants'])),
                'subject' => $texts['subject'],
                'body' => $texts['body'],
                'default_subject' => $default['subject'],
                'default_body' => $default['body'],
                'customized' => $settings->source($subjectKey) === SettingSource::Administration || $settings->source($bodyKey) === SettingSource::Administration,
                'max_subject' => MailTemplates::MAX_SUBJECT,
                'max_body' => MailTemplates::MAX_BODY,
                'sender' => $connection !== null && ! MailConnections::locked()
                    ? trim(($connection->from_name ?? config('app.name')).' <'.$connection->from_address.'>')
                    : trim($settings->string('mail.from_name').' <'.$settings->string('mail.from_address').'>'),
            ],
            'placeholders' => $this->placeholderList(MailTemplateCatalog::placeholders($key), $template['required']),
            'step_up_fresh' => $this->fresh($request, extended: true),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => 'vorlagen', 'vorlage' => $key, 'fassung' => $variant], absolute: false),
        ]);
    }

    /**
     * Vorschau des ungespeicherten Texts (#579) mit Beispielwerten: Betreff und dieselben Blöcke, aus denen die HTML-Fassung
     * entsteht. Verschickt und speichert nichts.
     */
    public function draftTemplate(Request $request, string $key, string $variant): JsonResponse
    {
        $template = MailTemplateCatalog::get($key) ?? abort(404);
        isset($template['variants'][$variant]) || abort(404);
        $values = [];
        foreach ($this->placeholderList(MailTemplateCatalog::placeholders($key), $template['required']) as $placeholder) {
            $values[$placeholder['name']] = $placeholder['example'];
        }
        $subject = mb_substr((string) $request->input('subject', ''), 0, MailTemplates::MAX_SUBJECT);
        $body = mb_substr((string) $request->input('body', ''), 0, MailTemplates::MAX_BODY);

        return response()->json([
            'subject' => MailTemplates::renderSubject($subject, $values),
            'blocks' => MailMarkup::blocks(MailTemplates::compose($body, $template['required']), $values),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function updateTemplate(Request $request, Settings $settings, string $key, string $variant): RedirectResponse
    {
        $template = MailTemplateCatalog::get($key) ?? abort(404);
        $default = $template['variants'][$variant] ?? abort(404);
        $subject = trim((string) preg_replace('/\s+/', ' ', (string) $request->input('subject', '')));
        $body = trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('body', '')));
        $errors = [];
        if (in_array($key, [MailSettingsChangedMail::TEMPLATE, RoleModelMail::TEMPLATE, IdentHandoverMail::TEMPLATE], true)) {
            $errors['body'] = 'Dieser Text ist fest: Er meldet Änderungen und Anmeldungen, die niemand verändern soll.';
        }
        if ($subject === '') {
            $errors['subject'] = 'Der Betreff fehlt.';
        } elseif (mb_strlen($subject) > MailTemplates::MAX_SUBJECT) {
            $errors['subject'] = 'Der Betreff ist zu lang (höchstens '.MailTemplates::MAX_SUBJECT.' Zeichen).';
        }
        if ($body === '') {
            $errors['body'] = 'Der Text fehlt.';
        } elseif (mb_strlen($body) > MailTemplates::MAX_BODY) {
            $errors['body'] = 'Der Text ist zu lang (höchstens '.MailTemplates::MAX_BODY.' Zeichen).';
        }
        $known = MailTemplateCatalog::placeholders($key);
        $unknownSubject = MailTemplates::unknown($subject, array_values(array_diff($known, MailTemplateCatalog::NOT_IN_SUBJECT)));
        if (! isset($errors['subject']) && $unknownSubject !== []) {
            // Auflage 1200: Betreff ohne Namen, Links, Codes und Signatur
            $errors['subject'] = self::unknownMessage($unknownSubject).' Namen, Links, Codes und Signatur gehören nicht in den Betreff.';
        }
        $unknownBody = MailTemplates::unknown($body, $known);
        if (! isset($errors['body']) && $unknownBody !== []) {
            $errors['body'] = self::unknownMessage($unknownBody);
        }
        // Auflage 1203: Links setzt nur Registry über Platzhalter ein
        foreach (['subject' => $subject, 'body' => $body] as $field => $text) {
            if (! isset($errors[$field]) && MailTemplates::containsUrl($text)) {
                $errors[$field] = self::URL_MESSAGE;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        [$subjectKey, $bodyKey] = MailTemplates::keys($key, $variant);
        $changed = $settings->set([$subjectKey => $subject, $bodyKey => $body], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            // nur Schlüssel, nie Inhalte (Auflage 553 sinngemäss)
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed, 'mail_template_changed' => true]);
            MailSettingsChangedMail::notify();
        }
        $back = redirect()->route('admin.mail.vorlage', count($template['variants']) > 1 ? ['key' => $key, 'variant' => $variant] : ['key' => $key]);

        return $back->with('status', $changed === [] ? 'Keine Änderung.' : ($subject === $default['subject'] && $body === $default['body'] ? 'Vorgabe wiederhergestellt.' : 'Vorlage gespeichert.'));
    }

    public function protocol(): Response
    {
        return Inertia::render('admin/mail/protokoll', ['mails' => $this->mails()]);
    }

    /**
     * Platzhalter mit Beschreibung und Beispiel; Pflicht-Platzhalter zuletzt.
     *
     * @param  list<string>  $names
     * @param  list<string>  $required
     * @return list<array{name: string, label: string, example: string, required: bool, bodyOnly: bool, group: string}>
     */
    private function placeholderList(array $names, array $required): array
    {
        $list = [];
        foreach ($names as $name) {
            [$label, $example] = MailTemplateCatalog::PLACEHOLDERS[$name] ?? [$name, ''];
            if ($name === 'signatur') {
                $example = MailTemplates::secondarySignature();
            } elseif (array_key_exists($name, MailTemplates::schoolValues()) && MailTemplates::schoolValues()[$name] !== '') {
                $example = MailTemplates::schoolValues()[$name];   // Angaben der Schule: echte Funktionsangaben
            }
            $list[] = [
                'name' => $name, 'label' => $label, 'example' => $example,
                'required' => in_array($name, $required, true),
                'bodyOnly' => in_array($name, MailTemplateCatalog::NOT_IN_SUBJECT, true),
                'group' => match (true) {
                    in_array($name, $required, true) => 'Pflicht',
                    in_array($name, MailTemplateCatalog::COMMON, true) => 'Schule und Signatur',
                    default => 'Diese Mail',
                },
            ];
        }
        usort($list, fn (array $a, array $b): int => $a['required'] <=> $b['required']);

        return $list;
    }

    /** Auflage 1203: keine eigenen Links in Vorlagen und Signaturen. */
    public const URL_MESSAGE = 'Bitte keine Web-Adressen oder Links eintragen. Links setzt Registry selbst über Platzhalter ein; mehrere Mails dürfen gar keinen Link enthalten.';

    /** @param  list<string>  $unknown */
    private static function unknownMessage(array $unknown): string
    {
        return 'Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)).'.';
    }

    private function customized(Settings $settings, string $key): bool
    {
        foreach (array_keys(MailTemplateCatalog::get($key)['variants'] ?? []) as $variant) {
            foreach (MailTemplates::keys($key, $variant) as $settingKey) {
                if ($settings->source($settingKey) === SettingSource::Administration) {
                    return true;
                }
            }
        }

        return false;
    }

    private function fresh(Request $request, bool $extended = false): bool
    {
        return TwoFactor::isFresh($request, TwoFactor::minutes($extended));
    }

    /** @return array<string, mixed> Angaben für Verbindungen und Versand nach Mailart (#107, #131) */
    private function mailProps(Request $request): array
    {
        return [
            'endpoint' => route('admin.mail.index', absolute: false),
            'locked' => MailConnections::locked(),
            'step_up_fresh' => $this->fresh($request),
            'step_up_url' => route('admin.mail.step-up', ['zurueck' => $request->routeIs('admin.mail.versand') ? 'versand' : 'verbindungen'], absolute: false),
            'allowed_domains' => AccountAdministration::allowedDomains(),
            'test_recipient' => (string) $request->user()?->email,
            'routes' => MailRoutes::overview(),
            'route_options' => MailRoutes::options(),
            'routes_url' => route('admin.mail.versand.update', absolute: false),
        ];
    }

    /**
     * Letzte 50 Mails der aktuellen Einschulung (AD11, Auflage 187): dienstlicher Empfänger, Zeit, Art, Status und
     * Versandweg (#107, `MailRouting::label`).
     *
     * @return list<array{recipient: string|null, at: string|null, type: string|null, status: string, mailer: string}>
     */
    private function mails(): array
    {
        $round = CurrentRound::find();
        if ($round === null) {
            return [];
        }
        // ohne Fachrecht (Technik) nur Tag, Status und Versandweg: Aus Adresse, Art und Uhrzeit liesse sich auf Kinder, Zweitgespräche
        // und Anhörungen schliessen (1330, 1361)
        $full = AccountRights::granted(request()->user(), 'transition_rounds.read');
        $labels = [];
        $mailer = function (?string $mailer) use (&$labels): string {
            return $labels[(string) $mailer] ??= MailRouting::label($mailer);
        };

        return array_values(EmailDispatch::query()->where('transition_round_id', $round->id)->latest()->limit(50)->get()->map(fn (EmailDispatch $mail): array => [
            'recipient' => $full ? $mail->recipient_email : null,
            'at' => $full ? ($mail->sent_at ?? $mail->created_at)?->toIso8601String() : ($mail->sent_at ?? $mail->created_at)?->setTimezone('Europe/Zurich')->toDateString(),
            'type' => ! $full ? null : self::MAIL_TYPES[$mail->message_type] ?? $mail->message_type,
            'status' => self::MAIL_STATUS[$mail->status] ?? $mail->status,
            'mailer' => $mailer($mail->mailer),
        ])->all());
    }
}
