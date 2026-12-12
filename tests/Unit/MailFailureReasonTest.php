<?php

namespace Tests\Unit;

use App\Support\MailFailureReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Klarer Grund der Testmail (#143, Auflage 346): Einordnung je Fehlerart; die Rohmeldung des Servers (erfunden)
 * erscheint nie in der Meldung.
 */
final class MailFailureReasonTest extends TestCase
{
    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function cases(): array
    {
        return [
            'anmeldung' => ['Expected response code "235" but got code "535", with message "535 5.7.3 Authentication unsuccessful für versand@schule.example".', 535, 'auth'],
            'verbindung' => ['Connection could not be established with host "smtp.schule.example:587": stream_socket_client(): Unable to connect', 0, 'connect'],
            'aufloesen' => ['Der Name des SMTP-Servers lässt sich nicht auflösen.', 0, 'connect'],
            'verschluesselung' => ['Unable to connect with STARTTLS: stream_socket_enable_crypto(): SSL operation failed', 0, 'tls'],
            'abgelehnt' => ['Expected response code "250" but got code "550", with message "550 5.7.60 SMTP; Client does not have permissions to send as this sender".', 550, 'rejected'],
            'ssl_abgewiesen' => ['Connection could not be established with host "ssl://smtp.schule.example:465": stream_socket_client(): Unable to connect to ssl://smtp.schule.example:465 (Connection refused)', 0, 'connect'],
            'starttls_pflicht' => ['Expected response code "250" but got code "530", with message "530 5.7.0 Must issue a STARTTLS command first".', 530, 'tls'],
            'unbekannt' => ['Etwas anderes', 0, 'unknown'],
        ];
    }

    #[DataProvider('cases')]
    public function test_einordnung_ohne_rohmeldung(string $raw, int $code, string $reason): void
    {
        $result = MailFailureReason::classify(new TransportException($raw, $code));
        $this->assertSame($reason, $result['reason']);
        $message = MailFailureReason::message($result['reason'], $result['code']);
        foreach (['schule.example', 'Authentication unsuccessful', 'stream_socket', 'permissions'] as $part) {
            $this->assertStringNotContainsString($part, $message);
        }
        if ($code >= 500) {
            $this->assertStringContainsString('(SMTP '.$code.')', $message);
        }
    }
}
