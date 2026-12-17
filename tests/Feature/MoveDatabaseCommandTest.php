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
        $this->file = sys_get_temp_dir().'/umzug-'.bin2hex(random_bytes(8)).'.sqlite';
        touch($this->file);
        config(['database.connections.'.self::SOURCE => [
            // ohne Fremdschlüsselprüfung: die Fabriken legen verknüpfte Zeilen auf der Standardverbindung an
            'driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => false,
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

    public function test_kopiert_alle_tabellen_und_laesst_die_zeilen_unveraendert(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        $user = User::factory()->connection(self::SOURCE)->role('admin')->withTwoFactor()->create();
        $student = TransitionStudent::factory()->connection(self::SOURCE)->create(['family_name' => 'Erfundenkind', 'given_name' => 'Anna']);
        $sourceUsers = (int) DB::connection(self::SOURCE)->table('users')->count();
        $sourceStudents = (int) DB::connection(self::SOURCE)->table('transition_students')->count();
        $sourceRow = (array) DB::connection(self::SOURCE)->table('users')->where('id', $user->id)->first();
        DB::purge(self::SOURCE);

        // Probelauf schreibt nichts
        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--probelauf' => true])
            ->expectsOutputToContain('Nichts geschrieben')->assertSuccessful();
        $this->assertFalse(User::query()->whereKey($user->id)->exists());

        // ohne Bestätigung ersetzt --ersetzen nichts
        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--ersetzen' => true])
            ->expectsConfirmation('Abzug des Ziels vorhanden, Ziel jetzt ersetzen?', 'no')->assertFailed();
        $this->assertFalse(User::query()->whereKey($user->id)->exists());

        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, '--ersetzen' => true])
            ->expectsConfirmation('Abzug des Ziels vorhanden, Ziel jetzt ersetzen?', 'yes')->assertSuccessful();

        $this->assertSame($sourceUsers, User::query()->count());
        $this->assertSame($sourceStudents, TransitionStudent::query()->withoutGlobalScopes()->count());
        $copied = User::query()->findOrFail($user->id);
        $this->assertSame($user->email, $copied->email);
        $this->assertSame($user->role, $copied->role);
        $moved = TransitionStudent::query()->withoutGlobalScopes()->findOrFail($student->id);
        $this->assertSame('Erfundenkind', $moved->family_name);
        $this->assertSame('Anna', $moved->given_name);
        // Rohwerte: Wahrheitswerte kommen als solche an, verschlüsselte Werte (Laravel-Umschlag) unverändert
        $targetRow = (array) DB::table('users')->where('id', $user->id)->first();
        foreach ($sourceRow as $column => $value) {
            if (is_bool($targetRow[$column])) {
                $this->assertSame((bool) $value, $targetRow[$column], $column);
            } elseif (is_string($value) && str_starts_with($value, 'eyJ')) {
                $this->assertSame($value, $targetRow[$column], $column);
            }
        }
        $event = DB::table('security_events')->where('action', 'database.moved')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Erfundenkind', (string) json_encode($event));
    }

    public function test_bestehende_konten_im_ziel_sperren_den_umzug_ohne_ersetzen(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        $existing = User::factory()->create();
        DB::purge(self::SOURCE);

        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file])
            ->expectsOutputToContain('bereits Konten')->assertFailed();
        $this->assertTrue(User::query()->whereKey($existing->id)->exists());
    }

    public function test_fehler_beim_einfuegen_laesst_das_ziel_leer_und_nennt_keine_werte(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        $user = User::factory()->connection(self::SOURCE)->create();
        // SQLite nimmt Text in einer Zeitspalte an, PostgreSQL weist ihn ab
        DB::connection(self::SOURCE)->table('users')->where('id', $user->id)->update(['created_at' => 'geheimwert-kein-datum']);
        DB::purge(self::SOURCE);

        $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file])
            ->expectsOutputToContain('Tabelle «users»')
            ->doesntExpectOutputToContain('geheimwert')
            ->assertFailed();
        $this->assertSame(0, User::query()->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'database.moved')->exists());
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

    public function test_probelauf_meldet_fehlendes_recht_ohne_zu_schreiben(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('nur auf PostgreSQL');
        }
        if (! (bool) DB::selectOne('SELECT rolsuper FROM pg_roles WHERE rolname = current_user')->rolsuper) {
            $this->markTestSkipped('braucht einen Superuser im Prüflauf, um eine Rolle ohne Recht anzulegen');
        }
        User::factory()->connection(self::SOURCE)->create();
        DB::purge(self::SOURCE);
        // Rolle ohne Superuser und ohne SET ON PARAMETER; Rollen entstehen in der Transaktion des Tests und verschwinden mit ihr
        DB::statement('CREATE ROLE umzug_ohne_recht NOLOGIN');
        DB::statement('GRANT USAGE ON SCHEMA public TO umzug_ohne_recht');
        DB::statement('GRANT SELECT ON ALL TABLES IN SCHEMA public TO umzug_ohne_recht');
        DB::statement('SET ROLE umzug_ohne_recht');

        try {
            foreach ([['--probelauf' => true], []] as $options) {
                $this->artisan('registry:datenbank-umziehen', ['quelle' => $this->file, ...$options])
                    ->expectsOutputToContain('session_replication_role')
                    ->expectsOutputToContain('GRANT SET ON PARAMETER session_replication_role TO umzug_ohne_recht')
                    ->assertFailed();
            }
        } finally {
            DB::statement('RESET ROLE');
        }
        $this->assertSame(0, User::query()->count());
    }
}
