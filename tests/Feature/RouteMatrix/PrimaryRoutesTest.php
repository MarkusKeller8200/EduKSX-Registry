<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\DeliveryReviewGrant;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\PrimaryOfficeProfile;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityLogo;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\Http;

/**
 * Testmatrix: Schulverwaltung einer Primarschulgemeinde (/primar). Fremd ist eine andere Gemeinde derselben Einschulung, für die Adressen
 * der Einschulung selbst eine Gemeinde ohne Lieferauftrag. Den Vorschlag für einen Zugang über EduKSX-Ident prüft {@see TransitionAccessRoutesTest}.
 */
final class PrimaryRoutesTest extends RouteMatrixCase
{
    /** @var array<string, string> Bezeichnung → Kennung des Kontos */
    private array $accounts = [];

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/anmelden');
        foreach (['Schulverwaltung', 'Admin der Gemeinde', 'andere Gemeinde', 'Admin der anderen Gemeinde', 'Gemeinde ohne Auftrag', 'Administration Sek'] as $name) {
            $matrix->actor($name, fn () => $this->enterAs($this->accounts[$name]));
        }
        $tooLow = 'Administration Sek';   // alle Rechte der Sekundarschule, keines der Primarschule

        $this->guard($matrix, [
            'GET /primar', 'GET /primar/ablauf', 'GET /primar/statistik', 'GET /primar/terminplan', 'GET /primar/vorlage-liste.xlsx', 'GET /primar/gemeinde', 'GET /primar/gemeinde/musterbrief.pdf',
        ], as: 'Schulverwaltung', tooLow: $tooLow);
        $this->guard($matrix, [
            'GET /primar/aktuell/{part}' => ['params' => ['part' => 'kinder']], 'GET /primar/gemeinde/logo/{purpose}' => ['params' => ['purpose' => 'document']],
        ], as: 'Schulverwaltung', tooLow: $tooLow, because: 'gilt immer für die eigene Gemeinde, die Adresse nennt keine');

        $head = ['data' => fn (): array => ['school_id' => $this->values['school'], 'given_name' => 'Hanna', 'family_name' => 'Hausleitung', 'email' => 'leitung@beispielhausen.example', 'lock_version' => 0]];

        // Einschulung der eigenen Lieferung
        $this->guard($matrix, [
            'POST /primar/einschulungen/{round}/abschliessen',
            'GET|POST /primar/einschulungen/{round}/kinder', 'POST /primar/einschulungen/{round}/kinder/klasse', 'GET /primar/einschulungen/{round}/kinder/neu',
            'GET|POST /primar/einschulungen/{round}/klassen', 'POST /primar/einschulungen/{round}/schulhaeuser', 'POST /primar/einschulungen/{round}/schulleitungen' => $head,
            'GET|POST /primar/einschulungen/{round}/liste', 'POST /primar/einschulungen/{round}/listen/lernende', 'POST /primar/einschulungen/{round}/listen/personal',
            'POST /primar/einschulungen/{round}/liste/escola/anmelden', 'POST /primar/einschulungen/{round}/liste/escola/methode', 'POST /primar/einschulungen/{round}/liste/escola/code',
            'POST /primar/einschulungen/{round}/liste/escola/code/erneut', 'POST /primar/einschulungen/{round}/liste/escola/laden', 'POST /primar/einschulungen/{round}/liste/escola/excel',
        ], as: 'Schulverwaltung', tooLow: $tooLow, foreign: 'Gemeinde ohne Auftrag');
        // Geschützte Angaben und Dateien: nur das freigegebene Konto (#1031)
        $this->guard($matrix, [
            'POST /primar/einschulungen/{round}/listen/lernende/geschuetzt', 'POST /primar/einschulungen/{round}/listen/lernende/excel' => ['data' => ['groups' => []]],
            'POST /primar/einschulungen/{round}/listen/personal/excel',
        ], as: 'Schulverwaltung', tooLow: [$tooLow, 'Admin der Gemeinde'], foreign: 'Gemeinde ohne Auftrag');
        $this->guard($matrix, ['POST /primar/einschulungen/{round}/liste/escola/abmelden'], as: 'Schulverwaltung', tooLow: $tooLow,
            because: 'beendet nur die eigene Anmeldung bei Escola, ohne die Einschulung zu lesen; die Zielseite prüft den Auftrag');

        // Datensätze der eigenen Gemeinde
        $this->guard($matrix, [
            'GET|PUT|DELETE /primar/einschulungen/{round}/kinder/{student}', 'PUT /primar/einschulungen/{round}/kinder/{student}/bista',
            'PUT|DELETE /primar/einschulungen/{round}/klassen/{class}', 'POST /primar/einschulungen/{round}/klassen/{class}/lehrpersonen', 'DELETE /primar/einschulungen/{round}/klassen/{class}/lehrpersonen/{teacher}',
            'PUT|DELETE /primar/einschulungen/{round}/lehrpersonen/{teacher}', 'PUT|DELETE /primar/einschulungen/{round}/schulhaeuser/{school}', 'PUT|DELETE /primar/einschulungen/{round}/schulleitungen/{head}' => $head,
            'POST /primar/importe/{run}/entscheid', 'GET /primar/importe/{run}/ergebnis', 'GET /primar/importe/{run}/fehler.csv', 'GET /primar/importe/{run}/protokoll.csv', 'POST /primar/importe/{run}/uebernehmen',
            'POST /primar/importe/{run}/verwerfen', 'GET /primar/importe/{run}/vorschau', 'GET|POST /primar/importe/{run}/vorschau/zeilen/{row}', 'GET|POST /primar/importe/{run}/zuordnung',
        ], as: 'Schulverwaltung', tooLow: $tooLow, foreign: ['andere Gemeinde', 'Gemeinde ohne Auftrag']);

        // Personen und Angaben der Gemeinde: primary_staff.manage
        $this->guard($matrix, ['PUT /primar/gemeinde/gespraech', 'POST /primar/gemeinde/personen', 'PUT /primar/gemeinde/signatur'], as: 'Admin der Gemeinde', tooLow: ['Schulverwaltung', $tooLow]);
        $this->guard($matrix, ['POST|DELETE /primar/gemeinde/logo/{purpose}' => ['params' => ['purpose' => 'document']]], as: 'Admin der Gemeinde', tooLow: ['Schulverwaltung', $tooLow],
            because: 'gilt immer für die eigene Gemeinde, die Adresse nennt keine');
        $this->guard($matrix, ['PUT /primar/gemeinde/personen/{person}' => ['data' => ['given_name' => 'Nora', 'family_name' => 'Muster', 'lock_version' => 0]], 'POST /primar/gemeinde/personen/{person}/passwort'], as: 'Admin der Gemeinde', tooLow: ['Schulverwaltung', $tooLow],
            foreign: 'Admin der anderen Gemeinde');

        return $matrix;
    }

    protected function scene(): void
    {
        Http::preventStrayRequests();
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $own = $this->municipality('Primarschule Beispielhausen', $round);
        $other = $this->municipality('Primarschule Musterdorf', $round);
        $without = $this->municipality('Primarschule Testlingen');
        $own->forceFill(['escola_key' => 'beispielhausen'])->save();
        SendingMunicipalityLogo::store($own, self::jpeg());

        $this->accounts = [
            'Schulverwaltung' => $this->account($own), 'Admin der Gemeinde' => $this->account($own, 'primary_office_admin'),
            'andere Gemeinde' => $this->account($other), 'Admin der anderen Gemeinde' => $this->account($other, 'primary_office_admin'),
            'Gemeinde ohne Auftrag' => $this->account($without), 'Administration Sek' => User::factory()->role('admin')->withTwoFactor()->create()->id,
        ];

        $school = SendingSchool::factory()->create(['sending_municipality_id' => $own->id, 'name' => 'Schulhaus Lindenhof']);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $own->id, 'email' => 'klp@beispielhausen.example']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Erfundenkind', 'given_name' => 'Anna']);
        $head = SendingSchoolHead::query()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'given_name' => 'Hanna', 'family_name' => 'Hausleitung', 'email' => 'hanna@beispielhausen.example']);
        $run = ImportRun::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $own->id, 'started_by_id' => $this->accounts['Schulverwaltung'], 'status' => 'preview', 'report' => ['lines' => []]]);
        $row = ImportRow::factory()->create(['import_run_id' => $run->id, 'error_codes' => ['missing_family_name']]);
        (new DeliveryReviewGrant)->forceFill(['user_id' => $this->accounts['Schulverwaltung'], 'municipality_delivery_id' => MunicipalityDelivery::query()->where('sending_municipality_id', $own->id)->sole()->id,
            'groups' => ['ahv', 'export'], 'mandate_reference' => 'GV-12', 'status' => 'approved', 'decided_at' => now(), 'expires_at' => now()->addDay()])->save();

        $this->values = [
            'round' => $round->id, 'school' => $school->id, 'class' => $class->id, 'teacher' => $teacher->id, 'student' => $student->id, 'head' => $head->id,
            'run' => $run->id, 'row' => $row->id, 'person' => $this->accounts['Schulverwaltung'],
        ];
    }

    /** Gemeinde, mit Einschulung auch mit offenem Lieferauftrag. */
    private function municipality(string $name, ?TransitionRound $round = null): SendingMunicipality
    {
        $municipality = SendingMunicipality::factory()->create(['name' => $name]);
        if ($round !== null) {
            (new MunicipalityDelivery)->forceFill(['transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id, 'due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now()])->save();
        }

        return $municipality;
    }

    private function account(SendingMunicipality $municipality, string $role = 'primary_office'): string
    {
        $user = User::factory()->role($role)->withTwoFactor()->create(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()]);
        (new PrimaryOfficeProfile)->forceFill(['user_id' => $user->id, 'given_name' => 'Erika', 'family_name' => 'Beispiel', 'confirmed_at' => now()])->save();

        return $user->id;
    }
}
