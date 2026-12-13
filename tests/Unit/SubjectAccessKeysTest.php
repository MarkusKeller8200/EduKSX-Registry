<?php

namespace Tests\Unit;

use App\Data\Purposes;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Access\Abilities;
use ReflectionClass;
use Tests\TestCase;

/**
 * Auskunft (#23): Jeder verwendete Schlüssel aus App\Data\Purposes und jedes verwendete Recht existiert, sonst bricht
 * die Auskunft erst beim Erstellen ab bzw. eine Kategorie fehlt still.
 */
final class SubjectAccessKeysTest extends TestCase
{
    public function test_jeder_purposes_schluessel_und_jedes_recht_existiert(): void
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(SubjectAccessReport::class))->getFileName());
        preg_match_all("/->category\\(\\s*'([a-z_]+)',\\s*'[^']*',\\s*'([a-z_]+)',\\s*(?:'([a-z_.]+)'|null)/", $source, $matches, PREG_SET_ORDER);
        $this->assertGreaterThan(20, count($matches), 'Kategorien im Quelltext nicht gefunden');

        $purposes = Purposes::all();
        $abilities = Abilities::all();
        foreach ($matches as $match) {
            $this->assertArrayHasKey($match[2], $purposes, 'Purposes-Schlüssel der Kategorie '.$match[1]);
            if (($match[3] ?? '') !== '') {
                $this->assertArrayHasKey($match[3], $abilities, 'Recht der Kategorie '.$match[1]);
            }
        }

        preg_match_all("/(?:can|allows)\\('([a-z_]+\\.[a-z_]+)'\\)/", $source, $direct);
        $rights = (new ReflectionClass(SubjectAccessReport::class))->getConstant('RIGHTS');
        $this->assertIsArray($rights);
        // Auskunft aus der Schullaufbahn (#267)
        $learnerRights = (new ReflectionClass(SubjectAccessReport::class))->getConstant('LEARNER_RIGHTS');
        $this->assertIsArray($learnerRights);
        foreach ([...$direct[1], ...array_values($rights), ...array_values($learnerRights)] as $ability) {
            $this->assertArrayHasKey($ability, $abilities, 'Recht '.$ability);
        }
        $this->assertArrayHasKey('subject_access.export', $abilities);
    }
}
