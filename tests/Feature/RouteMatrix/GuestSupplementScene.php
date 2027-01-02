<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Access\GuestEntries;
use EduKSX\Core\Access\GuestStep;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\GuestSessions;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;

/** Beilage «Fördermassnahmen» ohne Konto (#1044): eingeschaltet für die Lehrperson der Klasse 6a, mit gültigem Code. Alle Angaben sind erfunden. */
trait GuestSupplementScene
{
    use GuestSessions, RoleModelFixtures, TransitionFixtures;

    private User $head;

    private User $issuer;

    /** @var array<string, string> Klasse → Sitzung */
    private array $guests = [];

    protected function scene(): void
    {
        Mail::fake();
        config(['eduksx.guest_access.sensitive_entry' => true]);
        $this->createClassWithStudents();
        $other = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'klp.6b@schule.example', 'family_name' => 'Nachbar', 'given_name' => 'Nils']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->foreignStudent->transition_class_id, 'transition_teacher_id' => $other->id]);
        app(InvitationService::class)->issue($this->class, $this->teacher);
        app(InvitationService::class)->issue($this->foreignStudent->transitionClass, $other);
        $this->switchOn();
        $this->head = $this->account('administration.pupils_head');
        $this->issuer = $this->account('administration.pupils');
        $second = $this->account('pedagogy.principal');

        $link = $this->linkOf($this->class);
        $this->login($this->head);
        GuestSpecialNeeds::request($this->class, [$link->id], $this->head);
        $this->login($second);
        GuestSpecialNeeds::confirm($this->class, (string) GuestEntries::open($this->class->organization_id)[0]['batch_id'], [$link->id], $second);
        $this->values = ['class' => $this->class->id, 'link' => $link->id, 'student' => $this->student->id];
    }

    private function linkOf(TransitionClass $class): AccessLink
    {
        return AccessLink::query()->where('transition_class_id', $class->id)->sole();
    }

    /** Sitzung wie nach Link und Code; mit $confirmed auch der Code der Schulverwaltung. */
    private function enterGuest(TransitionClass $class, bool $confirmed = false): void
    {
        $link = $this->linkOf($class);
        $now = now()->getTimestamp();
        $guest = $this->guestSession($link);
        $this->withSession([TransitionSession::KEY => ['link_id' => $link->id, 'guest' => $guest, 'started_at' => $now, 'seen_at' => $now, 'code_at' => $now]]);
        if ($confirmed) {
            $this->assertTrue(GuestStep::confirm($guest, $link->organization_id, GuestSpecialNeeds::issueCode($link, GuestAccess::PHONE, $this->issuer)));
        }
    }
}
