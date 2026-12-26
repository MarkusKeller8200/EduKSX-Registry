<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Hinweis an die Kontoinhaberin bzw. den Kontoinhaber nach einer Änderung durch die Administration (Auflage 85):
 * E-Mail geändert (an die bisherige Adresse), zweiter Faktor zurückgesetzt, Rolle geändert, gesperrt, entsperrt; dazu
 * Verknüpfung mit EduKSX-Ident entstanden oder gelöst, neue freigegeben (#442) und Sperre aus EduKSX-Ident (#430)
 * oder nach 12 Monaten ohne Anmeldung (#432).
 * Dazu die Ankündigung, dass der Zugang einer Schulverwaltung Primar endet (1630). Ohne Links.
 */
final class AccountNoticeMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail {
        rendered as private fromTemplate;
    }

    public const SUBJECTS = [
        'email_changed' => 'Die E-Mail-Adresse Ihres Kontos wurde geändert',
        'mfa_reset' => 'Der zweite Faktor Ihres Kontos wurde zurückgesetzt',
        'role_changed' => 'Die Rolle Ihres Kontos wurde geändert',
        'disabled' => 'Ihr Konto wurde gesperrt',
        'enabled' => 'Ihr Konto wurde entsperrt',
        'ident_linked' => 'Ihr Konto wurde mit EduKSX-Ident verknüpft',
        'ident_unlinked' => 'Die Verknüpfung mit EduKSX-Ident wurde gelöst',
        'ident_unlinked_by_admin' => 'Die Verknüpfung mit EduKSX-Ident wurde gelöst',
        'ident_released' => 'Sie können Ihr Konto neu mit EduKSX-Ident verknüpfen',
        'ident_new_account' => 'Sie erhalten ein neues Konto',
        'ident_corrected' => 'Die Verknüpfung mit EduKSX-Ident wurde berichtigt',
        'ident_target' => 'Sie können Ihr Konto mit EduKSX-Ident verknüpfen',
        'ident_disabled' => 'Ihr Konto wurde gesperrt',
        'unused_disabled' => 'Ihr Konto wurde gesperrt',
        'ident_unused_disabled' => 'Ihr Konto wurde gesperrt',
        'ident_role_ended' => 'Ihr Konto wurde gesperrt',
        'ident_enabled' => 'Ihr Konto wurde entsperrt',
        'ident_role_returned' => 'Ihr Konto wurde entsperrt',
        'ident_not_returned' => 'Ihr Konto wurde gesperrt',
        'ident_reopened' => 'Ihr Konto wurde entsperrt',
        'ident_reopened_last' => 'Ihr Konto wurde ein letztes Mal entsperrt',
        'ident_reopened_reviewed' => 'Ihr Konto wurde ein letztes Mal entsperrt',
        'ident_login_extended' => 'Sie haben mehr Zeit für die Anmeldung',
        'ident_created' => 'Für Sie wurde ein Konto angelegt',
        'primary_access_deletion' => 'Ihr Konto für den Übertritt wird gelöscht',
        'primary_access_pause' => 'Der Zugang Ihrer Schulgemeinde wird ausgesetzt',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly string $accountName,
        public readonly ?string $roleLabel = null,
        public readonly ?string $dueOn = null,
    ) {}

    protected function template(): array
    {
        return ['konto-mitteilung', array_key_exists($this->kind, self::SUBJECTS) ? $this->kind : 'role_changed'];
    }

    protected function templateValues(): array
    {
        return ['name' => $this->accountName, 'rolle' => (string) $this->roleLabel, 'frist' => $this->dueOn ?? ''];
    }

    /**
     * Das Ende einer Frist steht immer in der Mitteilung, auch wenn die Schule den Text geändert hat (GR11, Auflage 1473).
     *
     * @return array{subject: string, body: string, source: string, values: array<string, string>}
     */
    protected function rendered(): array
    {
        $mail = $this->fromTemplate();
        $due = $this->dueOn ?? null;   // vor diesem Update eingereiht: ohne Wert
        if ($due !== null && ! str_contains($mail['body'], $due)) {
            $sentence = str_starts_with($this->kind, 'primary_access_') ? "\n\nDer Zugang endet am {$due}." : "\n\nMelden Sie sich bis {$due} mit EduKSX-Ident und einer Funktion der Schulverwaltung in der Registry an. Sonst wird das Konto danach wieder gesperrt.";
            $mail['body'] .= $sentence;
            $mail['source'] .= $sentence;
        }

        return $mail;
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
