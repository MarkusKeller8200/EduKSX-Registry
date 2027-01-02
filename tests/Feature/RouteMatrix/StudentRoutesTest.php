<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use EduKSX\Core\Testing\RouteMatrix;
use Tests\Concerns\GivesHandoverConsent;

/** Testmatrix: Seite eines Kindes mit Dokumenten, Entscheiden und Auskunft (/verwaltung/kinder). */
final class StudentRoutesTest extends RouteMatrixCase
{
    use GivesHandoverConsent, OfficeScene;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        $this->guard($matrix, ['GET /verwaltung/kinder/{student}'], as: 'Lesen', tooLow: 'Schulverwaltung Primar', foreign: 'Lesen, andere Schule');

        // Personalien, Prüfung, Unterschrift auf Papier
        $this->guard($matrix, [
            'DELETE /verwaltung/kinder/{student}/eltern/{position}/adressfreigabe', 'PUT /verwaltung/kinder/{student}/eltern/{position}/berechtigung',
            'PUT /verwaltung/kinder/{student}/eltern/{position}/bildverwendung', 'PUT /verwaltung/kinder/{student}/eltern/{position}/einwilligung', 'GET /verwaltung/kinder/{student}/einwilligung.pdf', 'PUT /verwaltung/kinder/{student}/eltern/{position}/zustellung', 'PUT /verwaltung/kinder/{student}/kontaktschutz',
            'POST /verwaltung/kinder/{student}/pruefung', 'PUT /verwaltung/kinder/{student}/resultat', 'POST /verwaltung/kinder/{student}/wieder-oeffnen',
            'POST /verwaltung/kinder/{student}/unterschrift/{kind}/erneut-senden' => ['params' => ['kind' => 'formular']],
            'POST /verwaltung/kinder/{student}/unterschrift/{kind}/zurueckziehen' => ['params' => ['kind' => 'formular']],
        ], as: 'Bearbeiten', tooLow: ['Lesen', 'Schulleitung'], foreign: 'Bearbeiten, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/kinder/{student}/personaldaten.pdf'], as: 'Sekretariat', tooLow: 'Lesen', foreign: 'Sekretariat, andere Schule');

        // ganzes Formular, Meldungen der Eltern, Gesuche, AHV-Nummer
        $this->guard($matrix, [
            'GET /verwaltung/kinder/{student}/entscheid-{decision}.pdf' => ['params' => ['decision' => 'a']], 'GET /verwaltung/kinder/{student}/formular.pdf' => ['params' => ['student' => '{legacyStudent}']],
            'GET /verwaltung/kinder/{student}/scan/{document}.pdf' => ['params' => ['document' => 'formular']], 'GET /verwaltung/kinder/{student}/unterschriebene-blaetter/{original}.pdf',
            'DELETE /verwaltung/kinder/{student}/unterschriebene-blaetter/{original}',
        ], as: 'Administration', tooLow: 'Lesen', foreign: 'Administration, andere Schule');
        $this->guard($matrix, [
            'POST /verwaltung/kinder/{student}/elternmeldungen/uebernehmen', 'POST /verwaltung/kinder/{student}/elternmeldungen/zweite-person/uebernehmen',
            'POST /verwaltung/kinder/{student}/elternmeldungen/zweite-person/verwerfen', 'POST /verwaltung/kinder/{student}/wuensche',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Sonderpädagogik'], foreign: 'Sekretariat, andere Schule');
        $this->guard($matrix, ['PUT /verwaltung/kinder/{student}/ahv-nummer', 'POST /verwaltung/kinder/{student}/ahv-nummer/geprueft'], as: 'Sekretariat', tooLow: ['Administration', 'Bearbeiten'], foreign: 'Sekretariat, andere Schule');

        // Zuteilung, Schulpflege und Zweitgespräch: placement_decisions.read_sensitive
        $this->guard($matrix, [
            'PUT|DELETE /verwaltung/kinder/{student}/anhoerung', 'PUT /verwaltung/kinder/{student}/anhoerung/durchgefuehrt', 'POST /verwaltung/kinder/{student}/anhoerung/einladung', 'GET /verwaltung/kinder/{student}/anhoerung/einladung.pdf',
            'PUT /verwaltung/kinder/{student}/rekurs', 'PUT /verwaltung/kinder/{student}/schulpflege',
            'GET /verwaltung/kinder/{student}/schulpflege/entscheid/{guardian}.docx', 'GET /verwaltung/kinder/{student}/schulpflege/entscheid/{guardian}/vorschau.pdf',
            'GET /verwaltung/kinder/{student}/gespraech/einladung.pdf', 'POST /verwaltung/kinder/{student}/gespraech/einladung/mail',
            'PUT /verwaltung/kinder/{student}/gespraech/planung', 'POST /verwaltung/kinder/{student}/gespraech/planung/mitteilung',
            'GET /verwaltung/kinder/{student}/unterschrift/signiert-b.pdf', 'GET /verwaltung/kinder/{student}/unterschrift/signiert-formular.pdf',
            'POST /verwaltung/kinder/{student}/nicht-eintretend',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Sonderpädagogik'], foreign: 'Administration, andere Schule');

        // Sonderpädagogische Massnahmen: nie die Administration
        $this->guard($matrix, [
            'GET /verwaltung/kinder/{student}/rueckseite.pdf', 'GET /verwaltung/kinder/{student}/unterschrift/signiert-rueckseite.pdf',
            'POST /verwaltung/kinder/{student}/unterschrift-bestaetigen',
        ], as: 'Sonderpädagogik', tooLow: ['Administration', 'Sekretariat'], foreign: 'Sonderpädagogik, andere Schule');

        // Auskunft: nur mit der Zusatzrolle
        $this->guard($matrix, [
            'GET|POST /verwaltung/kinder/{student}/auskunft', 'POST /verwaltung/kinder/{student}/auskunft/uebergabe', 'POST /verwaltung/kinder/{student}/auskunft/vorschau',
        ], as: 'Auskunft', tooLow: ['Administration', 'Schulleitung'], foreign: 'Auskunft, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        config(['registry.parent_mail.enabled' => true]);
        $this->createOffice();
        // «formular.pdf» gibt es nur in einer Einschulung mit den Blättern vor V8
        $round = TransitionRound::factory()->open()->create(['form_version' => TransitionRound::FORMS_LEGACY]);
        $legacy = TransitionStudent::factory()->create(['transition_class_id' => TransitionClass::factory()->create(['transition_round_id' => $round->id])->id, 'family_name' => 'Erfundenkind', 'given_name' => 'Gian']);
        TransitionForm::factory()->create(['transition_student_id' => $legacy->id])->forceFill(['submitted_at' => now()])->save();
        $this->values['legacyStudent'] = $legacy->id;
        $this->giveHandoverConsent(TransitionStudent::query()->findOrFail($this->values['student']));
    }
}
