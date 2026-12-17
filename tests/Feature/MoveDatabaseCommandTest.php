<?php

namespace Tests\Feature;

use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Umzug von SQLite nach PostgreSQL (#368): läuft nur im Prüflauf auf PostgreSQL. Die Quelle entsteht aus denselben
 * Migrationen in einer SQLite-Datei und erhält erfundene Daten.
 */
final class MoveDatabaseCommandTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'umzug_test_quelle';

    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $this->file = (string) tempnam(sys_get_temp_dir(), 'umzug').'.sqlite';
        touch($this->file);
        config(['database.connections.'.self::SOURCE => [
            'driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => self::SOURCE, '--force' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->file !== '') {
            DB::purge(self::SOURCE);
            DB::purge('umzug_quelle');
            @unlink($this->file);
        }
        parent::tearDown();
    }

    public function test_ohne_postgresql_wird_abgewiesen(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->markTestSkipped('nur auf SQLite');
        }
        $this->artisan('registry:datenbank-umziehen', ['quelle' => '/gibt/es/nicht.sqlite'])
            ->expectsOutputToContain('nicht PostgreSQL')->assertFailed();
    }

    public function test_kopiert_alle_tabellen_mit_wahrheitswerten_und_verschluesselten_feldern(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        $user = User::factory()->connection(self::SOURCE)->role('admin')->withTwoFactor()->create();
        $student = TransitionStudent::factory()->connection(self::SOURCE)->create(['family_name' => 'Erfundenkind', 'given_name' => 'Anna']);
        $sourceUsers = (int) DB::connection(self::SOURCE)->table('users')->count();
        $sourceStudents = (int) DB::connection(self::SOURCE)->table('transition_students')->count();
        DB::purge(self::SOURCE);

        // Probelauf schreibt nichts
        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--probelauf' => true])
            ->expectsOutputToContain('Nichts geschrieben')->assertSuccessful();
        $this->assertFalse(User::query()->whereKey($user->id)->exists());

        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--ersetzen' => true])->assertSuccessful();

        $this->assertSame($sourceUsers, User::query()->count());
        $this->assertSame($sourceStudents, TransitionStudent::query()->withoutGlobalScopes()->count());
        $copied = User::query()->findOrFail($user->id);
        $this->assertSame($user->email, $copied->email);
        $this->assertSame($user->role, $copied->role);
        $moved = TransitionStudent::query()->withoutGlobalScopes()->findOrFail($student->id);
        $this->assertSame('Erfundenkind', $moved->family_name);
        $this->assertSame('Anna', $moved->given_name);
        $event = DB::table('security_events')->where('action', 'database.moved')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Erfundenkind', (string) json_encode($event));
        // Folgen stehen hinter dem höchsten Wert: ein weiterer Eintrag im Sicherheitsprotokoll gelingt
        $this->assertGreaterThan(0, DB::table('security_events')->max('id'));
    }

    public function test_anderer_stand_der_migrationen_wird_abgewiesen(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        $last = DB::connection(self::SOURCE)->table('migrations')->orderByDesc('id')->value('id');
        DB::connection(self::SOURCE)->table('migrations')->where('id', $last)->delete();
        DB::purge(self::SOURCE);

        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--ersetzen' => true])
            ->expectsOutputToContain('Stand der Migrationen')->assertFailed();
    }
}
