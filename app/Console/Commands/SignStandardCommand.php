<?php

namespace App\Console\Commands;

use App\Standards\PackageFile;
use App\Standards\SigningKey;
use App\Standards\StandardPackages;
use App\Standards\StandardVersion;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Eildatei signieren (#969), auf dem eigenen Gerät mit dem Image der neuen Fassung (docs/EILDATEI.md). Der Inhalt kommt immer aus dem
 * mitgelieferten Standard, also aus geprüftem Code; freien Text nimmt der Befehl nicht an.
 */
final class SignStandardCommand extends Command
{
    protected $signature = 'registry:standard-signieren {datei : wohin die Eildatei kommt} {--schluessel= : Schlüsseldatei} {--eintrag=* : ID, z. B. mail:eltern-zugang:standard oder form:ze1}';

    protected $description = 'Eildatei mit Einträgen des mitgelieferten Standards signieren (nur EduKSX, auf dem eigenen Gerät)';

    public function handle(StandardPackages $packages): int
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique((array) $this->option('eintrag')));
        $keyFile = (string) $this->option('schluessel');
        try {
            if ($ids === []) {
                throw new InvalidArgumentException('Mindestens einen Eintrag angeben (--eintrag=…).');
            }
            if (! is_file($keyFile)) {
                throw new InvalidArgumentException('Schlüsseldatei angeben (--schluessel=…).');
            }
            if (! hash_equals(StandardVersion::checksum(), StandardVersion::computed())) {
                throw new InvalidArgumentException('Der Standard hat sich geändert, die Fassung aber nicht. Zuerst registry:standard-fassung ausführen.');
            }
            $items = $packages->shippedItems($ids);
            $version = StandardVersion::current();
            $this->line('Fassung '.StandardVersion::label($version).' mit '.count($items).' Einträgen:');
            foreach ($items as $id => $item) {
                // die Person gibt den Inhalt frei, nicht nur die Namen
                $this->newLine();
                $this->info($id);
                foreach ($item['values'] ?? ['Ausgabe' => $item['edition'], 'PDF (SHA-256)' => hash('sha256', (string) base64_decode($item['background'], true))] as $key => $value) {
                    $this->line("{$key}:");
                    $this->line(is_bool($value) ? ($value ? 'Ein' : 'Aus') : OutputFormatter::escape((string) $value));
                }
            }
            $this->newLine();
            $this->line('Die Eildatei ersetzt eine frühere ganz: Einträge, die nur dort standen, gehören auch hinein.');
            if (! $this->confirm('Diese Eildatei signieren?')) {
                return self::FAILURE;
            }
            ['id' => $key, 'secret' => $secret] = SigningKey::open((string) file_get_contents($keyFile), (string) $this->secret('Passwort der Schlüsseldatei'));
            $content = PackageFile::encode($items, $version, $key, $secret);
            // nur mit dem hinterlegten öffentlichen Schlüssel nützt die Datei etwas
            PackageFile::decode($content);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (@file_put_contents((string) $this->argument('datei'), $content) !== strlen($content)) {
            $this->error('Die Datei liess sich nicht schreiben.');

            return self::FAILURE;
        }
        $this->info('Eildatei erstellt. Prüfsumme (SHA-256): '.hash('sha256', $content));

        return self::SUCCESS;
    }
}
