<?php

namespace Tests\Feature\RouteMatrix;

use App\Http\Middleware\EnsureParentSession;
use App\Http\Middleware\EnsureTransitionAccess;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Testmatrix über alle Bereiche (#1047): Jede Route steht in genau einem Bereich. Eine neue Route lässt diesen Test scheitern, bis jemand
 * sie in der passenden Klasse dieses Ordners einträgt, mit Konten oder als öffentlich mit Grund. Nie aus der Routenliste erzeugen.
 */
class RouteMatrixTest extends TestCase
{
    /** Routen, die nur mit einer Einstellung beim Start entstehen; {@see RouteMatrixWithIdentTest} */
    protected const WITH_IDENT = false;

    /** @var list<string> Middleware, die eine Anmeldung verlangt */
    private const SIGN_IN = ['auth', EnsureTransitionAccess::class, EnsureParentSession::class];

    /** @var array<string, string> Route → «public», «guarded» oder «exception» */
    private array $kinds = [];

    /** @var list<string> */
    private array $twice = [];

    protected function setUp(): void
    {
        parent::setUp();
        $files = (array) glob(__DIR__.'/*Test.php');
        foreach ($files as $file) {
            $class = __NAMESPACE__.'\\'.basename((string) $file, '.php');
            if (! is_subclass_of($class, RouteMatrixCase::class)) {
                continue;
            }
            $area = new $class($class);
            foreach ($area->matrix()->entries() as $route => $entry) {
                $this->add($route, $entry->public ? 'public' : 'guarded');
            }
            foreach (array_keys($area->exceptions()) as $route) {
                $this->add($route, 'exception');
            }
        }
        foreach (static::WITH_IDENT ? IdentRoutesTest::withIdent()->entries() : [] as $route => $entry) {
            $this->add($route, 'public');
        }
    }

    private function add(string $route, string $kind): void
    {
        if (isset($this->kinds[$route])) {
            $this->twice[] = $route;
        }
        $this->kinds[$route] = $kind;
    }

    public function test_jede_route_steht_in_genau_einem_bereich(): void
    {
        $routes = array_keys($this->routes());
        $this->assertSame([], array_values(array_diff($routes, array_keys($this->kinds))), 'Routen ohne Eintrag: in der passenden Klasse in tests/Feature/RouteMatrix ergänzen.');
        $this->assertSame([], array_values(array_diff(array_keys($this->kinds), $routes)), 'Einträge ohne Route: entfernen.');
        $this->assertSame([], $this->twice, 'Routen in zwei Bereichen.');
    }

    /** «Öffentlich» heisst ohne Anmeldung: Verlangt die Route eine, gehören Konten in den Eintrag. */
    public function test_oeffentliche_routen_verlangen_keine_anmeldung(): void
    {
        $wrong = [];
        foreach ($this->routes() as $key => $route) {
            if (($this->kinds[$key] ?? null) === 'public' && array_intersect($route->gatherMiddleware(), self::SIGN_IN) !== []) {
                $wrong[] = $key;
            }
        }
        $this->assertSame([], $wrong);
    }

    /** @return array<string, Route> «METHODE /pfad» → Route, wie im Core */
    private function routes(): array
    {
        $routes = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[$method.' '.$route->getDomain().'/'.ltrim($route->uri(), '/')] = $route;
            }
        }

        return $routes;
    }
}
