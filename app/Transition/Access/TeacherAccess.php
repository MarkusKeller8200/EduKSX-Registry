<?php

namespace App\Transition\Access;

use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use EduKSX\Core\Data\Actor;

/**
 * Zugang der Klassenlehrperson zu ihrer Klasse, unabhängig davon, womit sie sich angemeldet hat (#510, Paket 6a). Heute immer mit
 * einem Link; mit Paket 6g kommt der Zugang über EduKSX-Ident dazu. Die Seiten fragen nur nach Klasse, Lehrperson und handelnder
 * Person, nie nach dem Link.
 */
final readonly class TeacherAccess
{
    private function __construct(private AccessLink $source) {}

    public static function byLink(AccessLink $link): self
    {
        return new self($link);
    }

    public function classId(): string
    {
        return $this->source->transition_class_id;
    }

    public function transitionClass(): TransitionClass
    {
        return $this->source->transitionClass;
    }

    public function teacherId(): string
    {
        return $this->source->transition_teacher_id;
    }

    public function teacher(): TransitionTeacher
    {
        return $this->source->teacher;
    }

    /** Handelnde Person in Historie und Sicherheitsprotokoll. */
    public function actor(): Actor
    {
        return new Actor('access_link', $this->source->id);
    }

    /** Nur für das, was am Link selbst hängt: Kalenderabo, Auftrag zur Unterschrift. */
    public function link(): AccessLink
    {
        return $this->source;
    }
}
