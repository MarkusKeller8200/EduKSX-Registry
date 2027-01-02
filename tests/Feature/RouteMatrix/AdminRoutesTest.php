<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\AccessLink;
use App\Models\DeliveryReviewGrant;
use App\Models\DocumentTemplateVersion;
use App\Models\LetterTemplate;
use App\Models\MunicipalityDelivery;
use App\Models\RoleRequest;
use App\Models\SchoolLogo;
use App\Models\SendingMunicipality;
use App\Models\TitleImage;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Testmatrix: Administration (/admin). */
final class AdminRoutesTest extends RouteMatrixCase
{
    use OfficeAccounts;

    private const INSTALLATION = 'gilt für die ganze Installation, keine Kennung einer Schule';

    private const TEXT = 'Name eines mitgelieferten Textes, kein Datensatz einer Schule';

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        // Seiten und Aktionen ohne Kennung; die Schulleitung öffnet die Administration, hat aber die Rechte dazu nicht
        $this->guard($matrix, ['GET /admin', 'GET /admin/titelbilder', 'GET /admin/bestaetigen'], as: 'Schulleitung', tooLow: 'Sekretariat');
        $this->guard($matrix, ['POST /admin/bestaetigen' => ['data' => ['code' => '000000']]], as: 'Schulleitung', tooLow: 'Sekretariat', because: 'bestätigt nur das eigene Konto');
        $this->guard($matrix, [
            'GET /admin/benutzer', 'POST /admin/benutzer',
            'GET /admin/rollen', 'GET /admin/rollen/seiten',
            'GET /admin/einstellungen', 'PUT /admin/einstellungen', 'GET /admin/einstellungen/bestaetigungen',
            'GET /admin/einstellungen/e-mail-verbindungen', 'POST /admin/einstellungen/e-mail-verbindungen', 'GET /admin/einstellungen/e-mail-verbindungen/microsoft/rueckkehr',
            'GET /admin/entwickler', 'GET /admin/entwickler/umgebung',
            'GET /admin/ferien', 'GET /admin/listen',
            'PUT /admin/mail/absender', 'GET /admin/mail/dokumente', 'POST /admin/mail/dokumente',
            'GET /admin/mail/dokumente/briefpapier', 'PUT /admin/mail/dokumente/briefpapier', 'GET /admin/mail/dokumente/briefpapier/muster.pdf',
            'GET /admin/mail/protokoll', 'PUT /admin/mail/signatur', 'GET /admin/mail/verbindungen',
            'GET /admin/mail/versand', 'PUT /admin/mail/versand', 'GET /admin/mail/vorlagen', 'GET /admin/mail/zweiter-faktor',
            'GET /admin/standardwerte', 'GET /admin/standardwerte/ausgeben', 'POST /admin/standardwerte/ausgeben', 'POST /admin/standardwerte/behalten',
            'GET /admin/standardwerte/eildatei', 'POST /admin/standardwerte/eildatei', 'POST /admin/standardwerte/eildatei/pruefen',
            'GET /admin/standardwerte/einlesen', 'POST /admin/standardwerte/einlesen', 'POST /admin/standardwerte/einlesen/pruefen',
            'POST /admin/standardwerte/einlesen/vorschau', 'POST /admin/standardwerte/zuruecksetzen',
            'GET /admin/system', 'POST /admin/system/auftraege-wiederholen',
            'PUT /admin/titelbilder', 'POST /admin/titelbilder/bilder',
            'GET /admin/uebersetzungen',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat']);

        // Weiterleitungen auf heutige Seiten
        $this->guard($matrix, [
            'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /admin/einstellungen/zweiter-faktor',
            'GET|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /admin/mail',
        ], as: 'Schulleitung', tooLow: 'Sekretariat');
        $this->guard($matrix, ['GET /admin/organisationen/{path?}', 'GET /admin/primarschulgemeinden/{path?}'], as: 'Schulleitung', tooLow: 'Sekretariat',
            because: 'leitet nur auf die heutige Adresse weiter; dort gilt deren Prüfung');
        $this->guard($matrix, ['GET /admin/statistik'], as: 'Lesen', because: 'leitet jedes angemeldete Konto auf /verwaltung/statistik weiter; dort gilt deren Recht');

        // Konten der eigenen Schule
        $this->guard($matrix, [
            'GET /admin/benutzer/{user}', 'PUT /admin/benutzer/{user}', 'POST /admin/benutzer/{user}/auskunft', 'GET /admin/benutzer/{user}/auskunft',
            'POST /admin/benutzer/{user}/auskunft-entziehen', 'POST /admin/benutzer/{user}/behalten', 'POST /admin/benutzer/{user}/bestaetigung',
            'POST /admin/benutzer/{user}/einladung', 'POST /admin/benutzer/{user}/entsperren', 'POST /admin/benutzer/{user}/loeschen',
            'POST /admin/benutzer/{user}/oeffnen-ablehnen', 'POST /admin/benutzer/{user}/oeffnen-beantragen', 'POST /admin/benutzer/{user}/oeffnen-bestaetigen',
            'PUT /admin/benutzer/{user}/rolle', 'POST /admin/benutzer/{user}/rollenantrag', 'POST /admin/benutzer/{user}/sperren',
            'POST /admin/benutzer/{user}/zwei-faktor-ablehnen', 'POST /admin/benutzer/{user}/zwei-faktor-bestaetigen', 'POST /admin/benutzer/{user}/zwei-faktor-zuruecksetzen',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], foreign: 'Administration, andere Schule');
        $this->guard($matrix, [
            'GET /admin/rollenantraege',
        ], as: 'Schulleitung', tooLow: 'Sekretariat');
        $this->guard($matrix, [
            'POST /admin/rollenantraege/loeschung/{user}/ablehnen', 'POST /admin/rollenantraege/loeschung/{user}/bestaetigen',
            'POST /admin/rollenantraege/{roleRequest}/ablehnen', 'POST /admin/rollenantraege/{roleRequest}/bestaetigen',
            'POST /admin/rollenantraege/freigabe/{grant}/ablehnen', 'POST /admin/rollenantraege/freigabe/{grant}/bestaetigen',
        ], as: 'Schulleitung', tooLow: 'Sekretariat', foreign: 'Schulleitung, andere Schule');

        // Zugänge von Lehrpersonen und Eltern
        $this->guard($matrix, [
            'GET|POST /admin/benutzer/eltern', 'GET|POST /admin/benutzer/klassenlehrpersonen',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat']);

        // Betriebsvertrag mit Namen und Telefonnummern (#1061)
        $this->guard($matrix, ['GET /admin/betriebsvertrag', 'PUT /admin/betriebsvertrag', 'GET /admin/betriebsvertrag/bestaetigen'], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat']);
        $this->guard($matrix, ['GET /admin/betriebsvertrag/vertrag.{format}' => ['params' => ['format' => 'pdf']]],
            as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], because: 'die Adresse nennt nur das Format; der Vertrag ist immer der der eigenen Schule');
        // Vorgaben vor echten Daten und Vorabkontrolle (#1070)
        $this->guard($matrix, ['GET /admin/vorgaben', 'GET /admin/vorabkontrolle', 'PUT /admin/vorabkontrolle', 'GET /admin/vorabkontrolle/bestaetigen'], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat']);
        $this->guard($matrix, ['GET /admin/vorabkontrolle/vorabkontrolle.{format}' => ['params' => ['format' => 'pdf']]],
            as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], because: 'die Adresse nennt nur das Format; die Vorabkontrolle ist immer die der eigenen Schule');
        $this->guard($matrix, [
            'POST /admin/benutzer/klassenlehrpersonen/{link}/entsperren', 'POST /admin/benutzer/klassenlehrpersonen/{link}/widerrufen',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], foreign: 'Administration, andere Schule');

        // Auskunft an betroffene Personen: nur mit der Zusatzrolle, auch nicht die Administration
        $this->guard($matrix, ['GET|POST /admin/personen'], as: 'Auskunft', tooLow: ['Administration', 'Schulleitung']);
        $this->guard($matrix, ['GET|POST /admin/personen/{kind}/{person}/auskunft' => ['params' => ['kind' => 'lehrperson']]], as: 'Auskunft', tooLow: ['Administration', 'Schulleitung'], foreign: 'Auskunft, andere Schule');

        // Eigene Vorlagen und Bilder der Schule
        $this->guard($matrix, [
            'PUT /admin/mail/dokumente/{key}/angaben', 'DELETE /admin/mail/dokumente/{key}', 'GET /admin/mail/dokumente/{key}', 'PUT /admin/mail/dokumente/{key}',
            'POST /admin/mail/dokumente/{key}/vorschau', 'GET /admin/mail/dokumente/{key}/vorschau.pdf',
            'GET /admin/mail/dokumente/{key}/fassungen/{version}', 'DELETE /admin/mail/dokumente/{key}/fassungen/{version}',
            'PUT /admin/titelbilder/bilder/{image}', 'DELETE /admin/titelbilder/bilder/{image}',
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], foreign: 'Administration, andere Schule');

        // Angaben der ganzen Installation
        $this->guard($matrix, [
            'PUT /admin/einstellungen/e-mail-verbindungen/{connection}', 'DELETE /admin/einstellungen/e-mail-verbindungen/{connection}',
            'POST /admin/einstellungen/e-mail-verbindungen/{connection}/active', 'POST /admin/einstellungen/e-mail-verbindungen/{connection}/default',
            'POST /admin/einstellungen/e-mail-verbindungen/{connection}/test',
            'POST /admin/einstellungen/e-mail-verbindungen/{connection}/microsoft', 'DELETE /admin/einstellungen/e-mail-verbindungen/{connection}/microsoft',
            'PUT /admin/ferien/{year}' => ['params' => ['year' => '2027']],
            'POST /admin/listen/{list}' => ['params' => ['list' => 'sprachen']],
            'POST /admin/listen/{list}/{code}/standard' => ['params' => ['list' => 'sprachen', 'code' => 'de']],
            'POST /admin/uebersetzungen/{language}' => ['params' => ['language' => 'en']],
            'POST /admin/uebersetzungen/{language}/standard' => ['params' => ['language' => 'en']],
            'GET /admin/uebersetzungen/{language}' => ['params' => ['language' => 'en']],
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], because: self::INSTALLATION);
        $this->guard($matrix, [
            'GET /admin/mail/vorlagen/{key}/{variant?}' => ['params' => ['key' => 'anmeldecode', 'variant' => 'standard']],
            'PUT /admin/mail/vorlagen/{key}/{variant}' => ['params' => ['key' => 'anmeldecode', 'variant' => 'standard']],
            'POST /admin/mail/vorlagen/{key}/{variant}/vorschau' => ['params' => ['key' => 'anmeldecode', 'variant' => 'standard']],
            'GET /admin/standardwerte/vergleich/{item}' => ['params' => ['item' => 'mail:anmeldecode:standard']],
            'POST /admin/standardwerte/vergleich/{item}' => ['params' => ['item' => 'mail:anmeldecode:standard']],
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], because: self::TEXT);
        $this->guard($matrix, [
            'PUT /admin/einstellungen/bestaetigungen/{subject}' => ['params' => ['subject' => 'board_letter']],
            'DELETE /admin/einstellungen/bestaetigungen/{subject}' => ['params' => ['subject' => 'board_letter']],
            'GET /admin/einstellungen/logo/{purpose}' => ['params' => ['purpose' => 'document']],
            'POST /admin/einstellungen/logo/{purpose}' => ['params' => ['purpose' => 'document']],
            'DELETE /admin/einstellungen/logo/{purpose}' => ['params' => ['purpose' => 'document']],
        ], as: 'Administration', tooLow: ['Schulleitung', 'Sekretariat'], because: 'die Adresse nennt nur die Art; sie gilt immer für die eigene Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        config(['registry.parents.enabled' => true]);
        $this->createAccounts();
        $target = User::factory()->role('editor')->withTwoFactor()->create(['name' => 'Zielperson']);
        $request = (new RoleRequest)->forceFill([
            'target_user_id' => $target->id, 'requested_role' => 'admin', 'previous_role' => 'editor', 'mandate_reference' => '2027-1',
            'requested_by_id' => $this->office('Administration')->id, 'status' => 'pending', 'expires_at' => now()->addWeek(),
        ]);
        $request->save();
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $delivery = (new MunicipalityDelivery)->forceFill(['transition_round_id' => TransitionRound::factory()->open()->create()->id, 'sending_municipality_id' => $municipality->id, 'due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now()]);
        $delivery->save();
        $grant = (new DeliveryReviewGrant)->forceFill(['user_id' => $target->id, 'municipality_delivery_id' => $delivery->id, 'groups' => ['ahv'], 'mandate_reference' => 'GV-12', 'expires_at' => now()->addWeek()]);
        $grant->save();
        $link = AccessLink::factory()->create();
        $student = TransitionStudent::factory()->create(['family_name' => 'Erfundenkind', 'given_name' => 'Anna']);
        $template = LetterTemplate::query()->forceCreate(['label' => 'Eigener Brief', 'recipients' => 'Eltern', 'body' => 'Erfundener Text']);
        $version = DocumentTemplateVersion::query()->forceCreate(['template_key' => $template->key(), 'letter_template_id' => $template->id, 'body' => 'Früherer Text']);
        $image = TitleImage::query()->forceCreate(['name' => 'Erfundenes Bild', 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'sha256' => hash('sha256', 'bild'), 'content' => 'bild', 'animated' => false]);
        DB::table('mail_connections')->insert(['id' => $connection = (string) Str::uuid7(), 'name' => 'Erfundene Verbindung', 'provider' => 'smtp', 'host' => 'mail.schule.example', 'port' => 587, 'encryption' => 'tls',
            'from_address' => 'registry@schule.example', 'created_at' => now(), 'updated_at' => now()]);
        SchoolLogo::store(self::jpeg());
        $this->values = [
            'user' => $target->id, 'roleRequest' => $request->id, 'grant' => $grant->id, 'link' => $link->id, 'person' => $link->transition_teacher_id, 'key' => $template->key(), 'version' => $version->id,
            'image' => $image->id, 'connection' => $connection, 'path' => 'liste',
        ];
    }
}
