<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Wer eine Sitzung verwirft, nimmt `Federation::invalidate()` (#533, Auflage 1501): Sonst geht der Vermerk verloren, dass bei
 * EduKSX-Ident noch eine Sitzung offen sein kann, und die nächste Person gelangt ohne neue Anmeldung ins vorige Konto.
 */
final class SessionInvalidateTest extends TestCase
{
    public function test_sitzungen_enden_nur_ueber_den_core(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (['app', 'routes', 'bootstrap'] as $directory) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/bootstrap/cache/')) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match('/->\s*invalidate\s*\(|session\(\)\s*->\s*flush\s*\(|\$session\s*->\s*flush\s*\(|Session::(invalidate|flush)\s*\(/i', $code) === 1) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        $this->assertSame([], $found, 'Hier `Federation::invalidate($session)` verwenden.');
    }
}
