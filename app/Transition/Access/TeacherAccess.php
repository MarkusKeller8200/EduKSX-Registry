<?php

namespace App\Transition\Access;

use App\Access\RoleModel;
use App\Models\AccessLink;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use EduKSX\Core\Data\Actor;
use LogicException;

/**
 * Zugang der Klassenlehrperson zu ihrer Klasse, unabhängig davon, womit sie sich angemeldet hat (#510): mit einem Link oder mit ihrem Konto
 * über EduKSX-Ident ({@see TeacherAccounts}). Die Seiten fragen nur nach Klasse, Lehrperson und handelnder Person, nie nach dem Link.
 */
final readonly class TeacherAccess
{
    private function __construct(private AccessLink|TransitionAssignmentBinding $source, private ?User $account = null) {}

    public static function byLink(AccessLink $link): self
    {
        return new self($link);
    }

    public static function byAccount(TransitionAssignmentBinding $binding, User $account): self
    {
        return new self($binding, $account);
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
        return $this->account !== null ? new Actor('user', $this->account->id) : new Actor('access_link', $this->source->id);
    }

    /** Nur für das, was am Link selbst hängt (Kalenderabo); null = Zugang über EduKSX-Ident. */
    public function link(): ?AccessLink
    {
        return $this->source instanceof AccessLink ? $this->source : null;
    }

    /** Auftraggebende Person einer digitalen Unterschrift */
    public function initiator(): AccessLink|User
    {
        return $this->account ?? $this->link() ?? throw new LogicException('Zugang ohne Person.');
    }

    /** @return array<string, string> Kennung des Zugangs für das Sicherheitsprotokoll */
    public function reference(): array
    {
        return [$this->source instanceof AccessLink ? 'access_link_id' : 'binding_id' => $this->source->id];
    }

    /**
     * Die AHV-Nummer gibt es nur mit einem Link, über EduKSX-Ident auch nicht als Stand (Auflage 1540).
     */
    public function protectedData(): bool
    {
        return $this->source instanceof AccessLink;
    }

    /**
     * Die AHV-Nummer zur Kontrolle anzeigen (#1081, AH4)? Nur mit einem Link (UT14) und nur in Umgebungen ohne echte Daten: Der Code per
     * E-Mail genügt dafür nicht (UT9 m, Auflage 2755). Eine fehlende nachtragen geht weiter mit jedem Link.
     */
    public function readsSocialSecurityNumber(): bool
    {
        return $this->source instanceof AccessLink && RoleModel::withoutRealData();
    }

    /**
     * Beilage «Fördermassnahmen» (K4) öffnen und bearbeiten? Nie über EduKSX-Ident (Auflage 1540) und mit einem Link nur in Umgebungen
     * ohne echte Daten: Der Code per E-Mail genügt dafür nicht mehr (#1044, UT9 d, Auflage 2720). Sonst fehlt sie ganz, auch als Stand,
     * Zähler, PDF und Unterschrift. Mit dem Schalter dafür ({@see GuestSpecialNeeds}) gibt es sie nur auf der eigenen Seite des Kindes.
     */
    public function specialNeeds(): bool
    {
        return $this->source instanceof AccessLink && RoleModel::withoutRealData() && ! GuestSpecialNeeds::enabled();
    }
}
