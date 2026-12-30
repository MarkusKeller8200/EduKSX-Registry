<?php

namespace Tests\Feature;

use App\Support\RegistrySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Nichts in der Anwendung weist fest auf eine bestimmte Sekundarschule hin (#612); jede Schule trägt ihre Angaben ein. */
final class NeutralSchoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_vorgaben_der_schule_sind_erfunden(): void
    {
        $this->assertSame('Schulverwaltung Sekundarschule Musterhausen, Musterweg 1, 8888 Musterhausen', RegistrySettings::contact());
        $this->assertSame('', RegistrySettings::school()['phone']);
        $this->assertSame('', RegistrySettings::school()['email']);
        $this->assertSame('', RegistrySettings::school()['website']);
    }

    public function test_code_nennt_keine_bestimmte_schule(): void
    {
        $found = [];
        foreach (['app', 'config', 'database', 'docker', 'openapi', 'resources', 'routes'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                // amtliche Liste aller Gemeinden der Schweiz für den Heimatort (#874), kein Hinweis auf eine Schule
                // und des Kantons Zürich zum Auswählen (#967)
                if (in_array($file->getRelativePathname(), ['js/data/municipalities.json', 'lists/gemeinden.csv'], true)) {
                    continue;
                }
                if (! in_array($file->getExtension(), ['php', 'ts', 'tsx', 'css', 'json', 'txt', 'csv', 'md', 'html', 'yaml', 'example', 'conf', 'sh'], true)) {
                    continue;
                }
                if (preg_match('/b(ü|ue)lach|mettmenriet|hinterbirch/iu', $file->getRelativePathname().$file->getContents()) === 1) {
                    $found[] = $directory.'/'.$file->getRelativePathname();
                }
            }
        }

        $this->assertSame([], $found);
    }
}
