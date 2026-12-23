<?php

namespace App\Mail;

use App\Access\AccessReviewNotice;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Fällige Überprüfung einer Zuweisung oder eines Halts (#425): ohne Kennung, Namen, Geschäftsnummer und Link. Wer sie
 * erhält, bestimmt {@see AccessReviewNotice}.
 */
final class AccessReviewMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    /** @param  array<string, string>  $values  anzahl und frist, nur bei «reviews_due» */
    public function __construct(public readonly string $kind, public readonly array $values = []) {}

    protected function template(): array
    {
        return ['zuweisungen-ueberpruefung', $this->kind];
    }

    protected function templateValues(): array
    {
        return $this->values + ['anzahl' => '', 'frist' => ''];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Account;
    }
}
