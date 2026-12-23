<?php

namespace Tests\Unit;

use App\Transition\SubjectAccess\SubjectAccessReport;
use App\Transition\SubjectAccess\SubjectAccessTexts;
use EduKSX\Core\Access\Abilities;
use ReflectionClass;
use Tests\TestCase;

/**
 * Auskunft (#23): Jede Kategorie hat ihren Text (SubjectAccessTexts) und jedes verwendete Recht existiert, sonst bricht
 * die Auskunft erst beim Erstellen ab bzw. eine Kategorie fehlt still.
 */
final class SubjectAccessKeysTest extends TestCase
{
    public function test_jeder_text_und_jedes_recht_existiert(): void
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(SubjectAccessReport::class))->getFileName());
        preg_match_all("/->category\\(\\s*'([a-z_]+)',\\s*'[^']*',\\s*(?:'([a-z_.]+)'|null)/", $source, $matches, PREG_SET_ORDER);
        $this->assertGreaterThan(20, count($matches), 'Kategorien im Quelltext nicht gefunden');

        $abilities = Abilities::all();
        foreach ($matches as $match) {
            if (($match[2] ?? '') !== '') {
                $this->assertArrayHasKey($match[2], $abilities, 'Recht der Kategorie '.$match[1]);
            }
        }

        // Zweck, Rechtsgrundlage und Löschfrist: für jede Kategorie ein Text und kein übriger (#497)
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_column($matches, 1))), SubjectAccessTexts::keys());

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
