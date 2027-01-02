<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Zugänge im Übertritt enden in den nächsten 14 Tagen, weil sie ohne Organisation nur 90 Tage gelten (#1045, UT17). Nur Anzahl und Link. */
final class ExpiringAccessesMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public function __construct(public readonly int $count, public readonly string $url) {}

    protected function template(): array
    {
        return ['zugaenge-enden', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['anzahl' => (string) $this->count, 'link' => $this->url];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Reminders;
    }
}
