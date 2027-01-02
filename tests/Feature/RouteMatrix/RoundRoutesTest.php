<?php

namespace Tests\Feature\RouteMatrix;

use App\Transition\Form\DocumentCodes;
use App\Transition\Form\Templates\FormLayout;
use App\Transition\Form\Templates\FormTemplates;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\File;

/** Testmatrix: Einschulungen mit Klassen, Zuteilung, Import, Formularen und Elternzugängen (/verwaltung). */
final class RoundRoutesTest extends RouteMatrixCase
{
    use OfficeScene;

    private string $forms = '/nicht-angelegt';

    private const MENU = 'feste Menüadresse auf die laufende Einschulung der eigenen Schule';

    private const FORM = 'Name eines mitgelieferten Formulars, kein Datensatz; eigene Fassungen gehören der eigenen Schule';

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        // transition_rounds.read
        $this->guard($matrix, ['GET /verwaltung/einschulungen', 'GET /verwaltung/terminplan', 'POST /verwaltung/terminplan/abo', 'GET /verwaltung/zuteilung'], as: 'Lesen', tooLow: 'Schulverwaltung Primar');
        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}', 'GET /verwaltung/einschulungen/{round}/ablauf', 'GET /verwaltung/einschulungen/{round}/klasseneinteilung/uebersicht',
        ], as: 'Lesen', tooLow: 'Schulverwaltung Primar', foreign: 'Lesen, andere Schule');
        $this->guard($matrix, [
            'GET /verwaltung/einschulung/{part}' => ['params' => ['part' => 'ablauf']], 'GET /verwaltung/zuteilung/{part}' => ['params' => ['part' => 'klassen']],
        ], as: 'Lesen', tooLow: 'Schulverwaltung Primar', because: self::MENU);

        // jedes angemeldete Konto
        $this->guard($matrix, ['GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /verwaltung', 'GET /verwaltung/runden/{pfad?}' => ['params' => ['pfad' => 'liste']]],
            as: 'Lesen', because: 'leitet nur auf die heutige Adresse weiter; dort gilt deren Recht');
        $this->guard($matrix, ['DELETE /verwaltung/terminplan/abo'], as: 'Lesen', because: 'beendet nur das eigene Kalenderabo, auch nach dem Entzug des Rechts');
        $this->guard($matrix, ['GET /verwaltung/vorlagen/{template}' => ['params' => ['template' => 'zuteilungsentscheid-1']]], as: 'Lesen', because: 'leere Vorlage aus fester Liste, für jedes angemeldete Konto');

        // placement_decisions.read
        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}/klassen', 'GET /verwaltung/einschulungen/{round}/pruefliste', 'GET /verwaltung/einschulungen/{round}/pruefstand', 'GET /verwaltung/klassen/{class}',
        ], as: 'Lesen', tooLow: 'Schulverwaltung Primar', foreign: 'Lesen, andere Schule');

        // Erfassen: transition_rounds.write, imports.write, invitations.write, primary_offices.invite
        $this->guard($matrix, ['GET /verwaltung/briefe', 'POST /verwaltung/einschulungen', 'GET /verwaltung/formulare', 'GET /verwaltung/rechtsgrundlagen', 'GET /verwaltung/vorlage-liste.xlsx'],
            as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung']);
        $this->guard($matrix, [
            'GET /verwaltung/briefe/{key}' => ['params' => ['key' => 'terminplan']],
            'GET /verwaltung/formulare/{form}' => ['params' => ['form' => 'zuteilungsentscheid-1']],
            'GET /verwaltung/formulare/{form}/hintergrund/{version}.pdf' => ['params' => ['form' => 'zuteilungsentscheid-1', 'version' => 'standard']],
            'GET /verwaltung/formulare/{form}/vorschau/{version}.pdf' => ['params' => ['form' => 'zuteilungsentscheid-1', 'version' => 'standard']],
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'], because: self::FORM);
        $this->guard($matrix, [
            'PUT /verwaltung/einschulungen/{round}', 'GET /verwaltung/einschulungen/{round}/briefe/{key}.{format}' => ['params' => ['key' => 'terminplan', 'format' => 'pdf']],
            'PUT /verwaltung/einschulungen/{round}/planung/modell', 'POST /verwaltung/einschulungen/{round}/planung/testmail-simulieren',
            'POST /verwaltung/einschulungen/{round}/planung/{point}/bestaetigen' => ['params' => ['point' => 'schedule']],
            'PUT /verwaltung/einschulungen/{round}/planung/{point}/person' => ['params' => ['point' => 'technology_contact']],
            'PUT|PATCH /verwaltung/einschulungen/{round}/terminplan', 'PUT /verwaltung/einschulungen/{round}/terminplan/eltern', 'PATCH /verwaltung/einschulungen/{round}/terminplan/pruefung',
            'POST /verwaltung/klassen/{class}/frist',
            'GET /verwaltung/rechtsgrundlagen/vorschau/{source}/{key}/{form}.pdf' => ['params' => ['source' => 'own', 'key' => '{basis}', 'form' => 'zuteilungsentscheid-1']],
            'GET|POST /verwaltung/einschulungen/{round}/import', 'POST /verwaltung/importe/{run}/entscheid', 'GET /verwaltung/importe/{run}/ergebnis', 'GET /verwaltung/importe/{run}/fehler.csv',
            'GET /verwaltung/importe/{run}/protokoll.csv', 'POST /verwaltung/importe/{run}/uebernehmen', 'POST /verwaltung/importe/{run}/verwerfen', 'GET /verwaltung/importe/{run}/vorschau',
            'GET|POST /verwaltung/importe/{run}/vorschau/zeilen/{row}', 'GET|POST /verwaltung/importe/{run}/zuordnung',
            'POST /verwaltung/klassen/{class}/kinder', 'GET /verwaltung/klassen/{class}/kinder-ohne-klasse',
            'POST /verwaltung/einschulungen/{round}/einladungen', 'POST /verwaltung/einschulungen/{round}/erinnerungen', 'GET|POST /verwaltung/einschulungen/{round}/erinnerungen-unterschriften',
            'POST|DELETE /verwaltung/einschulungen/{round}/gemeinden/{municipality}/pruefung', 'POST /verwaltung/einschulungen/{round}/gemeinden/{municipality}/domain',
            'POST /verwaltung/klassen/{class}/einladungen', 'POST /verwaltung/klassen/{class}/erinnerung',
            'GET /verwaltung/klassen/{class}/lehrpersonen', 'GET /verwaltung/klassen/{class}/lehrpersonen/{teacher}/versand',
            'POST /verwaltung/zugaenge/{link}/entsperren', 'POST /verwaltung/zugaenge/{link}/widerrufen',
            'POST /verwaltung/einschulungen/{round}/gemeinden/{municipality}/einladung', 'POST /verwaltung/lieferungen/{delivery}/erinnerung', 'PUT /verwaltung/lieferungen/{delivery}/frist',
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'], foreign: 'Bearbeiten, andere Schule');

        // Dokumenteneingang: signature_requests.write
        $this->guard($matrix, [
            'GET /verwaltung/zuteilung/dokumenteneingang', 'POST /verwaltung/zuteilung/dokumenteneingang/papier', 'POST /verwaltung/zuteilung/dokumenteneingang/papier/bestaetigen',
            'POST|DELETE /verwaltung/zuteilung/dokumenteneingang/scan',
            'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /verwaltung/zuteilung/papier', 'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /verwaltung/zuteilung/scan',
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung']);
        $this->guard($matrix, ['POST /verwaltung/zuteilung/dokumenteneingang/scan/{index}/ablegen' => ['params' => ['index' => '0']]], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'],
            because: 'Nummer im Stapel der eigenen Sitzung, keine Kennung');

        // transition_rounds.open_close
        $this->guard($matrix, [
            'POST /verwaltung/einschulungen/{round}/abschliessen', 'POST /verwaltung/einschulungen/{round}/eroeffnen', 'POST /verwaltung/einschulungen/{round}/stand-bestaetigen',
            'POST /verwaltung/einschulungen/{round}/wieder-oeffnen', 'POST /verwaltung/rechtsgrundlagen/einschulungen/{round}/freigeben', 'DELETE /verwaltung/rechtsgrundlagen/freigaben/{release}',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung'], foreign: 'Sekretariat, andere Schule');

        // dazu settings.write
        $this->guard($matrix, ['POST /verwaltung/rechtsgrundlagen/fassungen'], as: 'Administration', tooLow: 'Sekretariat');
        $this->guard($matrix, ['PUT|DELETE /verwaltung/rechtsgrundlagen/fassungen/{basis}'], as: 'Administration', tooLow: 'Sekretariat', foreign: 'Administration, andere Schule');
        $form = ['params' => ['form' => 'zuteilungsentscheid-1', 'version' => 'standard', 'edition' => '{edition}']];
        $this->guard($matrix, [
            'POST /verwaltung/formulare/{form}/datei' => $form, 'PUT|DELETE /verwaltung/formulare/{form}/entwurf' => $form, 'POST /verwaltung/formulare/{form}/freigeben' => $form,
            'POST /verwaltung/formulare/{form}/fassungen/{version}/gelten-lassen' => $form, 'POST /verwaltung/formulare/{form}/vorschau' => $form,
            'POST /verwaltung/formulare/{form}/standard/{edition}' => $form, 'GET /verwaltung/formulare/{form}/standard/{edition}.pdf' => $form, 'POST /verwaltung/formulare/{form}/standard/{edition}/behalten' => $form,
        ], as: 'Administration', tooLow: 'Sekretariat', because: self::FORM);
        $this->guard($matrix, ['DELETE /verwaltung/formulare/{form}/fassungen/{version}' => ['params' => ['form' => 'zuteilungsentscheid-1', 'version' => '{formVersion}']]],
            as: 'Administration', tooLow: 'Sekretariat', foreign: 'Administration, andere Schule');

        // nur Administration: transition_rounds.admin, transition_students.export
        $this->guard($matrix, ['GET /verwaltung/abschluss'], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung']);
        $this->guard($matrix, [
            'PUT /verwaltung/lehrpersonen/{teacher}/email', 'POST|DELETE /verwaltung/einschulungen/{round}/datenuebernahme',
            'GET /verwaltung/einschulungen/{round}/export/einteilung.csv', 'GET /verwaltung/einschulungen/{round}/export/{format}-import.csv' => ['params' => ['format' => 'escola']],
        ], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        // transition_students.export_ahv_sensitive: auch die Administration nicht (#1081)
        $this->guard($matrix, ['GET /verwaltung/einschulungen/{round}/export/{format}-import-ahv.csv' => ['params' => ['format' => 'escola']]],
            as: 'Sekretariat', tooLow: ['Administration', 'Schulleitung', 'Bearbeiten'], foreign: 'Sekretariat, andere Schule');

        // transition_statistics.read, signed_decisions.export
        $this->guard($matrix, ['GET /verwaltung/dashboard', 'GET /verwaltung/statistik', 'GET /verwaltung/unterschriebene-entscheide'], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Lesen']);
        $this->guard($matrix, ['GET|POST /verwaltung/einschulungen/{round}/unterschriebene-entscheide'], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Lesen'], foreign: 'Sekretariat, andere Schule');

        // Klasseneinteilung: class_assignments.write mit placement_decisions.read_sensitive; für alle Schulhäuser class_assignments.manage_houses
        $this->guard($matrix, [
            'GET|POST /verwaltung/einschulungen/{round}/klasseneinteilung', 'POST /verwaltung/einschulungen/{round}/klasseneinteilung/entfernen', 'GET /verwaltung/einschulungen/{round}/klasseneinteilung/planer',
            'GET|POST /verwaltung/einschulungen/{round}/klasseneinteilung/varianten', 'POST /verwaltung/einschulungen/{round}/klasseneinteilung/verschieben',
            'GET|POST /verwaltung/einschulungen/{round}/klasseneinteilung/briefe', 'GET /verwaltung/einschulungen/{round}/klasseneinteilung/briefe/vorschau.pdf',
            'GET /verwaltung/einschulungen/{round}/schulhaus-regeln', 'GET|POST /verwaltung/einschulungen/{round}/sek-klassen',
            'DELETE /verwaltung/klassenvarianten/{variant}', 'POST /verwaltung/klassenvarianten/{variant}/uebernehmen', 'POST /verwaltung/klassenvarianten/{variant}/verschieben',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Sonderpädagogik'], foreign: 'Administration, andere Schule');
        $this->guard($matrix, [
            'POST /verwaltung/einschulungen/{round}/klasseneinteilung/abschliessen', 'PUT /verwaltung/einschulungen/{round}/klassengroessen', 'PUT /verwaltung/einschulungen/{round}/schulhaus-regeln',
            'POST /verwaltung/einschulungen/{round}/sek-klassen/uebernehmen',
            'GET|PUT|POST /verwaltung/einschulungen/{round}/klasseneinteilung/elternzugang',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        // placement_decisions.read_sensitive, Zweitgespräche, Gesuche
        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}/schulpflege', 'GET /verwaltung/einschulungen/{round}/ze2', 'GET /verwaltung/einschulungen/{round}/ze2-anfragen', 'POST /verwaltung/einschulungen/{round}/ze2/mitteilungen',
            'PUT /verwaltung/ze2-anfragen/{secondTalkRequest}/erledigt', 'GET|POST /verwaltung/einschulungen/{round}/ze2-lehrpersonen',
            'PUT|DELETE /verwaltung/ze2-lehrpersonen/{teacher}' => ['params' => ['teacher' => '{talkTeacher}']], 'PUT /verwaltung/wuensche/{wish}/ergebnis',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Sonderpädagogik'], foreign: 'Administration, andere Schule');
        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}/rekurse-wuensche', 'GET /verwaltung/einschulungen/{round}/zuteilungswuensche', 'PUT|DELETE /verwaltung/wuensche/{wish}',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Sonderpädagogik'], foreign: 'Sekretariat, andere Schule');

        // Elternzugänge und Meldungen der Eltern: parent_access.write, parent_reports.write
        $this->guard($matrix, [
            'GET /verwaltung/elternansicht/angaben', 'GET /verwaltung/elternansicht/datenschutz', 'GET /verwaltung/elternansicht/gesuch', 'GET /verwaltung/elternansicht/rueckmeldung',
            'GET /verwaltung/elternansicht/termin', 'GET /verwaltung/elternansicht/uebersicht',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung']);
        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}/elternzugaenge', 'POST /verwaltung/elternzugaenge/personen/{guardian}/vermerk-setzen', 'GET /verwaltung/elternzugaenge/{access}',
            'POST /verwaltung/elternzugaenge/{access}/auf-brief', 'POST /verwaltung/elternzugaenge/{access}/bestaetigung', 'POST /verwaltung/elternzugaenge/{access}/brief', 'GET /verwaltung/elternzugaenge/{access}/brief/vorschau.pdf',
            'POST /verwaltung/elternzugaenge/{access}/entsperren', 'POST /verwaltung/elternzugaenge/{access}/link', 'GET /verwaltung/elternzugaenge/{access}/verlauf', 'POST /verwaltung/elternzugaenge/{access}/vermerk-entfernen',
            'POST /verwaltung/elternzugaenge/{access}/widerruf-aufheben', 'POST /verwaltung/elternzugaenge/{access}/widerrufen',
            'GET /verwaltung/einschulungen/{round}/elternmeldungen', 'POST /verwaltung/elternmeldungen/{item}/uebernehmen', 'POST /verwaltung/elternmeldungen/{item}/verwerfen',
            'POST /verwaltung/elternmeldungen/unbestaetigt/{pending}/bestaetigen', 'POST /verwaltung/elternmeldungen/unbestaetigt/{pending}/verwerfen',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung'], foreign: 'Sekretariat, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createOffice();
        $draft = (new FormTemplates)->save(DocumentCodes::FIRST_DECISION, $layout = FormLayout::standard(DocumentCodes::FIRST_DECISION), null);
        // spätere Ausgabe eines Standardformulars, wie mit einem Update geliefert
        $this->forms = sys_get_temp_dir().'/testmatrix-formulare-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->forms);
        File::copy(resource_path('forms/v8-ze1.pdf'), $this->forms.'/ze1-2.pdf');
        File::put($this->forms.'/ze1-2.json', (string) json_encode($layout));
        config(['registry.standard_forms_path' => $this->forms]);
        $this->values += ['formVersion' => $draft->id, 'edition' => '2'];
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->forms);
        parent::tearDown();
    }
}
