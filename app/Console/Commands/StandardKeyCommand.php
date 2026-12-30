<?php

namespace App\Console\Commands;

use App\Standards\SigningKey;
use Illuminate\Console\Command;

/** Schlüsselpaar für Eildateien (#969) auf dem eigenen Gerät erzeugen, nie in einer Instanz (docs/EILDATEI.md). */
final class StandardKeyCommand extends Command
{
    protected $signature = 'registry:standard-schluessel {bezeichnung : z. B. 2027-1} {datei : wohin die verschlüsselte Schlüsseldatei kommt}';

    protected $description = 'Schlüsselpaar für Eildateien erzeugen (nur EduKSX, auf dem eigenen Gerät)';

    public function handle(): int
    {
        [$id, $file] = [(string) $this->argument('bezeichnung'), (string) $this->argument('datei')];
        if (! SigningKey::valid($id)) {
            $this->error('Bezeichnung: 3 bis 40 Zeichen, nur Kleinbuchstaben, Ziffern und Bindestrich.');

            return self::FAILURE;
        }
        if (file_exists($file)) {
            $this->error('Die Datei gibt es schon. Ein bestehender Schlüssel wird nie überschrieben.');

            return self::FAILURE;
        }
        $password = (string) $this->secret('Passwort für die Schlüsseldatei (mindestens '.SigningKey::MIN_PASSWORD.' Zeichen)');
        if (mb_strlen($password) < SigningKey::MIN_PASSWORD) {
            $this->error('Das Passwort ist zu kurz.');

            return self::FAILURE;
        }
        if (! hash_equals($password, (string) $this->secret('Passwort wiederholen'))) {
            $this->error('Die Passwörter stimmen nicht überein.');

            return self::FAILURE;
        }
        ['file' => $content, 'public' => $public] = SigningKey::create($id, $password);
        $before = umask(0077);
        $written = @file_put_contents($file, $content);
        umask($before);
        if ($written !== strlen($content)) {
            $this->error('Die Datei liess sich nicht schreiben.');

            return self::FAILURE;
        }
        $this->info('Schlüsseldatei erstellt. Bewahren Sie Datei und Passwort getrennt auf.');
        $this->line('Öffentlicher Schlüssel für resources/standard-keys.json:');
        $this->line("\"{$id}\": \"{$public}\"");

        return self::SUCCESS;
    }
}
