<?php

namespace Tests\Concerns;

use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Transition\Access\GuestAccesses;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Sitzung des Core ohne den Weg über Link und Codes (#440), für Tests, die nur eine angemeldete Person brauchen. */
trait GuestSessions
{
    protected function guestSession(AccessLink|ParentAccess $access): string
    {
        if ($access->guest_access_id === null) {
            $issued = $access instanceof AccessLink ? GuestAccesses::issueTeacher($access->transitionClass, $access->expires_at) : GuestAccesses::issueParent($access);
            $access->forceFill(['guest_access_id' => $issued['id']])->save();
        }
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table('guest_access_sessions')->insert([
            'id' => $id = (string) Str::uuid7(), 'organization_id' => $access->organization_id, 'guest_access_id' => $access->guest_access_id,
            'session_version' => (int) DB::table('guest_accesses')->where('id', $access->guest_access_id)->value('session_version'),
            'started_at' => $now, 'last_seen_at' => $now, 'expires_at' => now('UTC')->addHour()->format('Y-m-d H:i:s'), 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $id;
    }
}
