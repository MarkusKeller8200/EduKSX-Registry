<?php

namespace Tests;

use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Schaltet die Anbindung an EduKSX-Ident ein, wie auf einem Server über die Umgebung (#430): Core hängt Routen und
 * Empfänger der Ereignisse schon beim Start an, darum vor dem Start der Anwendung.
 */
trait WithIdent
{
    /** @var array<string, string> */
    private const IDENT_ENVIRONMENT = [
        'EDUKSX_IDENT_ISSUER' => FakeIdent::ISSUER,
        'EDUKSX_IDENT_CLIENT_ID' => 'fake-client-1',
        'EDUKSX_FEDERATION_IDENT_SECRET' => 'fake-secret-0001',
    ];

    protected FakeIdent $ident;

    protected function setUp(): void
    {
        foreach (self::IDENT_ENVIRONMENT as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        // Laravel merkt sich, was ein früherer Test aus `.env` geladen hat, und überschriebe die Werte sonst damit
        Env::enablePutenv();
        parent::setUp();

        $provider = config('eduksx.federation.providers.ident');
        $this->ident = FakeIdent::install('registry');
        config(['eduksx.federation.providers.ident' => $provider]);   // Einrichtung der Registry statt der des Test-Anbieters
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (array_keys(self::IDENT_ENVIRONMENT) as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
        Env::enablePutenv();
        putenv('EDUKSX_FEDERATION_IDENT_SECRET');
    }

    protected function linkIdent(User $user, string $subject = 'fake-sub-0001', string $issuer = FakeIdent::ISSUER): void
    {
        DB::table(Federation::TABLE)->insert(['id' => (string) Str::uuid7(), 'issuer' => $issuer, 'subject' => $subject, 'account_id' => $user->id, 'linked_at' => now()]);
    }

    /** Zu Ident und zurück, wie im Browser. */
    protected function viaIdent(): TestResponse
    {
        $response = $this->get('/anmelden/extern/ident');
        $response->assertRedirectContains(FakeIdent::ISSUER);

        return $this->get($this->ident->authorize((string) $response->headers->get('Location')));
    }

    protected function code(User $user): string
    {
        return Totp::code((string) $user->two_factor_secret);
    }
}
