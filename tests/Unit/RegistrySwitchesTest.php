<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Wahr/Falsch-Schalter in config/registry.php (#534): «off» und «no» sind aus, Tippfehler gelten wie die Vorgabe, bei schützenden
 * Schaltern (Probelauf, Testmodus, Demo) als ein (Auflage 1549).
 */
final class RegistrySwitchesTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> Variable, Pfad in der Konfiguration, Wert bei Tippfehler */
    public static function switches(): array
    {
        return [
            'Rollen aus Ident' => ['REGISTRY_IDENT_ROLES', 'ident_roles.enabled', false],
            'Neue Konten aus Ident' => ['REGISTRY_IDENT_NEW_ACCOUNTS', 'ident_roles.new_accounts', false],
            'Übertritt an Ident' => ['REGISTRY_IDENT_TRANSITIONS', 'ident_transitions.enabled', false],
            'Zugänge im Übertritt über Ident' => ['REGISTRY_IDENT_TRANSITION_ACCESS', 'ident_transitions.access', false],
            'Suchmaschinen' => ['REGISTRY_SUCHMASCHINEN', 'search_index', true],
            'Glossary' => ['GLOSSARY_EMBED_ENABLED', 'glossary.enabled', true],
            'PDF an Eltern' => ['REGISTRY_PARENT_DECISION_MAIL', 'parent_mail.enabled', false],
            'Elternzugang' => ['REGISTRY_PARENT_ACCESS', 'parents.enabled', false],
            'Probelauf Deepsign' => ['DEEPSIGN_PROBELAUF', 'signature.dry_run', true],
            'Testmodus' => ['REGISTRY_TEST_MODE', 'test_mode.enabled', true],
            'Klasseneinteilung' => ['REGISTRY_CLASS_ASSIGNMENT', 'features.class_assignment', false],
            'Schullaufbahn' => ['REGISTRY_CAREER', 'features.career', false],
            'Escola-Übertragung' => ['REGISTRY_ESCOLA_TRANSFER', 'features.escola_transfer', false],
            'Klassenlisten aus Escola' => ['REGISTRY_ESCOLA_LISTS', 'features.escola_lists', false],
            'Listen der Primarschulgemeinde' => ['REGISTRY_DELIVERY_LISTS', 'features.delivery_lists', false],
            'Geschützte Angaben in diesen Listen' => ['REGISTRY_DELIVERY_LISTS_PROTECTED', 'features.delivery_lists_protected', false],
            'Deepsign' => ['REGISTRY_SIGNATURE_DEEPSIGN', 'features.deepsign', false],
            'Unterschrift vor Ort' => ['REGISTRY_SIGNATURE_ONSITE', 'features.onsite_signature', false],
            'Demo' => ['REGISTRY_DEMO', 'demo.enabled', true],
        ];
    }

    #[DataProvider('switches')]
    public function test_aus_ein_und_tippfehler(string $variable, string $path, bool $typo): void
    {
        foreach (['off', 'no', 'false', '0', '', 'OFF'] as $value) {
            $this->assertFalse($this->read($variable, $value, $path), "{$variable}={$value}");
        }
        foreach (['on', 'yes', 'true', '1'] as $value) {
            $this->assertTrue($this->read($variable, $value, $path), "{$variable}={$value}");
        }
        $this->assertSame($typo, $this->read($variable, 'flase', $path), "{$variable} mit Tippfehler");
    }

    public function test_tippfehler_beim_probelauf_sendet_auch_in_produktion_nichts(): void
    {
        $this->assertTrue($this->with('APP_ENV', 'production', fn (): bool => $this->read('DEEPSIGN_PROBELAUF', 'ture', 'signature.dry_run')));
        $this->assertFalse($this->with('APP_ENV', 'production', fn (): bool => $this->read('GLOSSARY_EMBED_ENABLED', 'ture', 'glossary.enabled')));
    }

    public function test_kein_schalter_liest_mit_bool_env(): void
    {
        $this->assertStringNotContainsString('(bool) env(', (string) file_get_contents(config_path('registry.php')));
    }

    private function read(string $variable, string $value, string $path): bool
    {
        return $this->with($variable, $value, fn (): bool => Arr::get(require config_path('registry.php'), $path));
    }

    /** @param \Closure(): bool $read */
    private function with(string $variable, string $value, \Closure $read): bool
    {
        [$env, $server, $process] = [$_ENV[$variable] ?? null, $_SERVER[$variable] ?? null, getenv($variable)];
        putenv($variable.'='.$value);
        $_ENV[$variable] = $_SERVER[$variable] = $value;
        try {
            return $read();
        } finally {
            putenv($process === false ? $variable : $variable.'='.$process);
            unset($_ENV[$variable], $_SERVER[$variable]);
            if ($env !== null) {
                $_ENV[$variable] = $env;
            }
            if ($server !== null) {
                $_SERVER[$variable] = $server;
            }
        }
    }
}
