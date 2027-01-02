<?php

namespace Tests\Concerns;

use App\Mail\InvitationMail;
use App\Mail\OneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\InvitationService;
use Illuminate\Support\Facades\Mail;

/**
 * Erfundene Einschulung mit einer Klasse, Klassenlehrperson und Kindern sowie Anmeldung der Lehrperson über Link und Code.
 * Voraussetzung: Mail::fake() im Test.
 */
trait TransitionFixtures
{
    use GivesHandoverConsent;

    protected TransitionRound $round;

    protected TransitionClass $class;

    protected TransitionTeacher $teacher;

    protected TransitionStudent $student;

    protected TransitionStudent $foreignStudent;

    /** Einschulung mit den Blättern vor V8 (#825): Formular der Sekundarschule mit Rückseite */
    protected function useLegacyForms(): void
    {
        $this->round->forceFill(['form_version' => TransitionRound::FORMS_LEGACY])->save();
        $this->student->unsetRelation('round');
    }

    protected function createClassWithStudents(): void
    {
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => (int) now()->year + 1,
            'submission_due_on' => now()->addMonths(2)->subDay()->nextWeekday()->toDateString(),
            // immer ein Werktag: sonst hängt der Wochenend-Hinweis des Terminplans vom Tagesdatum ab (#335)
            'links_valid_until_on' => now()->addMonths(4)->subDay()->nextWeekday()->toDateString(),
        ]);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6a']);
        $this->teacher = TransitionTeacher::factory()->create([
            'transition_round_id' => $this->round->id, 'email' => 'klp.6a@example.org', 'family_name' => 'Lehrperson', 'given_name' => 'Klara',
        ]); // feste Namen: der Test prüft, dass Kindernamen nicht in der Mail stehen (keine zufällige Kollision)
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $this->teacher->id]);
        $this->student = TransitionStudent::factory()->withSocialSecurityNumber()->create([
            'transition_class_id' => $this->class->id, 'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
        ]);
        TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Testerin', 'given_name' => 'Léa']);
        // Kind einer anderen Klasse derselben Einschulung (BOLA)
        $other = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6b']);
        $this->foreignStudent = TransitionStudent::factory()->create(['transition_class_id' => $other->id, 'family_name' => 'Fremdklasse', 'given_name' => 'Tim']);
    }

    /**
     * Zusatzformular (Rückseite) für die Kinder als erforderlich vermerken (Z7, #202), wie es die Klassenlehrperson im
     * Formular tut: bestehende Formulare sofort, später angelegte beim Anlegen (Factory oder Speichern der KLP), sofern
     * der Test den Schalter nicht selbst setzt. Mit $create wird das Formular (Stand 0) gleich angelegt.
     */
    protected function requireSpecialNeeds(TransitionStudent $student, bool $create = false): void
    {
        $students = [$student];
        $ids = array_map(fn (TransitionStudent $s): string => $s->id, $students);
        if ($create) {
            foreach ($ids as $id) {
                TransitionForm::query()->firstOrCreate(['transition_student_id' => $id]);
            }
        }
        TransitionForm::query()->whereIn('transition_student_id', $ids)->get()
            ->each(fn (TransitionForm $f) => $f->forceFill(['special_needs_required' => true])->saveQuietly());
        TransitionForm::creating(function (TransitionForm $form) use ($ids): void {
            if (in_array($form->transition_student_id, $ids, true) && ! $form->isDirty('special_needs_required')) {
                $form->special_needs_required = true;
            }
        });
        foreach ($students as $student) {
            $student->unsetRelation('form');
        }
    }

    /** Einladung ausstellen und das Token aus der (gefälschten) Mail lesen. */
    protected function inviteTeacher(): string
    {
        app(InvitationService::class)->issue($this->class, $this->teacher);
        $link = null;
        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$link): bool {
            $link = $mail->link;

            return true;
        });
        $this->assertIsString($link);

        return substr((string) $link, (int) strpos((string) $link, '#t=') + 3);
    }

    /** Code anfordern und aus der letzten Code-Mail lesen. */
    protected function requestCode(): string
    {
        $this->post('/uebertritt/code/senden')->assertRedirect();
        $code = null;
        Mail::assertSent(OneTimeCodeMail::class, function (OneTimeCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });
        $this->assertIsString($code);

        return (string) $code;
    }

    /** Ganze Anmeldung der Klassenlehrperson; gibt den Link zurück. */
    protected function signInTeacher(): AccessLink
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token])->assertRedirect('/uebertritt/code');
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');

        return AccessLink::query()->where('transition_class_id', $this->class->id)->whereNull('revoked_at')->firstOrFail();
    }
}
