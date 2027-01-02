<?php

namespace App\Mail;

use App\Jobs\Middleware\HoldMailForSignIn;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Die Mail geht jetzt nicht hinaus, weil sich das Versandkonto erneut bei Microsoft anmelden muss (#1071). Aus der Warteschlange
 * wartet sie ({@see HoldMailForSignIn}), sonst gilt sie als nicht gesendet.
 */
final class MailWaiting extends TransportException
{
    public function __construct()
    {
        parent::__construct('Das Versandkonto muss sich erneut bei Microsoft anmelden.');
    }
}
