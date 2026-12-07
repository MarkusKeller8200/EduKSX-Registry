<?php

namespace App\Transition\Access;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;

/**
 * Erlaubte Domains für die Adresse einer Klassenlehrperson (#85, Auflage 137): Liste aus der Konfiguration
 * (registry.teacher_email.allowed_domains) und die Domain der Funktionsadresse jeder Primarschulgemeinde, zu deren
 * Klassen die Lehrperson gehört. Die bisherige Domain zählt nicht von selbst (sonst öffnete eine importierte
 * Freemail-Adresse die ganze Domain, Auflage 170). Erlaubt ist die Domain selbst oder eine Subdomain.
 */
final class TeacherEmailDomains
{
    /** @return list<string> */
    public static function for(TransitionTeacher $teacher): array
    {
        $domains = (array) config('registry.teacher_email.allowed_domains', []);
        $contacts = SendingMunicipality::query()
            ->whereIn('id', SendingSchool::query()->whereIn('id', TransitionClass::query()
                ->whereIn('id', TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)->select('transition_class_id'))
                ->select('sending_school_id'))->select('sending_municipality_id'))
            ->whereNotNull('contact_email')->pluck('contact_email');
        foreach ($contacts as $contact) {
            $domains[] = self::domain((string) $contact);
        }

        return array_values(array_unique(array_filter(array_map(fn (mixed $d): string => strtolower(trim((string) $d)), $domains))));
    }

    public static function allows(TransitionTeacher $teacher, string $email): bool
    {
        $domain = self::domain($email);
        if ($domain === '') {
            return false;
        }
        foreach (self::for($teacher) as $allowed) {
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
