<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\CareerClassAssignment;
use App\Models\CareerEvent;
use App\Models\CareerMeasure;
use App\Models\Learner;
use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Schullaufbahn (/verwaltung/schullaufbahn). Den Bereich schaltet phpunit.xml ein. */
final class CareerRoutesTest extends RouteMatrixCase
{
    use OfficeScene;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        $this->guard($matrix, ['GET /verwaltung/schullaufbahn'], as: 'Lesen', tooLow: 'Schulverwaltung Primar');
        $this->guard($matrix, ['GET /verwaltung/schullaufbahn/{learner}'], as: 'Lesen', tooLow: 'Schulverwaltung Primar', foreign: 'Lesen, andere Schule');
        $this->guard($matrix, ['POST /verwaltung/schullaufbahn'], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung']);
        $this->guard($matrix, [
            'PUT /verwaltung/schullaufbahn/{learner}', 'POST /verwaltung/schullaufbahn/{learner}/ereignisse', 'PUT /verwaltung/schullaufbahn/{learner}/ereignisse/{event}',
            'POST /verwaltung/schullaufbahn/{learner}/schulhaus', 'PUT /verwaltung/schullaufbahn/{learner}/schulhaus/{assignment}',
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'], foreign: 'Bearbeiten, andere Schule');
        $this->guard($matrix, [
            'DELETE /verwaltung/schullaufbahn/{learner}/ereignisse/{event}',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        // sonderpädagogische Massnahmen: nie die Administration
        $this->guard($matrix, [
            'POST /verwaltung/schullaufbahn/{learner}/massnahmen', 'PUT|DELETE /verwaltung/schullaufbahn/{learner}/massnahmen/{measure}',
        ], as: 'Sonderpädagogik', tooLow: ['Administration', 'Sekretariat'], foreign: 'Sonderpädagogik, andere Schule');

        // Löschen nach Ablauf der Frist und Übernahme aus dem Übertritt
        $this->guard($matrix, ['GET|DELETE /verwaltung/schullaufbahn/loeschvorschlag'], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung']);
        $this->guard($matrix, ['DELETE /verwaltung/schullaufbahn/{learner}'], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung'], foreign: 'Sekretariat, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/schullaufbahn/uebernahme'], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung']);
        $this->guard($matrix, [
            'POST /verwaltung/schullaufbahn/uebernahme/{round}', 'DELETE /verwaltung/schullaufbahn/uebernahme/{round}/uebertrittsdaten', 'GET /verwaltung/schullaufbahn/uebernahme/{round}/vorschau',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        // Auskunft: nur mit der Zusatzrolle
        $this->guard($matrix, [
            'GET|POST /verwaltung/schullaufbahn/{learner}/auskunft', 'POST /verwaltung/schullaufbahn/{learner}/auskunft/uebergabe', 'POST /verwaltung/schullaufbahn/{learner}/auskunft/vorschau',
        ], as: 'Auskunft', tooLow: ['Administration', 'Schulleitung'], foreign: 'Auskunft, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createOffice();
        $learner = Learner::factory()->create();
        $event = CareerEvent::factory()->create(['learner_id' => $learner->id]);
        $measure = CareerMeasure::query()->create(['learner_id' => $learner->id, 'measure_type' => 'isr', 'starts_on' => '2027-08-16']);
        $assignment = (new CareerClassAssignment)->forceFill(['learner_id' => $learner->id, 'school_year_start' => 2027, 'starts_on' => '2027-08-16', 'secondary_school_house_id' => $this->houseA->id, 'school_house_name' => $this->houseA->name]);
        $assignment->save();
        $this->values += ['learner' => $learner->id, 'event' => $event->id, 'measure' => $measure->id, 'assignment' => $assignment->id];
    }
}
