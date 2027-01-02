<?php

namespace Tests\Feature\RouteMatrix;

use App\Demo\DemoMailbox;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use EduKSX\Core\Testing\RouteMatrix;
use Symfony\Component\Mime\Email;
use Tests\Concerns\DemoFixtures;

/**
 * Testmatrix: Demo-Instanz (/demo). Statt einer Anmeldung zählt der Einstieg; jeder Besuch hat eine eigene Spielwiese mit erfundenen Daten.
 * Die fremde Kennung ist darum ein Datensatz aus der Spielwiese eines anderen Besuchs.
 */
final class DemoRoutesTest extends RouteMatrixCase
{
    use DemoFixtures;

    private const ONE_ROLE = 'jeder Besuch der Demo darf es; betrifft nur die eigene Spielwiese';

    /** @var array<string, array<string, mixed>> Sitzung nach dem Einstieg, je Besuch */
    private array $visits = [];

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/demo')
            ->actor('Besuch', fn () => $this->withSession($this->visits['eigener']))
            ->actor('Anderer Besuch', fn () => $this->withSession($this->visits['anderer']));

        $this->guard($matrix, ['POST /demo/rundgang', 'POST /demo/rundgang/beenden', 'POST /demo/rundgang/klappen', 'GET /demo/postfach'], as: 'Besuch', because: self::ONE_ROLE);
        $this->guard($matrix, ['POST /demo/rundgang/{step}' => ['params' => ['step' => '1']]], as: 'Besuch', because: self::ONE_ROLE.'; Nummer eines Schritts, kein Datensatz');
        $this->guard($matrix, [
            'GET /demo/postfach/{mail}', 'GET /demo/postfach/{mail}/anhang/{index}' => ['params' => ['index' => '0']], 'POST /demo/unterschrift/{signature}',
        ], as: 'Besuch', foreign: 'Anderer Besuch', because: self::ONE_ROLE);

        $matrix->public('GET /demo', 'Einstiegsseite der Demo; ausserhalb der Demo-Instanz 404')
            ->public('POST /demo', 'Einstieg in die Demo, legt eine eigene Spielwiese an')
            ->public('GET /demo/beispieldateien/{file}', 'erfundene Beispieldateien, auf der Einstiegsseite verlinkt')
            ->public('GET /demo/interesse', 'Kontaktformular der Demo')
            ->public('POST /demo/interesse', 'Kontaktformular der Demo, gedrosselt')
            ->public('GET /demo/interesse/gesendet', 'Dank nach dem Kontaktformular, ohne Angaben');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        foreach (['anderer', 'eigener'] as $visit) {
            $this->newVisitor();
            $id = $this->startDemo();
            $this->visits[$visit] = session()->all();
        }
        $this->values = $this->inSandbox($id, function (): array {
            DemoMailbox::store((new Email)->from('schule@demo.example')->to('eltern@demo.example')->subject('Mit Anhang')->text('Erfunden')->attach('Inhalt', 'blatt.txt', 'text/plain'));
            $signature = SignatureRequest::query()->forceCreate(['transition_student_id' => TransitionStudent::query()->firstOrFail()->id, 'document_kind' => SignatureRequest::KIND_FORM, 'provider' => 'fake',
                'provider_document_id' => 'demo-dokument-1', 'status' => 'sent', 'initiated_by_type' => 'user', 'sent_at' => now()]);

            return ['mail' => (string) DemoMailbox::all()[0]['id'], 'signature' => $signature->id];
        });
    }
}
