<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseImage;
use App\Models\SendingMunicipality;
use App\Models\SendingMunicipalityImage;
use App\Models\SendingMunicipalityLogo;
use App\Models\SendingSchoolHead;
use App\Models\User;
use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Primarschulgemeinden sowie Schulhäuser und Klassen der Sekundarschule (/verwaltung/schulen, /verwaltung/sek-*). */
final class SchoolRoutesTest extends RouteMatrixCase
{
    use OfficeScene;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        $this->guard($matrix, ['GET|POST /verwaltung/schulen', 'POST /verwaltung/schulen/verzeichnis'], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung']);
        $logo = ['params' => ['purpose' => 'document']];
        $this->guard($matrix, [
            'GET|PUT|DELETE /verwaltung/schulen/{municipality}', 'GET|POST|DELETE /verwaltung/schulen/{municipality}/bild',
            'GET /verwaltung/schulen/{municipality}/ident-organisationen', 'PUT /verwaltung/schulen/{municipality}/ident-organisation' => ['data' => ['choice' => 'own', 'lock_version' => 0]],
            'PUT /verwaltung/schulen/{municipality}/import-profil', 'GET /verwaltung/schulen/{municipality}/importprofil',
            'GET|POST|DELETE /verwaltung/schulen/{municipality}/logo/{purpose}' => $logo,
            'GET /verwaltung/schulen/{municipality}/vereinbarung.{format}' => ['params' => ['format' => 'pdf']], 'POST /verwaltung/schulen/{municipality}/vereinbarung/senden',
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/klassen', 'PUT|DELETE /verwaltung/schulen/{municipality}/klassen/{class}',
            'POST /verwaltung/schulen/{municipality}/schulhaeuser', 'PUT|DELETE /verwaltung/schulen/{municipality}/schulhaeuser/{school}',
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/lehrpersonen', 'PUT|DELETE /verwaltung/schulen/{municipality}/lehrpersonen/{teacher}',
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/schulleitungen', 'PUT|DELETE /verwaltung/schulen/{municipality}/schulleitungen/{head}',
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/listen/personal', 'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/listen/lernende',
            'POST /verwaltung/schulen/{municipality}/konten', 'POST /verwaltung/schulen/konten/{user}/ablehnen', 'PUT /verwaltung/schulen/konten/{user}/admin' => ['data' => ['admin' => true]],
            'POST /verwaltung/schulen/konten/{user}/bestaetigen', 'POST /verwaltung/schulen/konten/{user}/bestaetigung',
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'], foreign: 'Bearbeiten, andere Schule');

        // Freigaben für die Listen der Gemeinde (#1031)
        $this->guard($matrix, [
            'GET|POST /verwaltung/schulen/{municipality}/freigaben', 'DELETE /verwaltung/schulen/{municipality}/freigaben/{grant}',
        ], as: 'Administration', tooLow: ['Bearbeiten', 'Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        // Export und geschützte Angaben der Listen
        $this->guard($matrix, [
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/listen/personal/excel', 'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/listen/lernende/excel',
            'POST /verwaltung/schulen/{municipality}/einschulungen/{round}/listen/lernende/geschuetzt',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung'], foreign: 'Sekretariat, andere Schule');

        // Klassen der Sekundarschule: class_assignments.write mit placement_decisions.read_sensitive
        $class = ['params' => ['class' => '{secondaryClass}']];
        $this->guard($matrix, [
            'PUT|DELETE /verwaltung/sek-klassen/{class}' => $class, 'GET /verwaltung/sek-klassen/{class}/liste' => $class, 'GET /verwaltung/sek-schulhaeuser/{house}/bild',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Sonderpädagogik'], foreign: 'Administration, andere Schule');
        // Schulhäuser: class_assignments.manage_houses, nie die Schulleitung
        $this->guard($matrix, ['POST /verwaltung/sek-schulhaeuser'], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat']);
        $this->guard($matrix, [
            'PUT|DELETE /verwaltung/sek-schulhaeuser/{house}', 'POST|DELETE /verwaltung/sek-schulhaeuser/{house}/bild', 'PUT /verwaltung/sek-schulhaeuser/{house}/farbe',
            'POST /verwaltung/sek-schulhaeuser/{house}/reaktivieren', 'PUT /verwaltung/sek-schulhaeuser/{house}/schulleitung',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], foreign: 'Administration, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createOffice();
        config(['registry.ident_transitions.access' => true, 'registry.ident_transitions.enabled' => true]);
        $municipality = SendingMunicipality::query()->findOrFail($this->values['municipality']);
        $head = SendingSchoolHead::query()->create(['transition_round_id' => $this->values['round'], 'sending_school_id' => $this->values['school'], 'given_name' => 'Hanna', 'family_name' => 'Hausleitung', 'email' => 'hanna@primar.example']);
        $account = User::factory()->role('primary_office')->withTwoFactor()->create(['name' => 'Konto der Gemeinde', 'sending_municipality_id' => $municipality->id]);
        SendingMunicipalityImage::store($municipality, self::jpeg());
        SendingMunicipalityLogo::store($municipality, self::jpeg());
        SecondarySchoolHouseImage::store(SecondarySchoolHouse::query()->findOrFail($this->values['house']), self::jpeg());
        $this->values += ['head' => $head->id, 'user' => $account->id];
    }
}
