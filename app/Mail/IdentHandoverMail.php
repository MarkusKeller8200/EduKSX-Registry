<?php

namespace App\Mail;

use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Mitteilung an die Schulleitung: EduKSX-Ident führt die Schule oder nicht mehr (#433, Auflage 1401). Ohne Namen. */
final class IdentHandoverMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const TEMPLATE = 'ident-zuordnung';

    /** @param  'led'|'released'  $kind */
    public function __construct(public readonly string $kind, public readonly string $reference) {}

    protected function template(): array
    {
        return [self::TEMPLATE, $this->kind];
    }

    protected function templateValues(): array
    {
        return ['auftrag' => $this->reference];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
