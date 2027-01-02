<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\AccessLink;
use App\Models\ConversationSlot;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondTalkPlan;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\DocumentPath;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\GuestSessions;
use Tests\Concerns\TransitionFixtures;

/**
 * Testmatrix: Bereich der Klassenlehrperson (/uebertritt) mit eigener Anmeldung über Link und Code. Es gibt nur diese eine Rolle; die
 * fremde Kennung prüft die Klassenlehrperson der Klasse 6b an Kindern der Klasse 6a.
 */
final class TeacherRoutesTest extends RouteMatrixCase
{
    use GuestSessions, TransitionFixtures;

    private const ONE_ROLE = 'im Bereich gibt es nur die Klassenlehrperson, keine tiefere Rolle';

    private const OWN_CLASS = self::ONE_ROLE.'; die Klasse kommt aus der Sitzung, die Adresse trägt keine Kennung';

    private ?ConversationSlot $slot = null;

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/uebertritt')
            ->actor('Klassenlehrperson 6a', fn () => $this->enterTeacher($this->class))
            ->actor('Klassenlehrperson 6a, frühere Blätter', function (): void {
                $this->useLegacyForms();
                $this->enterTeacher($this->class);
            })
            ->actor('Klassenlehrperson 6b', fn () => $this->enterTeacher($this->foreignStudent->transitionClass));

        $this->guard($matrix, [
            'GET /uebertritt/ablauf', 'GET /uebertritt/leitfaden', 'GET /uebertritt/statistik', 'GET /uebertritt/terminplan', 'GET /uebertritt/uebersicht',
            'GET /uebertritt/unterschriften', 'GET /uebertritt/unterschriften/blaetter.pdf', 'GET /uebertritt/zuteilung', 'GET /uebertritt/gespraeche',
            'GET /uebertritt/terminfenster', 'PUT /uebertritt/terminfenster/kalender', 'DELETE /uebertritt/terminfenster/kalender',
            'GET /uebertritt/terminfenster/kalender/belegt', 'POST /uebertritt/terminplan/abo', 'DELETE /uebertritt/terminplan/abo',
            'POST /uebertritt/klasse/abschliessen', 'POST /uebertritt/gespraeche-bestaetigen', 'POST /uebertritt/gespraeche/fenster',
            'POST /uebertritt/gespraeche/fenster/freigeben', 'GET /uebertritt/eltern', 'POST /uebertritt/eltern/bestaetigungen', 'POST /uebertritt/eltern/briefe',
            'GET /uebertritt/eltern/briefe/vorschau.pdf', 'POST /uebertritt/eltern/einladen', 'PUT /uebertritt/eltern/freigabe', 'PUT /uebertritt/eltern/text',
            // alte Adresse, leitet auf die Übersicht weiter
            'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /uebertritt/klasse',
        ], as: 'Klassenlehrperson 6a', because: self::OWN_CLASS);
        $this->guard($matrix, [
            'GET /uebertritt/vorlagen/{template}' => ['params' => ['template' => 'v8-personaldaten']],
            'POST /uebertritt/vorschau/mail/{key}/{variant?}' => ['params' => ['key' => 'eltern-zugang', 'variant' => 'standard']],
        ], as: 'Klassenlehrperson 6a', because: self::ONE_ROLE.'; Name einer Vorlage, kein Datensatz');

        $decision = ['params' => ['document' => DocumentPath::FIRST]];
        $this->guard($matrix, [
            'POST /uebertritt/eltern/kinder/{student}/einladen', 'POST /uebertritt/eltern/{guardian}/anmeldung', 'POST /uebertritt/eltern/{guardian}/bestaetigung',
            'POST /uebertritt/eltern/{guardian}/brief', 'GET /uebertritt/eltern/{guardian}/brief/vorschau.pdf', 'POST /uebertritt/eltern/{guardian}/kein-zugang',
            'POST /uebertritt/eltern/{guardian}/widerruf', 'POST /uebertritt/eltern/{guardian}/widerruf-aufheben', 'POST /uebertritt/eltern/eingaben/{pending}/bestaetigen', 'POST /uebertritt/eltern/eingaben/{pending}/verwerfen', 'POST /uebertritt/eltern/{guardian}/zugang',
            'PUT /uebertritt/gespraeche/fenster/{slot}', 'DELETE /uebertritt/gespraeche/fenster/{slot}',
            'PUT /uebertritt/gespraeche/fenster/serie/{series}' => ['data' => fn (): array => ['date' => now()->addDays(12)->toDateString(), 'time' => '15:00'] + $this->versions()],
            'DELETE /uebertritt/gespraeche/fenster/serie/{series}' => ['data' => fn (): array => $this->versions()],
            'PUT /uebertritt/gespraeche/{student}', 'DELETE /uebertritt/gespraeche/{student}', 'GET /uebertritt/gespraeche/{student}/personen',
            'GET /uebertritt/kinder/{student}', 'PUT /uebertritt/kinder/{student}', 'POST /uebertritt/kinder/{student}/abschliessen', 'PUT /uebertritt/kinder/{student}/ahv-nummer', 'PUT /uebertritt/kinder/{student}/eltern/{position}/einwilligung',
            'GET /uebertritt/kinder/{student}/einwilligung.pdf', 'GET /uebertritt/kinder/{student}/weitere-angaben.pdf',
            'POST /uebertritt/kinder/{student}/ahv-nummer/anzeigen', 'POST /uebertritt/kinder/{student}/ahv-nummer/abweichung',
            'POST /uebertritt/kinder/{student}/eltern-mail/{document}' => $decision, 'DELETE /uebertritt/kinder/{student}/eltern-mail/{document}' => $decision,
            'POST /uebertritt/kinder/{student}/eltern-mail/{document}/senden' => $decision,
            'GET /uebertritt/kinder/{student}/entscheid-{decision}.pdf' => ['params' => ['decision' => DocumentPath::FIRST]],
            'GET /uebertritt/kinder/{student}/personaldaten.pdf', 'POST /uebertritt/kinder/{student}/gespraech/anfrage',
            'PUT /uebertritt/kinder/{student}/gespraech/termin', 'GET /uebertritt/kinder/{student}/gespraech/termin/einladung.pdf',
            'GET /uebertritt/kinder/{student}/rueckseite', 'PUT /uebertritt/kinder/{student}/rueckseite', 'GET /uebertritt/kinder/{student}/rueckseite.pdf',
            'POST /uebertritt/kinder/{student}/standortgespraech/mail', 'POST /uebertritt/kinder/{student}/unterschrift', 'POST /uebertritt/kinder/{student}/unterschrift-vor-ort',
            'GET /uebertritt/kinder/{student}/unterschrift-vor-ort/code', 'POST /uebertritt/kinder/{student}/wuensche', 'DELETE /uebertritt/kinder/{student}/wuensche/{wish}',
            'PUT /uebertritt/zuteilung/{student}',
        ], as: 'Klassenlehrperson 6a', foreign: 'Klassenlehrperson 6b', because: self::ONE_ROLE);

        $this->guard($matrix, ['GET /uebertritt/kinder/{student}/formular.pdf'], as: 'Klassenlehrperson 6a, frühere Blätter', foreign: 'Klassenlehrperson 6b', because: self::ONE_ROLE);

        foreach ([
            'GET /uebertritt' => 'Startseite aus der E-Mail; liest das Token erst im Browser',
            'POST /uebertritt/einladung' => 'nimmt das Token des Links entgegen',
            'GET /uebertritt/code' => 'Anmeldung, Schritt Einmalcode',
            'POST /uebertritt/code' => 'Anmeldung, prüft den Einmalcode',
            'POST /uebertritt/code/senden' => 'Anmeldung, sendet den Einmalcode an die hinterlegte Adresse',
            'POST /uebertritt/abmelden' => 'beendet nur die eigene Sitzung',
        ] as $route => $reason) {
            $matrix->public($route, $reason);
        }

        return $matrix;
    }

    protected function scene(): void
    {
        Http::preventStrayRequests();
        config(['registry.parents.enabled' => true, 'registry.parent_mail.enabled' => true,
            'registry.features.'.Features::DEEPSIGN => true, 'registry.features.'.Features::ONSITE_SIGNATURE => true]);
        $this->createClassWithStudents();
        app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => true], null);
        $other = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'klp.6b@schule.example', 'family_name' => 'Nachbar', 'given_name' => 'Nils']);
        $otherClass = $this->foreignStudent->transitionClass;
        TransitionClassTeacher::factory()->create(['transition_class_id' => $otherClass->id, 'transition_teacher_id' => $other->id]);
        app(InvitationService::class)->issue($this->class, $this->teacher);
        app(InvitationService::class)->issue($otherClass, $other);

        $this->requireSpecialNeeds($this->student, create: true);
        // abgeschlossen ist nur das zweite Kind, für die Blätter zum Unterschreiben; beim ersten bleibt die Beilage offen
        TransitionForm::factory()->create(['transition_student_id' => TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->sole()->id,
            'submitted_at' => now()]);
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil',
            'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        $access = (new ParentAccess)->forceFill(['transition_student_id' => $this->student->id, 'transition_guardian_id' => $guardian->id]);
        $access->save();
        $pending = (new ParentPendingSubmission)->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $access->id,
            'kind' => ParentPendingSubmission::WAIVER, 'subject' => '', 'payload' => [], 'received_at' => now()]);
        $pending->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id]);
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id]);
        $wish = PlacementWish::factory()->create(['transition_student_id' => $this->student->id]);
        $this->slot = new ConversationSlot;
        $this->slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays(10)->setTime(14, 0), 'duration_minutes' => 20, 'series_id' => (string) Str::uuid7()])->save();
        $this->values = ['student' => $this->student->id, 'guardian' => $guardian->id, 'position' => '1', 'pending' => $pending->id, 'wish' => $wish->id, 'slot' => $this->slot->id, 'series' => (string) $this->slot->series_id];
    }

    /** @return array<string, mixed> angezeigte Fenster der Serie mit ihrem Stand */
    private function versions(): array
    {
        return ['slots' => [['id' => (string) $this->slot?->id, 'lock_version' => 0]]];
    }

    /** Sitzung wie nach Link und Code. */
    private function enterTeacher(TransitionClass $class): void
    {
        $now = now()->getTimestamp();
        $link = AccessLink::query()->where('transition_class_id', $class->id)->sole();
        $this->withSession([TransitionSession::KEY => ['link_id' => $link->id, 'guest' => $this->guestSession($link), 'started_at' => $now, 'seen_at' => $now, 'code_at' => $now]]);
    }
}
