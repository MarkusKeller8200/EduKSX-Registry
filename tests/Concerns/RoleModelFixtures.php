<?php

namespace Tests\Concerns;

use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Neues Rollenmodell im Test einschalten und Konten mit Zuweisungen anlegen (#322). */
trait RoleModelFixtures
{
    protected function stage(string $stage, bool $switched = false): void
    {
        config(['registry.access_core' => $stage]);
        if ($switched) {
            DB::table('settings')->insert(['key' => RoleModel::SINCE, 'value' => json_encode(now()->toIso8601String()), 'updated_at' => now()]);
        }
        RoleModel::apply();
        RoleModel::register();
    }

    protected function switchOn(): void
    {
        $this->stage(RoleModel::ON, true);
        ManifestReleases::baseline(Organization::id());
    }

    protected function assign(User $user, string ...$functions): void
    {
        foreach ($functions as $function) {
            DB::table('access_assignments')->insert([
                'id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'actor' => 'person', 'subject' => $user->id, 'function_role' => $function,
                'module_roles' => null, 'requested_by_id' => 'system', 'scopes' => json_encode(['organization' => Organization::id()]), 'state' => Assignments::ACTIVE,
                'valid_from' => now()->subDay(), 'valid_until' => now()->addYear(), 'created_at' => now(), 'updated_at' => now(), 'created_by_id' => 'system', 'updated_by_id' => 'system',
            ]);
        }
    }

    /** Konto ohne heutige Rechte (reader), dessen Rechte nur aus den Funktionen kommen. */
    protected function account(string ...$functions): User
    {
        $user = User::factory()->role('reader')->withTwoFactor()->create();
        $this->assign($user, ...$functions);

        return $user;
    }

    protected function login(User $user): User
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        session([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    /** @return list<array<string, mixed>> Einträge des Zugriffsprotokolls: Aktion und Angaben */
    protected function entries(): array
    {
        return DB::table('security_events')->where('action', 'like', 'access.decision.%')->orderBy('id')->get()
            ->map(fn (object $row): array => ['action' => $row->action, ...(array) json_decode((string) $row->details, true)])->all();
    }
}
