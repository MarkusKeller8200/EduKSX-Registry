<?php

namespace App\Support;

use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\Transport\ConnectionTransport;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Throwable;

/**
 * Klarer Grund einer fehlgeschlagenen Testmail (#143, Entscheid Markus 12.12.2026: vorläufig in registry, bis Core
 * einen eigenen Baustein hat). Core meldet nur den Klassennamen; registry ordnet den Fehler ein: beim Anbieter-API über
 * die Klasse aus Core (AuthenticationFailed, SendRejected), bei SMTP über einen Verbindungsaufbau ohne Versand
 * (Verbindung, Verschlüsselung, Anmeldung). Gelingt der Aufbau, lag es an Absender oder Empfänger.
 *
 * Datenschutz (Auflage 346): Meldung und Protokoll enthalten nur einen festen Text je Grund und höchstens den
 * numerischen SMTP-Code, nie die Antwort des Servers, Server, Benutzer, Adressen oder Zugangsdaten. Die Rohmeldung dient
 * nur zum Einordnen und wird nicht weitergegeben.
 */
final class MailFailureReason
{
    /** Sekunden für den Verbindungsaufbau zur Einordnung. */
    public const PROBE_TIMEOUT = 10.0;

    /** Grund → Text für die Meldung. */
    public const LABELS = [
        'auth' => 'Benutzername oder Passwort falsch bzw. Anmeldung nicht erlaubt (z. B. App-Passwort oder SMTP-Anmeldung beim Anbieter ausgeschaltet).',
        'connect' => 'Server oder Port nicht erreichbar.',
        'tls' => 'Die Verschlüsselung passt nicht zum Port (465 = SSL/TLS, 587 = STARTTLS) oder das Zertifikat ist ungültig.',
        'rejected' => 'Der Server hat die Mail abgelehnt: Absender nicht erlaubt (z. B. «Senden als» fehlt) oder Empfänger abgelehnt.',
        'api_auth' => 'Anmeldung beim Dienst abgelehnt: Mandant, Client-ID, Secret bzw. Schlüssel oder Delegation prüfen.',
        'api_rejected' => 'Der Dienst hat den Versand abgelehnt: Berechtigung zum Senden oder Absender prüfen.',
        'unknown' => 'Unbekannter Fehler.',
    ];

    /**
     * Grund aus der Meldung von Core (Klassenname) und, bei SMTP, aus einem Verbindungsaufbau ohne Versand.
     *
     * @return array{reason: string, code: int|null}
     */
    public static function diagnose(MailConnection $connection, string $coreMessage): array
    {
        if (str_contains($coreMessage, 'AuthenticationFailed')) {
            return ['reason' => 'api_auth', 'code' => null];
        }
        if (str_contains($coreMessage, 'SendRejected')) {
            return ['reason' => 'api_rejected', 'code' => null];
        }
        if ($connection->provider !== 'smtp') {
            return ['reason' => 'unknown', 'code' => null];
        }

        return self::probe($connection);
    }

    /**
     * Verbindung aufbauen, verschlüsseln und anmelden, ohne eine Mail zu senden.
     *
     * @return array{reason: string, code: int|null}
     */
    public static function probe(MailConnection $connection): array
    {
        try {
            $transport = ConnectionTransport::inner($connection, new NullLogger);
            if (! $transport instanceof SmtpTransport) {
                return ['reason' => 'unknown', 'code' => null];
            }
            // eigener kurzer Timeout, damit die Einordnung die Wartezeit nicht verdoppelt
            $stream = $transport->getStream();
            if ($stream instanceof SocketStream) {
                $stream->setTimeout(self::PROBE_TIMEOUT);
            }
            $transport->start();
            $transport->stop();
        } catch (Throwable $e) {
            return self::classify($e);
        }

        // Aufbau und Anmeldung gehen: abgelehnt wurde der Versand selbst (MAIL FROM oder RCPT TO)
        return ['reason' => 'rejected', 'code' => null];
    }

    /**
     * Fehler beim Aufbau einordnen. Die Rohmeldung wird nur gelesen, nie zurückgegeben.
     *
     * @return array{reason: string, code: int|null}
     */
    public static function classify(Throwable $e): array
    {
        $code = $e->getCode();
        $smtp = is_int($code) && $code >= 200 && $code <= 599 ? $code : null;
        // «ssl://host» steht bei SSL/TLS ab Verbindungsaufbau in jeder Meldung, auch bei «Connection refused»
        $text = str_replace(['ssl://', 'tls://'], '', strtolower($e->getMessage()));

        if (in_array($smtp, [534, 535, 538], true) || str_contains($text, 'authenticat') || str_contains($text, 'username')) {
            return ['reason' => 'auth', 'code' => $smtp];
        }
        // 530 «Must issue STARTTLS» gehört zur Verschlüsselung
        foreach (['ssl', 'tls', 'certificate', 'crypto', 'handshake'] as $needle) {
            if (str_contains($text, $needle)) {
                return ['reason' => 'tls', 'code' => $smtp];
            }
        }
        foreach (['could not be established', 'timed out', 'timeout', 'getaddrinfo', 'name or service', 'connection refused', 'unable to connect', 'network is unreachable', 'nicht erlaubt', 'interne adresse', 'nicht aufl'] as $needle) {
            if (str_contains($text, $needle)) {
                return ['reason' => 'connect', 'code' => $smtp];
            }
        }
        if ($smtp === 530) {
            return ['reason' => 'auth', 'code' => $smtp];
        }
        if ($smtp !== null && $smtp >= 550) {
            return ['reason' => 'rejected', 'code' => $smtp];
        }

        return ['reason' => 'unknown', 'code' => $smtp];
    }

    /** Meldung für die Oberfläche: fester Text, höchstens mit SMTP-Code. */
    public static function message(string $reason, ?int $code): string
    {
        $label = self::LABELS[$reason] ?? self::LABELS['unknown'];

        return 'Die Testmail ging nicht durch: '.$label.($code !== null ? ' (SMTP '.$code.')' : '');
    }
}
