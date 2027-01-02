<?php

namespace Tests\Concerns;

use App\Models\TransitionStudent;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Eingeschränkte Bearbeitung eines Kindes wie im Core, dessen Tabelle in der Registry nicht eingerichtet ist */
trait RestrictsStudents
{
    private function restrictStudent(TransitionStudent $student): string
    {
        if (! Schema::hasTable(ProcessingRestrictions::TABLE)) {
            foreach (['2026_12_18_001100_create_processing_restrictions_table', '2026_12_18_004100_create_processing_restriction_watch_table'] as $file) {
                (require base_path('vendor/eduksx/core/database/migrations/processing-restrictions/'.$file.'.php'))->up();
            }
        }
        $id = (string) Str::uuid7();
        DB::table(ProcessingRestrictions::TABLE)->insert(['id' => $id, 'organization_id' => Organization::id(), 'resource' => RestrictionHold::STUDENTS, 'record_id' => $student->id,
            'case_ref' => 'GV-2027-1', 'review_on' => now()->addYear()->toDateString(), 'created_at' => now('UTC')->toDateTimeString(), 'updated_at' => now('UTC')->toDateTimeString()]);
        event(new ProcessingRestricted(Organization::id(), $id, RestrictionHold::STUDENTS, $student->id));

        return $id;
    }
}
