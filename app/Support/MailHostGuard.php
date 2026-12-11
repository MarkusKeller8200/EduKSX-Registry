<?php

namespace App\Support;

use Closure;

/**
 * Grundprüfung des SMTP-Servers einer Verbindung des E-Mail-Versands gegen Zugriffe ins interne Netz (SSRF, #107,
 * Auflage 284): beim Speichern und vor jeder Testmail. Abgelehnt werden
 *
 * - IP-Adressen statt eines Servernamens und Namen ohne Punkt (z. B. «localhost», «mailhog»),
 * - Namen, die auf eine nicht öffentliche Adresse zeigen (Loopback, privat, link-local, ULA, reserviert; IPv4 und
 *   IPv6, `FILTER_FLAG_GLOBAL_RANGE`),
 * - andere Ports als 25, 465, 587 und 2525.
 *
 * Ein Name, der sich (noch) nicht auflösen lässt, gilt als zulässig – der Versand scheitert dann ohnehin. Die Prüfung
 * ersetzt keine Netzregel: zwischen Prüfung und Versand kann sich die Auflösung ändern (DNS-Rebinding); die
 * Prüfung im Transport übernimmt seit 0.8 eduksx/core (`SmtpHost`, `eduksx.mail.smtp_private_hosts` aus).
 */
final class MailHostGuard
{
    /** Erlaubte Ports für SMTP. */
    public const PORTS = [25, 465, 587, 2525];

    /** @var (Closure(string): list<string>)|null Auflösung für Tests */
    private static ?Closure $resolver = null;

    /** Fehlermeldung zum Server, sonst null. */
    public static function hostError(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host === '') {
            return 'Bitte den Server angeben.';
        }
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return 'Bitte den Namen des Mailservers angeben, keine IP-Adresse.';
        }
        if (! str_contains($host, '.') || str_ends_with($host, '.localhost')) {
            return 'Nur öffentliche Mailserver mit vollständigem Namen (z. B. smtp.anbieter.ch) sind erlaubt.';
        }
        foreach (self::resolve($host) as $ip) {
            if (self::internal($ip)) {
                return 'Der Server zeigt auf eine interne Adresse; nur öffentliche Mailserver sind erlaubt.';
            }
        }

        return null;
    }

    /** Fehlermeldung zum Port, sonst null. */
    public static function portError(mixed $port): ?string
    {
        if (! is_numeric($port) || ! in_array((int) $port, self::PORTS, true)) {
            return 'Nur die Ports '.implode(', ', self::PORTS).' sind erlaubt.';
        }

        return null;
    }

    /** Nicht öffentliche Adresse (oder keine gültige)? */
    public static function internal(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false;
    }

    /** Nur für Tests: Auflösung ersetzen (null = DNS). */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return list<string> IPv4- und IPv6-Adressen des Namens */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }
        $ips = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
