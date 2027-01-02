<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Support\Organization;
use EduKSX\Core\Testing\RouteMatrix;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\TransitionFixtures;

/** Testmatrix: Zugänge des Übertritts über EduKSX-Ident in der Verwaltung (Vorschläge, Leitungen, Übergabe), mit dem Ersatz für Ident. */
final class TransitionAccessRoutesTest extends RouteMatrixCase
{
    use IdentTransitionFake, OfficeAccounts, TransitionFixtures;

    /** Die Datensätze entstehen in scene(), nicht schon beim Start. */
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        $this->guard($matrix, [
            'GET /verwaltung/einschulungen/{round}/vorschlaege', 'POST /verwaltung/vorschlaege/{proposal}/ablehnen',
            'POST /verwaltung/vorschlaege/{proposal}/weiterverfolgen' => ['data' => ['codes_sent' => 0]],
            'POST /verwaltung/vorschlaege/{proposal}/zurueckziehen', 'POST /verwaltung/einschulungen/{round}/leitungen',
            'DELETE /verwaltung/austritte/{teacher}',
            'POST /verwaltung/leitungen/{invitation}/neuer-code', 'POST /verwaltung/leitungen/{invitation}/zurueckziehen',
        ], as: 'Sekretariat', tooLow: ['Bearbeiten', 'Schulleitung', 'Schulverwaltung Primar'], foreign: 'Sekretariat, andere Schule');
        $this->guard($matrix, ['GET /verwaltung/uebertritt-zugaenge', 'GET /verwaltung/uebertritt-zugaenge/rueckkehr'], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung']);
        $this->guard($matrix, [
            'POST /verwaltung/uebertritt-zugaenge/leitungen/{invitation}/bestaetigen', 'POST /verwaltung/uebertritt-zugaenge/vorschlaege/{proposal}/bestaetigen',
            'POST /verwaltung/uebertritt-zugaenge/{access}/beenden', 'POST /verwaltung/uebertritt-zugaenge/{access}/freigeben',
        ], as: 'Administration', tooLow: ['Sekretariat', 'Schulleitung'], foreign: 'Administration, andere Schule');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->createAccounts();
        $this->fakeTransitions();
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($this->teacherKeys() + ['transition_lead_binding_id' => $this->lead()->id, 'state' => TransitionAssignmentProposal::NEW, 'expires_at' => now()->addDays(14)])->save();
        $invitation = new TransitionLeadInvitation;
        $invitation->forceFill(['transition_scope_municipality_id' => TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->class->sending_municipality_id)->sole()->id,
            'state' => TransitionLeadInvitation::PURSUED, 'email' => 'leitung@gemeinde.example', 'transition_claim_id' => $this->claim()->id, 'codes_sent' => 1, 'expires_at' => now()->addDays(14)])->save();
        $teacher = TransitionTeacher::query()->findOrFail($proposal->transition_teacher_id);
        $teacher->forceFill(['departed_at' => now()])->save();
        $this->values = ['teacher' => $teacher->id, 'round' => $this->round->id, 'proposal' => $proposal->id, 'invitation' => $invitation->id, 'access' => $this->binding()->id];
        $this->assertSame(self::OWN_SCHOOL, Organization::id());
    }
}
