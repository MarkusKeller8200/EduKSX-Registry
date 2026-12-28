<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Vertrag der Verwaltungsoperationen (U11, #25): Operationen mit x-registry-implementation.status «planned» haben
 * noch keine API-Route (Ausnahmeregister bis Ident), beschreiben aber eine bestehende Web-Route. Der Test hält
 * Vertrag und Web-Routen gleich: Route vorhanden, gleiches Recht, alle genannten Rechte bekannt.
 */
final class OpenApiContractTest extends TestCase
{
    private const SPEC = __DIR__.'/../../openapi/registry-v1.json';

    private const METHODS = ['get', 'put', 'post', 'patch', 'delete'];

    /** @return array<string, mixed> */
    private static function spec(): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents(self::SPEC), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Operationen ohne API-Route, im Format von assertOpenApiConforms (z. B. «GET /api/v1/transition-rounds/{}»).
     *
     * @return list<string>
     */
    public static function plannedOperations(): array
    {
        $spec = self::spec();
        $prefix = rtrim((string) parse_url((string) ($spec['servers'][0]['url'] ?? ''), PHP_URL_PATH), '/');
        $planned = [];
        foreach (self::operations($spec) as [$method, $path, $operation]) {
            if (($operation['x-registry-implementation']['status'] ?? null) === 'planned') {
                $planned[] = strtoupper($method).' '.self::normalize($prefix.'/'.ltrim($path, '/'));
            }
        }

        return $planned;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return list<array{string, string, array<string, mixed>}>
     */
    private static function operations(array $spec): array
    {
        $list = [];
        foreach ((array) ($spec['paths'] ?? []) as $path => $operations) {
            foreach ((array) $operations as $method => $operation) {
                if (in_array($method, self::METHODS, true) && is_array($operation)) {
                    $list[] = [(string) $method, (string) $path, $operation];
                }
            }
        }

        return $list;
    }

    private static function normalize(string $path): string
    {
        return (string) preg_replace('/\{[^}]+\}/', '{}', rtrim($path, '/'));
    }

    /**
     * Seite mit mehreren Registern und je eigenem Recht (#702): Der Controller prüft und liefert die Fälle nur mit dem Recht
     * der Operation; Nachweis in `SecondTalkPageTest::test_ohne_recht_auf_die_faelle_nur_die_lehrpersonen`.
     */
    private const CHECKED_IN_CONTROLLER = ['listSecondTalks'];

    public function test_planned_operations_are_listed(): void
    {
        // Verwaltungsoperationen Teil A: 4 Einschulungen, 7 Import, 10 Stand (#65: Zuteilungsentscheid-PDF), dazu die Pakete A, B und C (#66: 3, #67: 1)
        // Assistent P1 (#110: 1, #112: 4, #113: 2)
        // P3 (#114: 4, #115: 5)
        // Klasseneinteilung (#31: 15)
        // Zuteilungswünsche (#704: 1)
        // Personaldaten V8 (#825: 1)
        $this->assertCount(63, self::plannedOperations());
    }

    public function test_vertrag_ist_als_entwurf_gekennzeichnet_solange_nichts_freigeschaltet_ist(): void
    {
        $spec = self::spec();
        $operations = 0;
        foreach (self::operations($spec) as $ignored) {
            $operations++;
        }

        // #337: Solange jede Operation nur geplant ist, ist der Vertrag ein Entwurf und sagt das auch. Mit der ersten
        // freigeschalteten Operation fällt die Kennzeichnung weg (Beschreibung und README anpassen).
        $draft = count(self::plannedOperations()) === $operations;
        $this->assertSame($draft ? 'draft' : null, $spec['info']['x-registry-status'] ?? null);
        $this->assertSame($draft, str_starts_with((string) $spec['info']['description'], '**Entwurf'));
    }

    public function test_planned_operations_have_no_api_route(): void
    {
        // Wird eine Operation als API umgesetzt, gehört sie aus dem Ausnahmeregister (status nicht mehr «planned»)
        $apiRoutes = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $apiRoutes[] = $method.' '.self::normalize('/'.ltrim($route->uri(), '/'));
            }
        }
        $this->assertSame([], array_values(array_intersect(self::plannedOperations(), $apiRoutes)));
    }

    /** Rechte aller Operationen stehen in config/eduksx.php; eine öffentliche Operation braucht hier eine Ausnahme. */
    public function test_planned_operations_match_web_routes_and_abilities(): void
    {
        $abilities = array_keys((array) config('eduksx.access.abilities'));
        $routes = RouteFacade::getRoutes()->getRoutes();

        foreach (self::operations(self::spec()) as [$method, $path, $operation]) {
            $id = (string) ($operation['operationId'] ?? $method.' '.$path);
            $ability = (string) ($operation['x-eduksx-ability'] ?? '');
            $this->assertContains($ability, $abilities, "{$id}: x-eduksx-ability ist kein bekanntes Recht.");
            foreach ((array) ($operation['x-registry-additional-abilities'] ?? []) as $extra) {
                $this->assertContains((string) ($extra['ability'] ?? ''), $abilities, "{$id}: zusätzliches Recht unbekannt.");
                $this->assertNotEmpty($extra['when'] ?? null, "{$id}: zusätzliches Recht ohne «when».");
            }

            if (($operation['x-registry-implementation']['status'] ?? null) !== 'planned') {
                continue;
            }
            $webRoute = (string) ($operation['x-registry-implementation']['web_route'] ?? '');
            $this->assertMatchesRegularExpression('#^(GET|POST|PUT|PATCH|DELETE) /\S+$#', $webRoute, "{$id}: web_route fehlt.");
            [$webMethod, $webUri] = explode(' ', $webRoute, 2);

            $route = collect($routes)->first(fn (Route $r): bool => in_array($webMethod, $r->methods(), true)
                && self::normalize('/'.ltrim($r->uri(), '/')) === self::normalize($webUri));
            $this->assertInstanceOf(Route::class, $route, "{$id}: Web-Route {$webRoute} gibt es nicht (Vertrag nachführen).");

            $middleware = $route->gatherMiddleware();
            if (! in_array($id, self::CHECKED_IN_CONTROLLER, true)) {
                $this->assertContains('can:'.$ability, $middleware, "{$id}: Web-Route {$webRoute} prüft ein anderes Recht als x-eduksx-ability.");
            }
            $this->assertContains('auth', $middleware, "{$id}: Web-Route {$webRoute} ohne Anmeldung.");
            $this->assertContains('two-factor', $middleware, "{$id}: Web-Route {$webRoute} ohne zweiten Faktor.");
        }
    }
}
