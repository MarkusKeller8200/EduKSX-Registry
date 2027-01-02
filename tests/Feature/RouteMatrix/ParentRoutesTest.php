<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\ConversationSlot;
use App\Models\ParentAccess;
use App\Models\PlacementWish;
use App\Models\TransitionGuardian;
use App\Support\RegistrySettings;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Process\ConversationAppointments;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\RouteMatrix;
use Tests\Concerns\GuestSessions;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;

/**
 * Testmatrix: Elternzugang (/eltern) mit eigener Anmeldung über Link und Codes. Das Kind kommt aus der Sitzung, nie aus der Adresse;
 * eine fremde Kennung gibt es darum nur beim Gesuch und beim Gesprächsfenster. «Nur informationsberechtigt» ist die zu tiefe Rolle.
 */
final class ParentRoutesTest extends RouteMatrixCase
{
    use GuestSessions, ParentAccessFixtures, TransitionFixtures;

    private const OWN_CHILD = 'das Kind kommt aus der Sitzung; die Adresse trägt keine Kennung';

    private ?ConversationSlot $slot = null;

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/eltern/abgemeldet')
            ->actor('Mutter', fn () => $this->enterParent($this->mother))
            ->actor('Nur informationsberechtigt', fn () => $this->enterParent($this->father))
            ->actor('Mutter eines anderen Kindes', fn () => $this->enterParent($this->foreignGuardian))
            ->actor('Mutter, ohne Einladung mit Code', function (): void {
                app(Settings::class)->set([RegistrySettings::PARENT_PERSON_INVITATIONS => false], null);
                $this->enterParent($this->mother);
            })
            ->actor('Mutter, Klassenzuteilung offen', function (): void {
                // solange einer dieser Termine läuft, bleibt der übrige Elternzugang offen
                $this->round->forceFill(array_fill_keys(['transfer_talks_to_on', 'placement_requests_due_on', 'signatures_due_on', 'second_submission_due_on'], null) + ['placement_completed_at' => now()->subMinute(), 'class_announcement_on' => now()->toDateString()])->save();
                $this->enterParent($this->mother);
            });

        $this->guard($matrix, ['GET /eltern/uebersicht', 'GET /eltern/angaben'], as: 'Mutter',
            because: 'auch nur informationsberechtigte Personen lesen sie; '.self::OWN_CHILD);
        $this->guard($matrix, ['GET /eltern/klasse'], as: 'Mutter, Klassenzuteilung offen', because: 'alle Personen mit Zugang lesen sie; '.self::OWN_CHILD);
        $this->guard($matrix, [
            'POST /eltern/angaben/adresse', 'POST /eltern/angaben/bestaetigen', 'PUT /eltern/angaben/bildverwendung', 'POST /eltern/angaben/einladung',
            'DELETE /eltern/angaben/einladung', 'POST /eltern/angaben/einladung/code', 'PUT /eltern/angaben/freigabe', 'POST /eltern/angaben/korrektur',
            'GET /eltern/gesuch', 'POST /eltern/gesuch', 'GET /eltern/rueckmeldung', 'PUT /eltern/rueckmeldung',
            'GET /eltern/termin', 'DELETE /eltern/termin', 'GET /eltern/termin/kalender', 'POST /eltern/termin/verzicht', 'DELETE /eltern/termin/verzicht',
        ], as: 'Mutter', tooLow: 'Nur informationsberechtigt');
        $this->guard($matrix, ['POST /eltern/angaben/zweite-person'], as: 'Mutter, ohne Einladung mit Code', tooLow: 'Nur informationsberechtigt');
        $this->guard($matrix, ['POST /eltern/vorschau/mail/{key}' => ['params' => ['key' => 'eltern-person-einladung']]], as: 'Mutter', tooLow: 'Nur informationsberechtigt',
            because: 'Name einer Mailvorlage, kein Datensatz');
        $this->guard($matrix, [
            'POST /eltern/termin' => ['data' => fn (): array => ['slot' => (string) $this->slot?->id, 'shown' => ConversationSlots::shownAs($this->slot ?? $this->fail('Fenster fehlt.'))]],
            'DELETE /eltern/gesuch/{wish}',
        ], as: 'Mutter', tooLow: 'Nur informationsberechtigt', foreign: 'Mutter eines anderen Kindes');

        foreach ([
            'GET /eltern' => 'Startseite aus der E-Mail; liest das Token erst im Browser',
            'POST /eltern' => 'nimmt das Token des Links entgegen; die Antwort verrät nicht, ob es gilt',
            'GET /eltern/code' => 'Anmeldung, Schritt Papiercode; gleich für gültige und ungültige Links',
            'POST /eltern/code' => 'Anmeldung, prüft den Papiercode',
            'POST /eltern/code/anfordern' => 'Anmeldung, verlangt einen Code; gleiche Antwort für alle',
            'GET /eltern/einmalcode' => 'Anmeldung, Schritt Einmalcode',
            'POST /eltern/einmalcode' => 'Anmeldung, prüft den Einmalcode',
            'GET /eltern/adresse' => 'Bestätigung der E-Mail-Adresse; liest das Token erst im Browser',
            'POST /eltern/adresse' => 'Bestätigung der E-Mail-Adresse; gilt nur mit dem Token aus der E-Mail',
            'POST /eltern/abmelden' => 'beendet nur die eigene Sitzung',
            'GET /eltern/abgemeldet' => 'Hinweis nach dem Abmelden, ohne Personendaten',
            'GET /eltern/datenschutz' => 'Datenschutz in Kürze, ohne Personendaten',
            'GET /eltern/einladung' => 'Einladung der zweiten Person; liest das Token erst im Browser',
            'POST /eltern/einladung' => 'Einladung der zweiten Person, prüft Link und Code',
            'GET /eltern/einladung/angaben' => 'nur mit geprüfter Einladung in der Sitzung, sonst Weiterleitung auf die Einladung',
            'POST /eltern/einladung/angaben' => 'nur mit geprüfter Einladung in der Sitzung, sonst Weiterleitung auf die Einladung',
        ] as $route => $reason) {
            $matrix->public($route, $reason);
        }

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createClassWithStudents();
        $this->createGuardians();
        app(Settings::class)->set([
            RegistrySettings::PARENT_CLASS_ANNOUNCEMENT => 'true', RegistrySettings::PARENT_WISHES => true, RegistrySettings::PARENT_PERSON_INVITATIONS => true,
        ], null);
        $this->round->forceFill(['placement_requests_due_on' => now()->addDays(20)->toDateString()])->save();
        $this->student->forceFill(['street_address' => null, 'postal_code' => null, 'locality' => null])->save();
        $this->mother->forceFill(['details' => ['street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen']])->save();
        foreach ([$this->mother, $this->father, $this->foreignGuardian] as $guardian) {
            $this->prepareAccess($guardian);
        }
        $this->father->forceFill(['authority' => GuardianAuthority::Information])->save();

        $booked = $this->createSlot(10);
        $this->slot = $this->createSlot(11);
        app(ConversationAppointments::class)->book($this->student, $booked, ConversationSlots::shownAs($booked));
        $wish = new PlacementWish;
        $wish->forceFill(['transition_student_id' => $this->student->id, 'kind' => 'with_student', 'named_person' => 'Lia Beispielfreundin', 'source' => PlacementWish::SOURCE_PARENT,
            'submitted_by_guardian_id' => $this->mother->id, 'received_on' => now()->toDateString()])->save();
        $this->values = ['wish' => $wish->id];
    }

    private function createSlot(int $days): ConversationSlot
    {
        $slot = new ConversationSlot;
        $slot->forceFill(['transition_class_id' => $this->class->id, 'starts_at' => now()->addDays($days)->setTime(14, 0), 'duration_minutes' => 20, 'place' => 'Schulzimmer 12',
            'released_at' => now()])->save();

        return $slot;
    }

    /** Sitzung wie nach Link, Papiercode und Einmalcode. */
    private function enterParent(TransitionGuardian $guardian): void
    {
        $access = ParentAccess::query()->where('transition_guardian_id', $guardian->id)->sole();
        $now = now()->getTimestamp();
        $this->withSession([ParentSession::KEY => ['access_id' => $access->id, 'guest' => $this->guestSession($access), 'version' => $access->session_version, 'started_at' => $now, 'seen_at' => $now]]);
    }
}
