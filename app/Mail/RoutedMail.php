<?php

namespace App\Mail;

use App\Support\MailRouting;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\SentMessage;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Mail von registry mit Mailart (#131): Der Mailer wird erst beim tatsächlichen Senden gewählt (`MailRouting::mailerFor`),
 * auch für Mails aus der Warteschlange, damit eine inzwischen inaktive, ungeprüfte oder gelöschte Verbindung nicht mehr
 * verwendet wird. Gesendet wird über die Factory, egal welcher Mailer übergeben wurde; `$this->mailer` hält danach den
 * tatsächlich verwendeten Mailer für das Mail-Protokoll (Auflage 554).
 */
trait RoutedMail
{
    abstract public function mailGroup(): MailGroup;

    /** Darf die Mail auf eine neue Anmeldung des Versandkontos warten (#1071)? Nicht, was bis dahin abgelaufen ist. */
    public function mayWait(): bool
    {
        return true;
    }

    /**
     * @param  Factory|Mailer  $mailer
     */
    public function send($mailer): ?SentMessage
    {
        $state = MailRouting::signInState($this->mailGroup());
        if ($state === 'waiting' && $this->mayWait()) {
            throw new MailWaiting;
        }
        if ($state !== null) {   // kein Ausweichen auf die Server-Einstellung
            throw new TransportException('Microsoft sign-in required.');
        }
        $this->mailer = MailRouting::mailerFor($this->mailGroup());

        return parent::send(app(Factory::class));
    }
}
