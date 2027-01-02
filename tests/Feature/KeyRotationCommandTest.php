<?php

namespace Tests\Feature;

use App\Console\Commands\RotateKeysCommand;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\User;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Befehl registry:schluessel-wechseln (#340, Schritt 3): schreibt Werte am Vorgänger-Schlüssel neu, zählt im Probelauf
 * nur und erfasst jede verschlüsselte Spalte. Nur erfundene Schlüssel und Werte.
 */
final class KeyRotationCommandTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_APP_KEY = 'base64:RVJGVU5ERU5lcmZ1bmRlbkVSRlVOREVOZXJmdW5kZW4=';

    private const NEW_NEEDS_KEY = 'base64:TkVVRVJzY2hsdWVzc2VsTkVVRVJzY2hsdWVzc2VsMTI=';

    public function test_probelauf_zaehlt_und_der_lauf_schreibt_neu(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'ERFUNDENESGEHEIMNIS']);
        $measure = TransitionMeasure::factory()->create([
            'transition_student_id' => TransitionStudent::factory()->create()->id,
            'detail' => 'erfundene Massnahme',
        ]);
        DB::table('settings')->insert(['key' => 'erfunden.geheim', 'value' => json_encode(Crypt::encryptString('erfundener Wert'))]);
        DB::table('settings')->insert(['key' => 'erfunden.offen', 'value' => json_encode('bleibt')]);
        $before = $this->stored($user, $measure);

        // ohne Wechsel hängt nichts an einem Vorgänger
        $this->artisan('registry:schluessel-wechseln', ['--probelauf' => true])
            ->expectsOutputToContain('0 Werte hängen noch')->assertSuccessful();

        $this->switchKeys();

        // Probelauf zählt, schreibt aber nichts
        $this->artisan('registry:schluessel-wechseln', ['--probelauf' => true])
            ->expectsOutputToContain('Nichts geschrieben')->assertSuccessful();
        $this->assertSame($before, $this->stored($user, $measure));

        $this->artisan('registry:schluessel-wechseln')->assertSuccessful();
        $this->assertSame(1, DB::table(SecurityLog::table())->where('action', 'keys.rewritten')->count());
        $after = $this->stored($user, $measure);
        foreach ($before as $name => $value) {
            $this->assertNotSame($value, $after[$name], $name.' wurde nicht neu geschrieben');
        }
        $this->assertSame(json_encode('bleibt'), DB::table('settings')->where('key', 'erfunden.offen')->value('value'));

        // ohne Vorgänger weiterhin lesbar, Inhalt und Zeitstempel unverändert
        $this->switchKeys(previous: false);
        $this->assertSame('ERFUNDENESGEHEIMNIS', $user->fresh()->two_factor_secret);
        $this->assertSame('erfundene Massnahme', $measure->fresh()->detail);
        $this->assertSame('erfundener Wert', Crypt::decryptString(json_decode($after['setting'], true)));
        $this->assertEquals($user->updated_at, $user->fresh()->updated_at);

        // zweiter Lauf: nichts mehr zu tun
        $this->artisan('registry:schluessel-wechseln', ['--probelauf' => true])
            ->expectsOutputToContain('0 Werte hängen noch')->assertSuccessful();
    }

    public function test_nicht_lesbare_werte_fuehren_zum_fehler_und_bleiben_stehen(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'ERFUNDENESGEHEIMNIS']);
        $stored = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        // neuer Schlüssel ohne Vorgänger: der alte Wert ist nicht lesbar
        $old = (string) config('app.key');
        $this->switchKeys(previous: false);
        $this->artisan('registry:schluessel-wechseln')->expectsOutputToContain('nicht lesbar')->assertFailed();
        $this->assertSame($stored, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertNotSame($old, (string) config('app.key'));

        // auch der unvollständige Lauf steht mit Anzahlen im Protokoll (Auflage 1270)
        $log = DB::table(SecurityLog::table())->where('action', 'keys.rewritten')->get();
        $this->assertCount(1, $log);
        $details = json_decode((string) $log->first()->details, true);
        $this->assertSame(1, $details['unreadable'] ?? null);
        $this->assertFalse($details['complete'] ?? null);
        $this->assertIsInt($details['rewritten'] ?? null);
    }

    public function test_ohne_pruefwert_schluessel_bricht_der_lauf_ab(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'ERFUNDENESGEHEIMNIS']);
        $stored = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->switchKeys();
        // Schritt 2 vergessen: Vorgänger gesetzt, Prüfwert-Schlüssel leer (Auflage 1271)
        config(['registry.hash_key' => '', 'registry.special_needs_hash_key' => '']);

        $this->artisan('registry:schluessel-wechseln', ['--probelauf' => true])
            ->expectsOutputToContain('REGISTRY_HASH_KEY und REGISTRY_SPECIAL_NEEDS_HASH_KEY leer')->assertFailed();
        $this->artisan('registry:schluessel-wechseln')->assertFailed();
        $this->assertSame($stored, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertSame(0, DB::table(SecurityLog::table())->where('action', 'keys.rewritten')->count());
    }

    public function test_jede_verschluesselte_spalte_ist_erfasst(): void
    {
        $fields = RotateKeysCommand::fields();
        $this->assertSame('app', $fields['users']['columns']['two_factor_secret'] ?? null);
        $this->assertSame('special_needs', $fields['transition_measures']['columns']['detail'] ?? null);
        $this->assertSame('special_details', $fields['transition_student_details']['columns']['special'] ?? null);
        $this->assertSame('app', $fields['mail_connections']['columns']['credentials'] ?? null);
        foreach (RotateKeysCommand::DIRECT as $table => $columns) {
            $this->assertSame($columns, array_intersect_key($fields[$table]['columns'] ?? [], $columns), $table);
        }

        // Wer ausserhalb der Casts verschlüsselt, steht in DIRECT (Tabelle) oder ist hier als flüchtig begründet
        $known = [
            'Casts/SpecialDetailsEncrypted.php' => 'Cast, über die Modelle erfasst',
            'Casts/SpecialNeedsEncrypted.php' => 'Cast, über die Modelle erfasst',
            'Console/Commands/RotateKeysCommand.php' => 'der Befehl selbst',
            'Escola/EscolaSession.php' => 'nur Sitzung und Cache, läuft nach Minuten ab',
            'Escola/Lists/EscolaListSession.php' => 'nur Sitzung und Cache, läuft nach Minuten ab',
            'Http/Controllers/Auth/FactorLinkController.php' => 'nur Sitzung, neuer Schlüssel bis zum Bestätigen (#532)',
            'Models/OnsiteSignature.php' => 'DIRECT onsite_signatures',
            'Models/PaperScan.php' => 'DIRECT paper_scans',
            'Models/SignedDocument.php' => 'DIRECT signed_documents',
            'Models/SignedOriginal.php' => 'DIRECT signed_originals',
            'Transition/Access/TransitionSession.php' => 'nur Sitzung, Link bis zum Code, höchstens 15 Minuten (#440)',
            'Transition/Parents/Access/ParentSession.php' => 'nur Sitzung, Link bis zum Code, höchstens 15 Minuten (#440)',
        ];
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (preg_match('/encryptString\(|Crypt::encrypt\(|encrypt\(\$/', $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }
        sort($found);
        $this->assertSame(array_keys($known), $found, 'Neue Stelle mit Verschlüsselung: in RotateKeysCommand aufnehmen oder hier begründen.');
    }

    /** @return array<string, mixed> */
    private function stored(User $user, TransitionMeasure $measure): array
    {
        return [
            'user' => DB::table('users')->where('id', $user->id)->value('two_factor_secret'),
            'measure' => DB::table('transition_measures')->where('id', $measure->id)->value('detail'),
            'setting' => DB::table('settings')->where('key', 'erfunden.geheim')->value('value'),
        ];
    }

    /** Neue Schlüssel setzen; die bisherigen bleiben als Vorgänger, solange $previous gilt. */
    private function switchKeys(bool $previous = true): void
    {
        static $old = null;
        $old ??= [(string) config('app.key'), (string) config('registry.special_needs_key')];
        config([
            'app.key' => self::NEW_APP_KEY,
            'app.previous_keys' => $previous ? [$old[0]] : [],
            'registry.special_needs_key' => self::NEW_NEEDS_KEY,
            'registry.special_needs_previous_keys' => $previous ? [$old[1]] : [],
            // Prüfwerte bleiben am bisherigen Schlüssel (DEPLOY.md Schritt 2)
            'registry.hash_key' => $old[0],
            'registry.special_needs_hash_key' => $old[1],
        ]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->assertInstanceOf(Encrypter::class, $this->app->make('encrypter'));
    }
}
