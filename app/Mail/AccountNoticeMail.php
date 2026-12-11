<?php

namespace App\Mail;

use App\Support\RegistrySettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an die Kontoinhaberin bzw. den Kontoinhaber nach einer Änderung durch die Administration (Auflage 85):
 * E-Mail geändert (an die bisherige Adresse), zweiter Faktor zurückgesetzt, Rolle geändert, gesperrt, entsperrt.
 * Ohne Links.
 */
final class AccountNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use RoutedMail;

    public const SUBJECTS = [
        'email_changed' => 'Die E-Mail-Adresse Ihres Kontos wurde geändert',
        'mfa_reset' => 'Der zweite Faktor Ihres Kontos wurde zurückgesetzt',
        'role_changed' => 'Die Rolle Ihres Kontos wurde geändert',
        'disabled' => 'Ihr Konto wurde gesperrt',
        'enabled' => 'Ihr Konto wurde entsperrt',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly ?string $roleLabel = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECTS[$this->kind] ?? 'Änderung an Ihrem Konto');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.account-notice', with: [
            'school' => RegistrySettings::school()['name'],
            'contact' => (string) config('registry.contact.office'),
        ]);
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
