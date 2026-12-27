<?php

namespace App\Transition\Access;

use App\Access\AccountAdministration;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;

/**
 * Erlaubte Domains für die Adresse einer Klassenlehrperson (#85, Auflage 137; je Gemeinde seit #320): je
 * Primarschulgemeinde, zu deren Klassen die Lehrperson gehört, die «E-Mail-Domains der Lehrpersonen», die Domain der
 * Gemeinde und die Domain ihrer Funktionsadresse (nie eine Freemail-Domain). Nur wenn eine Gemeinde keine dieser
 * Angaben hat, gilt für sie die Vorgabe aus config/registry.php (leer; früher REGISTRY_TEACHER_EMAIL_DOMAINS). Die bisherige
 * Domain zählt nicht von selbst (sonst öffnete eine importierte Freemail-Adresse die ganze Domain, Auflage 170).
 * Erlaubt ist die Domain selbst oder eine Subdomain.
 */
final class TeacherEmailDomains
{
    /** Eine Domain ohne «@» und ohne Schema (wie das Feld «Domain» der Gemeinde, #158). */
    public const DOMAIN_PATTERN = '([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}';

    /** Kommagetrennte Liste von Domains (Einstellung und Feld der Gemeinde, #320). */
    public const LIST_PATTERN = '#^\\s*'.self::DOMAIN_PATTERN.'(\\s*,\\s*'.self::DOMAIN_PATTERN.')*\\s*,?\\s*$#i';

    /** @return list<string> */
    public static function for(TransitionTeacher $teacher): array
    {
        $municipalities = SendingMunicipality::query()
            ->whereIn('id', SendingSchool::query()->whereIn('id', TransitionClass::query()
                ->whereIn('id', TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->select('transition_class_id'))
                ->select('sending_school_id'))->select('sending_municipality_id'))
            ->get(['id', 'domain', 'contact_email', 'teacher_email_domains']);
        if ($municipalities->isEmpty()) {
            return self::configured();
        }
        $domains = [];
        foreach ($municipalities as $municipality) {
            array_push($domains, ...self::ofMunicipality($municipality));
        }

        return self::normalize($domains);
    }

    /**
     * Domains für Lehrpersonen einer Gemeinde (#320): eigene Angaben der Gemeinde, ohne solche der Rückfall aus der
     * Konfiguration.
     *
     * @return list<string>
     */
    public static function ofMunicipality(SendingMunicipality $municipality): array
    {
        $own = self::own($municipality);

        return $own !== [] ? $own : self::configured();
    }

    /**
     * Eigene Angaben der Gemeinde ohne Vorgabe: «E-Mail-Domains der Lehrpersonen», Domain und Domain der
     * Funktionsadresse, nie Freemail.
     *
     * @return list<string>
     */
    public static function own(SendingMunicipality $municipality): array
    {
        $own = self::split($municipality->teacher_email_domains);
        $own[] = (string) $municipality->domain;
        if ($municipality->contact_email !== null) {
            $own[] = self::domain($municipality->contact_email);
        }

        return array_values(array_filter(self::normalize($own),
            fn (string $domain): bool => ! in_array($domain, AccountAdministration::FREEMAIL_DOMAINS, true)));
    }

    /** @return list<string> Vorgabe aus config/registry.php (seit #320 ohne Umgebungsvariable, leer; Tests setzen sie) */
    public static function configured(): array
    {
        return self::normalize((array) config('registry.teacher_email.allowed_domains', []));
    }

    /** @return list<string> kommagetrennte Liste (auch Leerzeichen, Strichpunkt oder Zeilen) in Kleinbuchstaben */
    public static function split(?string $list): array
    {
        return self::normalize(preg_split('/[\s,;]+/', (string) $list) ?: []);
    }

    /**
     * @param  array<mixed>  $domains
     * @return list<string>
     */
    private static function normalize(array $domains): array
    {
        return array_values(array_unique(array_filter(array_map(fn (mixed $d): string => strtolower(trim((string) $d)), $domains))));
    }

    public static function allows(TransitionTeacher $teacher, string $email): bool
    {
        return self::matches($email, self::for($teacher));
    }

    /** @param  list<string>  $domains  Domain oder Subdomain davon */
    public static function matches(string $email, array $domains): bool
    {
        $domain = self::domain($email);
        if ($domain === '') {
            return false;
        }
        foreach ($domains as $allowed) {
            if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    public static function domain(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : strtolower(trim(substr($email, $at + 1)));
    }
}
