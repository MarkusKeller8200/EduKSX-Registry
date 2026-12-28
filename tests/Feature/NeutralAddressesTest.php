<?php

namespace Tests\Feature;

use App\Transition\Form\DocumentPath;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Adressen mit der ID eines Kindes nennen keinen Zuteilungsentscheid 2 (#716, Auflage 1914). */
final class NeutralAddressesTest extends TestCase
{
    public function test_keine_adresse_eines_kindes_nennt_den_ze2(): void
    {
        $checked = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_contains($route->uri(), '{student}')) {
                continue;
            }
            $checked++;
            $this->assertDoesNotMatchRegularExpression('/ze-?2|zweit(es|gespraech)|zuteilungsentscheid/i', $route->uri());
            foreach ($route->wheres as $pattern) {
                $this->assertDoesNotMatchRegularExpression('/ze-?2|zuteilungsentscheid/i', $pattern, $route->uri());
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_pfadteile_der_entscheide(): void
    {
        foreach (['a' => 'ze1', 'b' => 'ze2', 'formular' => 'formular'] as $path => $document) {
            $this->assertSame($document, DocumentPath::document($path));
            $this->assertSame($path, DocumentPath::of($document));
        }
        $this->assertSame([1, 2], array_map(DocumentPath::stage(...), DocumentPath::DECISIONS));
        $this->assertStringContainsString("{ ze1: 'a', ze2: 'b' }", (string) file_get_contents(resource_path('js/lib/document-path.ts')));
    }
}
