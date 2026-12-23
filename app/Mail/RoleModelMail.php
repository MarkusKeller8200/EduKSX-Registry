<?php

namespace App\Mail;

use App\Access\RoleRequests;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Mitteilung an die Schulleitung: auf das neue Rollenmodell umgeschaltet oder zurückgestellt (#322, Auflage 1373). Ohne Namen. */
final class RoleModelMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
    use RoutedMail;
    use TemplatedMail;

    public const TEMPLATE = 'rollenmodell';

    /** @param  'switched'|'returned'|'unfinished'  $kind */
    public function __construct(public readonly string $kind, public readonly string $reference) {}

    /**
     * @param  'switched'|'returned'|'unfinished'  $kind
     * @return bool false, wenn die Mitteilung niemanden erreicht; der Schritt ist trotzdem ausgeführt
     */
    public static function notify(string $kind, string $reference): bool
    {
        try {
            $address = RoleRequests::schoolHeadAddress();
            if ($address === null) {
                return false;
            }
            Mail::to($address)->queue(new self($kind, $reference));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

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
