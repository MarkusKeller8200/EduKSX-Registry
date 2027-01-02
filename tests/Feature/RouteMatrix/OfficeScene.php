<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\AccessLink;
use App\Models\BoardHearing;
use App\Models\ClassAssignmentVariant;
use App\Models\DeliveryReviewGrant;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\LegalBasis;
use App\Models\MunicipalityDelivery;
use App\Models\PaperScan;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\ParentReportItem;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\RoundLegalBasis;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SecondTalkTeacher;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\RegistrySettings;
use App\Transition\Import\ImportGroups;
use App\Transition\Legal\LegalBases;
use App\Transition\Parents\Access\ParentAccessService;
use EduKSX\Core\Settings\Settings;
use Tests\Concerns\ClassAssignmentFixtures;

/**
 * Datensätze der Verwaltung für die Testmatrix: eine Einschulung der eigenen Schule mit Klasse, Kind, Eltern und je einem Datensatz zu
 * jedem Platzhalter im Pfad. Nur erfundene Angaben.
 */
trait OfficeScene
{
    use ClassAssignmentFixtures, OfficeAccounts;

    private const PDF = "%PDF-1.4\n% erfunden\n%%EOF\n";

    protected TransitionStudent $student;

    protected function createOffice(): void
    {
        config(['registry.parents.enabled' => true]);
        app(Settings::class)->set([RegistrySettings::PARENT_CLASS_ANNOUNCEMENT => 'true', RegistrySettings::PARENT_WISHES => true], null);
        $this->createAccounts();
        $this->createClassAssignmentRound();
        $this->student = $student = $this->kids['Anna'];
        $round = $this->round->id;
        $municipality = $this->primaryClass->sending_municipality_id;

        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round, 'email' => 'klp@primar.example', 'family_name' => 'Lehrperson', 'given_name' => 'Klara']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->primaryClass->id, 'transition_teacher_id' => $teacher->id]);
        $link = AccessLink::factory()->create(['transition_class_id' => $this->primaryClass->id, 'transition_teacher_id' => $teacher->id]);
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika@eltern.example']);
        $access = (new ParentAccess)->forceFill(['transition_student_id' => $student->id, 'transition_guardian_id' => $guardian->id,
            'email_hash' => ParentAccessService::emailHash('erika@eltern.example'), 'email_confirmed_at' => now()]);
        $access->save();
        $item = (new ParentReportItem)->forceFill(['transition_round_id' => $round, 'transition_student_id' => $student->id, 'transition_guardian_id' => $guardian->id, 'parent_access_id' => $access->id,
            'target' => 'guardian', 'field' => 'mobile_phone', 'new_value' => '+41 79 000 00 03', 'status' => 'open']);
        $item->save();
        $pending = (new ParentPendingSubmission)->forceFill(['transition_round_id' => $round, 'transition_student_id' => $student->id, 'parent_access_id' => $access->id,
            'kind' => ParentPendingSubmission::SHARE, 'subject' => '', 'payload' => [], 'received_at' => now()]);
        $pending->save();

        // uneinig bis zur Schulpflege, mit Gespräch, Anhörung und Anfrage
        PlacementDecision::query()->where('transition_student_id', $student->id)->firstOrFail()->forceFill(['parent_consent' => 'disagreed'])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'A', 'parent_consent' => 'disagreed']);
        SecondTalkPlan::factory()->create(['transition_student_id' => $student->id, 'secondary_teacher_email' => 'sek@schule.example', 'scheduled_at' => now()->addWeek(), 'place' => 'Zimmer 1']);
        BoardHearing::factory()->create(['transition_student_id' => $student->id]);
        $request = (new SecondTalkRequest)->forceFill(['transition_round_id' => $round, 'transition_student_id' => $student->id, 'message' => 'Erfunden', 'requested_at' => now()]);
        $request->save();
        $talkTeacher = (new SecondTalkTeacher)->forceFill(['transition_round_id' => $round, 'name' => 'Sven Zweitgespräch', 'email' => 'sven@schule.example', 'email_hash' => SecondTalkTeacher::emailHash('sven@schule.example')]);
        $talkTeacher->save();
        $wish = (new PlacementWish)->forceFill(['transition_student_id' => $student->id, 'transition_round_id' => $round, 'kind' => 'school_house', 'secondary_school_house_id' => $this->houseA->id]);
        $wish->save();

        $run = ImportRun::factory()->create(['transition_round_id' => $round, 'sending_municipality_id' => $municipality, 'status' => 'preview', 'report' => ['lines' => []]]);
        $run->forceFill(['denied_groups' => ImportGroups::denied($this->office('Bearbeiten'))])->save();   // «Bearbeiten» hat die Liste hochgeladen
        $row = ImportRow::factory()->create(['import_run_id' => $run->id, 'error_codes' => ['missing_family_name']]);
        $delivery = (new MunicipalityDelivery)->forceFill(['transition_round_id' => $round, 'sending_municipality_id' => $municipality, 'due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now()]);
        $delivery->save();
        $grant = (new DeliveryReviewGrant)->forceFill(['user_id' => $this->office('Lesen')->id, 'municipality_delivery_id' => $delivery->id, 'groups' => ['ahv'], 'mandate_reference' => 'GV-12', 'expires_at' => now()->addDays(7)]);
        $grant->save();
        $variant = (new ClassAssignmentVariant)->forceFill(['transition_round_id' => $round, 'label' => 'A', 'origin' => 'empty']);
        $variant->save();

        $original = new SignedOriginal(['transition_student_id' => $student->id, 'document' => 'formular', 'source' => 'onsite', 'version' => 1, 'signed_at' => now(), 'superseded_at' => now(), 'delete_after' => now()->addYear()]);
        $original->setPdf(self::PDF);
        $original->save();
        $scan = new PaperScan(['transition_student_id' => $student->id, 'document' => 'formular', 'pages' => 1, 'delete_after' => now()->addYear()]);
        $scan->setPdf(self::PDF);
        $scan->save();
        $student->form()->firstOrFail()->forceFill(['special_needs_required' => true])->save();
        foreach ([SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION, SignatureRequest::KIND_SPECIAL_NEEDS] as $kind) {
            $this->signed($kind);
        }

        $content = LegalBases::edition(1)['content'];
        $basis = LegalBasis::query()->create(['label' => 'Eigene Fassung', 'checked_on' => '2027-01-15', 'content' => $content]);
        $release = RoundLegalBasis::query()->create(['transition_round_id' => $round, 'source' => 'eduksx', 'edition' => 1, 'valid_from' => now()->addDay()->toDateString(),
            'label' => 'Test', 'content' => $content, 'checked_on' => '2027-01-15', 'released_at' => now()]);

        $this->values = [
            'round' => $round, 'class' => $this->primaryClass->id, 'student' => $student->id, 'teacher' => $teacher->id, 'link' => $link->id, 'municipality' => $municipality,
            'guardian' => $guardian->id, 'access' => $access->id, 'item' => $item->id, 'pending' => $pending->id, 'secondTalkRequest' => $request->id, 'talkTeacher' => $talkTeacher->id, 'wish' => $wish->id,
            'run' => $run->id, 'row' => $row->id, 'delivery' => $delivery->id, 'grant' => $grant->id, 'variant' => $variant->id, 'original' => $original->id, 'basis' => $basis->id, 'release' => $release->id,
            'position' => '1', 'house' => $this->houseA->id, 'secondaryClass' => $this->class1a->id, 'school' => $this->primaryClass->sending_school_id,
        ];
    }

    private function signed(string $kind): void
    {
        $request = (new SignatureRequest)->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => $kind, 'status' => 'stored', 'provider' => 'fake', 'initiated_by_type' => 'user',
            'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION, 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(), 'signed_sha256' => hash('sha256', self::PDF), 'provider_document_id' => 'erfunden-'.$kind,
        ]);
        $request->save();
        $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addYear()]);
        $document->setPdf(self::PDF, SignedDocument::keyRefFor($kind));
        $document->save();
    }
}
