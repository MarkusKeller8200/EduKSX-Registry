<?php

namespace Tests\Feature\RouteMatrix;

use App\Auth\TwoFactor;
use App\Models\User;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Testing\AssertsRouteMatrix;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ein Bereich der Testmatrix (#1047, KONZEPT-API-GUIDELINE C10 Nr. 5). Je Route prüft der Core ohne Anmeldung, mit zu tiefer Rolle, mit
 * fremder Kennung und zuletzt das zulässige Konto. Die Datensätze des Bereichs entstehen einmal; jede Route läuft in einer eigenen
 * Transaktion, die danach zurückgeht. Ob keine Route fehlt, prüft {@see RouteMatrixTest} über alle Bereiche zusammen.
 */
abstract class RouteMatrixCase extends TestCase
{
    use AssertsRouteMatrix, RefreshDatabase;

    /** @var array<string, string> Platzhalter im Pfad → Kennung aus den Datensätzen des Bereichs */
    protected array $values = [];

    /** Einträge des Bereichs. Ohne Zugriff auf die Datenbank, damit die Prüfung auf Vollständigkeit sie lesen kann. */
    abstract public function matrix(): RouteMatrix;

    /** Datensätze des Bereichs, in der eigenen Schule. */
    abstract protected function scene(): void;

    /**
     * Ausnahmen mit Begründung: Routen, die sich in der Matrix nicht abbilden lassen. Der Bereich prüft sie in einem eigenen Test.
     *
     * @return array<string, string>
     */
    public function exceptions(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        Organization::set(null);
        parent::tearDown();
    }

    public function test_jede_route_des_bereichs_weist_unbefugte_ab(): void
    {
        Mail::fake();
        $this->scene();
        $this->assertMatrixPart($this->matrix());
    }

    /** Wie assertRouteMatrix() des Core, aber ohne die Routen der anderen Bereiche zu verlangen. */
    protected function assertMatrixPart(RouteMatrix $matrix): void
    {
        $routes = $this->matrixRoutes();
        $organization = Organization::current();
        $problems = [];
        foreach ($matrix->entries() as $key => $entry) {
            if (! isset($routes[$key])) {
                $problems[] = "{$key}: Route gibt es nicht";

                continue;
            }
            if ($entry->public) {
                continue;
            }
            Cache::flush();   // Drosselung: jede Route zählt für sich
            Organization::set($organization);
            DB::beginTransaction();
            try {
                array_push($problems, ...$this->matrixProblems($matrix, $key, $entry, $routes[$key]));
            } finally {
                DB::rollBack();
            }
        }
        $this->matrixReset();
        $this->assertSame([], $problems, 'Routen weisen nicht ab oder lassen das zulässige Konto nicht durch (C10 Nr. 5).');
    }

    /** Alle {@see exceptions()} des Bereichs sind für alle geschlossen: ohne Anmeldung zur Anmeldung, mit dem Konto mit allen Rechten 404. Öffnet jemand eine davon, gehört sie in die Matrix. */
    protected function assertClosed(string $user): void
    {
        $routes = $this->matrixRoutes();
        foreach (array_keys($this->exceptions()) as $key) {
            $this->assertArrayHasKey($key, $routes);
            $parameters = array_intersect_key(['id' => (string) Str::uuid7(), 'key' => 'org.a.b', 'step' => 'bestaetigen'], array_flip($routes[$key]->parameterNames()));
            $url = app('url')->toRoute($routes[$key], $parameters, true);
            $method = explode(' ', $key, 2)[0];
            $this->matrixReset();
            $this->call($method, $url)->assertRedirect('/anmelden');
            $this->matrixReset();
            $this->enterAs($user);
            $this->assertSame(404, $this->call($method, $url)->getStatusCode(), $key);
        }
    }

    /**
     * Mehrere einzeln genannte Routen mit denselben Konten. Platzhalter kommen aus {@see $values}; ein Eintrag mit Schlüssel gibt eigene
     * Werte («params»), Eingaben («data»), eine Anfrage als JSON («json») oder den Stand der Daten («unchanged», wenn die Abweisung eine
     * Weiterleitung mit Meldung ist) mit.
     *
     * @param  array<int|string, string|array{params?: array<string, string>, data?: array<string, mixed>|(Closure(): array<string, mixed>), json?: bool, unchanged?: Closure(): mixed}>  $routes
     * @param  string|list<string>  $tooLow
     * @param  string|list<string>  $foreign
     */
    protected function guard(RouteMatrix $matrix, array $routes, string $as, string|array $tooLow = [], string|array $foreign = [], ?string $because = null): void
    {
        foreach ($routes as $key => $value) {
            $route = is_string($value) ? $value : (string) $key;
            $own = is_array($value) ? $value : [];
            $data = $own['data'] ?? null;
            $matrix->guarded($route, $as, $tooLow, $foreign, $because,
                parameters: fn (): array => $this->parameters($route, $own['params'] ?? []),
                data: is_array($data) ? fn (): array => $data : $data, json: $own['json'] ?? false, unchanged: $own['unchanged'] ?? null);
        }
    }

    /**
     * @param  array<string, string>  $own
     * @return array<string, string>
     */
    private function parameters(string $route, array $own): array
    {
        preg_match_all('/\{(\w+)\??\}/', $route, $names);
        $parameters = [];
        foreach ($names[1] as $name) {
            // «{anderer}» nimmt den Wert eines anders benannten Datensatzes
            $value = $own[$name] ?? '{'.$name.'}';
            $parameters[$name] = preg_match('/^\{(\w+)\}$/', $value, $alias) === 1
                ? $this->values[$alias[1]] ?? $this->fail("{$route}: Wert für «{$alias[1]}» fehlt.") : $value;
        }

        return $parameters;
    }

    /** Konto mit eben bestätigtem zweitem Faktor anmelden. */
    protected function enterAs(string $user): void
    {
        $this->actingAs(User::query()->findOrFail($user))->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    /** Erfundenes Bild, damit Logo- und Bildrouten etwas ausliefern. */
    protected static function jpeg(): string
    {
        $image = imagecreatetruecolor(100, 40);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
