<?php

namespace Tests\Feature;

use App\Casts\SpecialDetailsEncrypted;
use App\Casts\SpecialNeedsEncrypted;
use App\Support\HashKey;
use App\Transition\Form\DocumentCodes;
use Illuminate\Contracts\Encryption\DecryptException;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Schlüsselwechsel (#340): Prüfwerte hängen an einem eigenen Schlüssel (HashKey), die Rückseite und die besonderen
 * Angaben lesen mit Vorgänger-Schlüsseln. Nur erfundene Schlüssel.
 */
final class KeyRotationTest extends TestCase
{
    private const OTHER_APP_KEY = 'base64:RVJGVU5ERU5lcmZ1bmRlbkVSRlVOREVOZXJmdW5kZW4=';

    private const OTHER_NEEDS_KEY = 'base64:TkVVRVJzY2hsdWVzc2VsTkVVRVJzY2hsdWVzc2VsMTI=';

    private const OTHER_DETAILS_KEY = 'base64:REVUQUlMU25ldURFVEFJTFNuZXVERVRBSUxTbmV1MTI=';

    public function test_pruefwerte_ohne_eigene_angabe_wie_bisher(): void
    {
        $this->assertSame((string) config('app.key'), HashKey::get());
        $this->assertSame(SpecialNeedsEncrypted::encrypter()->getKey(), HashKey::specialNeeds());
    }

    public function test_pruefwerte_bleiben_beim_wechsel_des_app_schluessels_gueltig(): void
    {
        $values = ['given_name' => 'Zoe', 'division' => 'A'];
        $before = DocumentCodes::stateHash($values, 'formular');
        $old = (string) config('app.key');

        // vor dem Wechsel: bisherigen Wert festhalten, dann APP_KEY wechseln
        config(['registry.hash_key' => $old, 'app.key' => self::OTHER_APP_KEY]);
        $this->assertSame($old, HashKey::get());
        $this->assertSame($before, DocumentCodes::stateHash($values, 'formular'));

        // ohne Festhalten wären alle Prüfwerte entwertet
        config(['registry.hash_key' => '']);
        $this->assertNotSame($before, DocumentCodes::stateHash($values, 'formular'));
    }

    public function test_stand_der_rueckseite_bleibt_beim_wechsel_des_k4_schluessels_gueltig(): void
    {
        $values = ['measure_1' => true];
        $before = DocumentCodes::stateHash($values, 'rueckseite');
        $old = (string) config('registry.special_needs_key');

        config([
            'registry.special_needs_hash_key' => $old,
            'registry.special_needs_key' => self::OTHER_NEEDS_KEY,
            'registry.special_needs_previous_keys' => [$old],
        ]);
        $this->assertSame($before, DocumentCodes::stateHash($values, 'rueckseite'));

        config(['registry.special_needs_hash_key' => '']);
        $this->assertNotSame($before, DocumentCodes::stateHash($values, 'rueckseite'));
    }

    public function test_eigene_schluessel_fuer_pruefwerte_werden_geprueft(): void
    {
        config(['registry.hash_key' => 'zu-kurz']);
        try {
            HashKey::get();
            $this->fail('Zu kurzer REGISTRY_HASH_KEY wurde angenommen');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('REGISTRY_HASH_KEY', $e->getMessage());
        }

        // der Schlüssel für den Stand der Rückseite darf nicht der allgemeine sein
        config(['registry.hash_key' => '', 'registry.special_needs_hash_key' => (string) config('app.key')]);
        try {
            HashKey::specialNeeds();
            $this->fail('APP_KEY als Schlüssel für den Stand der Beilage «Fördermassnahmen» angenommen');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('unterscheiden', $e->getMessage());
        }

        // «base64:…» muss lesbar sein
        config(['registry.special_needs_hash_key' => 'base64:'.str_repeat('!', 40)]);
        $this->expectException(RuntimeException::class);
        HashKey::specialNeeds();
    }

    public function test_rueckseite_und_besondere_angaben_lesen_mit_vorgaenger_schluessel(): void
    {
        foreach ([
            [SpecialNeedsEncrypted::class, 'special_needs', self::OTHER_NEEDS_KEY],
            [SpecialDetailsEncrypted::class, 'special_details', self::OTHER_DETAILS_KEY],
        ] as [$cast, $name, $new]) {
            $old = (string) config("registry.{$name}_key");
            $stored = $cast::encrypter()->encryptString('erfundener Eintrag');

            // neuer Schlüssel ohne Vorgänger: alte Werte sind nicht lesbar
            config(["registry.{$name}_key" => $new, "registry.{$name}_previous_keys" => []]);
            try {
                $cast::encrypter()->decryptString($stored);
                $this->fail($name.': ohne Vorgänger-Schlüssel lesbar');
            } catch (DecryptException) {
            }

            // mit Vorgänger: lesbar; neu geschrieben wird mit dem neuen Schlüssel
            config(["registry.{$name}_previous_keys" => [$old]]);
            $this->assertSame('erfundener Eintrag', $cast::encrypter()->decryptString($stored));
            $rewritten = $cast::encrypter()->encryptString('erfundener Eintrag');
            config(["registry.{$name}_previous_keys" => []]);
            $this->assertSame('erfundener Eintrag', $cast::encrypter()->decryptString($rewritten));

            // ungültiger Vorgänger wird abgelehnt
            config(["registry.{$name}_previous_keys" => ['kein-schluessel']]);
            try {
                $cast::encrypter();
                $this->fail($name.': ungültiger Vorgänger-Schlüssel angenommen');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('PREVIOUS_KEYS', $e->getMessage());
            }

            // ein Vorgänger darf nicht der APP_KEY sein
            config(["registry.{$name}_previous_keys" => [(string) config('app.key')]]);
            try {
                $cast::encrypter();
                $this->fail($name.': APP_KEY als Vorgänger-Schlüssel angenommen');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('anderswo', $e->getMessage());
            }
            config(["registry.{$name}_key" => $old, "registry.{$name}_previous_keys" => []]);
        }
    }

    public function test_kein_pruefwert_haengt_direkt_am_app_schluessel(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            // HashKey bildet die Prüfwerte, KeyMaterial liest den Schlüssel nur zum Vergleichen
            if (in_array($file->getRelativePathname(), ['Support/HashKey.php', 'Support/KeyMaterial.php'], true)) {
                continue;
            }
            if (preg_match("/config\\(\\s*['\"]app\\.key['\"]/", $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found, 'Prüfwerte über App\Support\HashKey bilden, nicht direkt mit dem APP_KEY.');
    }
}
