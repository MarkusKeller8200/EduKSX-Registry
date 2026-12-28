<?php

namespace Tests\Concerns;

use App\Approvals\SchoolApprovals;
use App\Models\SchoolApproval;

/** Bestätigung der Schule oder der Schulpflege festhalten (#780), bei einem Brief für den heutigen Wortlaut. */
trait ApprovesTexts
{
    private function approve(string $subject, ?string $scope = null): SchoolApproval
    {
        $hash = collect(SchoolApprovals::overview())->firstWhere('subject', $subject)['text_hash'] ?? null;

        return SchoolApprovals::record($subject, SchoolApprovals::SCHOOL_BOARD, now()->startOfDay(), 'Geschäft 2027-1', $scope, $hash, null);
    }
}
