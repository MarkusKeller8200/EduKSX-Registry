<?php

namespace App\Console\Commands;

use App\Casts\SpecialDetailsEncrypted;
use App\Casts\SpecialNeedsEncrypted;
use App\Models\OnsiteSignature;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;

/**
 * Schlüsselwechsel, Schritt 4 aus DEPLOY.md «Schlüssel wechseln» (#340): schreibt jeden verschlüsselten Wert, der
 * noch an einem Vorgänger-Schlüssel hängt, mit dem aktuellen Schlüssel zurück. Danach lassen sich die Vorgänger
 * entfernen.
 *
 * Gearbeitet wird auf den gespeicherten Werten (entschlüsseln, verschlüsseln, zurückschreiben) und direkt auf den
 * Tabellen: über alle Schulen, auch für gelöscht markierte Zeilen, ohne Historie, ohne Zeitstempel und ohne
 * Ereignisse, denn der Inhalt ändert sich nicht. Der Lauf steht mit Anzahlen im Sicherheitsprotokoll. Ausgegeben werden nur Tabellen, Felder und Anzahlen, nie Inhalte.
 * Der Befehl darf beliebig oft laufen; was schon am aktuellen Schlüssel hängt, bleibt unberührt.
 */
class RotateKeysCommand extends Command
{
    /** Zeilen je Abruf; klein, weil Scans und signierte PDF mehrere Megabyte gross sind */
    private const CHUNK = 50;

    /**
     * Verschlüsselte Spalten ausserhalb der Casts: Spalte => Schlüssel. «key_ref» und «document» stehen für Tabellen,
     * in denen die Zeile selbst sagt, welcher Schlüssel gilt. Der Test KeyRotationCommandTest hält die Liste vollständig.
     *
     * @var array<string, array<string, string>>
     */
    public const DIRECT = [
        'signed_documents' => ['content' => 'key_ref'],
        'paper_scans' => ['content' => 'key_ref'],
        'signed_originals' => ['content' => 'key_ref'],
        'onsite_signatures' => ['image' => 'document', 'typed_name' => 'document'],
    ];

    protected $signature = 'registry:schluessel-wechseln {--probelauf : nur zählen, nichts schreiben}';

    protected $description = 'Verschlüsselte Werte mit dem aktuellen Schlüssel neu schreiben (nach einem Schlüsselwechsel)';

    /** @var array<string, array{0: Encrypter, 1: Encrypter}> je Schlüssel: mit Vorgängern, nur aktuell */
    private array $encrypters = [];

    public function handle(): int
    {
        $dry = (bool) $this->option('probelauf');
        // Auflage 1271: Vorgänger gesetzt, Prüfwert-Schlüssel leer = die Codes hängen schon am neuen Schlüssel
        $missing = self::missingHashKeys();
        if ($missing !== []) {
            $this->error('Vorgänger-Schlüssel gesetzt, aber '.implode(' und ', $missing).' leer: Einmalcodes, Elterncodes und '
                .'Dokumentcodes auf Papier gelten nicht mehr. Zuerst Schritt 2 aus DEPLOY.md «Schlüssel wechseln» nachholen '
                .'(bisherigen Schlüssel als Prüfwert-Schlüssel setzen), dann neu starten.');

            return self::FAILURE;
        }
        // Die Instanz des Befehls lebt über mehrere Aufrufe: Schlüssel bei jedem Lauf neu lesen
        $this->encrypters = [];
        $rows = [];
        $unreadable = 0;
        foreach (self::fields() as $table => $spec) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($this->rewrite($table, $spec['key'], $spec['columns'], $dry) as $column => [$values, $stale, $failed]) {
                $rows[] = [$table, $column, $values, $stale, $failed];
                $unreadable += $failed;
            }
        }
        $settings = (string) config('eduksx.settings.table', 'settings');
        if (Schema::hasTable($settings)) {
            [$values, $stale, $failed] = $this->rewriteSettings($settings, $dry);
            $rows[] = [$settings, 'value (geheime Einstellungen)', $values, $stale, $failed];
            $unreadable += $failed;
        }

        $this->table(['Tabelle', 'Feld', 'Werte', $dry ? 'neu zu schreiben' : 'neu geschrieben', 'nicht lesbar'], $rows);
        $total = array_sum(array_column($rows, 3));
        if (! $dry) {
            // Über alle Schulen, daher ohne Mandant; nur Anzahlen, keine Inhalte. Auch ein Lauf mit nicht lesbaren Werten
            // steht im Protokoll, denn er hat die lesbaren schon neu geschrieben (Auflage 1270).
            SecurityLog::record('keys.rewritten', null, [
                'rewritten' => $total,
                'columns' => count($rows),
                'unreadable' => $unreadable,
                'complete' => $unreadable === 0,
            ]);
        }
        if ($unreadable > 0) {
            $this->error("{$unreadable} Werte sind mit keinem der gesetzten Schlüssel lesbar. Vorgänger-Schlüssel prüfen; sie bleiben, bis das geklärt ist.");

            return self::FAILURE;
        }
        $this->info($dry
            ? "Probelauf: {$total} Werte hängen noch an einem Vorgänger-Schlüssel. Nichts geschrieben."
            : "{$total} Werte neu geschrieben. Zur Kontrolle nochmals mit --probelauf aufrufen (erwartet: 0), dann die Vorgänger entfernen.");

        return self::SUCCESS;
    }

    /**
     * Prüfwert-Schlüssel, die fehlen, obwohl ein Vorgänger der zugehörigen Verschlüsselung gesetzt ist (Auflage 1271):
     * Dann rechnet HashKey schon mit dem neuen Schlüssel, und alle Codes sind entwertet. Nur Namen, nie Werte.
     *
     * @return list<string>
     */
    public static function missingHashKeys(): array
    {
        $missing = [];
        if (array_filter((array) config('app.previous_keys', [])) !== [] && trim((string) config('registry.hash_key', '')) === '') {
            $missing[] = 'REGISTRY_HASH_KEY';
        }
        if ((array) config('registry.special_needs_previous_keys', []) !== [] && trim((string) config('registry.special_needs_hash_key', '')) === '') {
            $missing[] = 'REGISTRY_SPECIAL_NEEDS_HASH_KEY';
        }

        return $missing;
    }

    /**
     * Alle verschlüsselten Spalten: aus den Casts der Modelle (auch MailConnection aus eduksx/core) und aus DIRECT.
     *
     * @return array<string, array{key: string, columns: array<string, string>}>
     */
    public static function fields(): array
    {
        $classes = [MailConnection::class];
        foreach (Finder::create()->files()->in(app_path('Models'))->depth(0)->name('*.php') as $file) {
            $classes[] = 'App\\Models\\'.$file->getBasename('.php');
        }
        $fields = [];
        foreach ($classes as $class) {
            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $model = new $class;
            $columns = self::DIRECT[$model->getTable()] ?? [];
            foreach ($model->getCasts() as $column => $cast) {
                $name = explode(':', $cast)[0];
                $key = match (true) {
                    $name === 'encrypted' => 'app',
                    $name === SpecialNeedsEncrypted::class => 'special_needs',
                    $name === SpecialDetailsEncrypted::class => 'special_details',
                    default => null,
                };
                if ($key !== null) {
                    $columns[$column] = $key;
                }
            }
            if ($columns !== []) {
                ksort($columns);
                $fields[$model->getTable()] = ['key' => $model->getKeyName(), 'columns' => $columns];
            }
        }
        ksort($fields);

        return $fields;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, array{0: int, 1: int, 2: int}> je Spalte: Werte, veraltet, nicht lesbar
     */
    private function rewrite(string $table, string $key, array $columns, bool $dry): array
    {
        $values = $stale = $failed = array_fill_keys(array_keys($columns), 0);
        $extra = array_values(array_intersect(['key_ref', 'document'], array_values($columns)));
        $select = array_values(array_unique([$key, ...array_keys($columns), ...$extra]));
        foreach (DB::table($table)->select($select)->orderBy($key)->lazyById(self::CHUNK, $key) as $row) {
            foreach ($columns as $column => $ref) {
                $stored = $row->{$column};
                if (! is_string($stored) || $stored === '') {
                    continue;
                }
                $values[$column]++;
                $fresh = $this->reencrypt($stored, $this->keyFor($ref, $row));
                if ($fresh === false) {
                    $failed[$column]++;
                } elseif ($fresh !== null) {
                    // Nur schreiben, wenn der Wert seit dem Lesen unverändert ist: eine gleichzeitige Eingabe gewinnt
                    // und hängt ohnehin schon am aktuellen Schlüssel
                    if ($dry || DB::table($table)->where($key, $row->{$key})->where($column, $stored)->update([$column => $fresh]) === 1) {
                        $stale[$column]++;
                    }
                }
            }
        }

        $counts = [];
        foreach (array_keys($columns) as $column) {
            $counts[$column] = [$values[$column], $stale[$column], $failed[$column]];
        }

        return $counts;
    }

    /**
     * Geheime Einstellungen aus eduksx/core: JSON-Zeichenfolge mit einem verschlüsselten Wert. Erkannt am Aufbau des
     * Werts; alles andere in der Tabelle bleibt unberührt.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function rewriteSettings(string $table, bool $dry): array
    {
        $counts = [0, 0, 0];
        foreach (DB::table($table)->select(['key', 'value'])->orderBy('key')->lazyById(self::CHUNK, 'key') as $row) {
            $stored = is_string($row->value) ? json_decode($row->value, true) : null;
            if (! is_string($stored) || ! self::looksEncrypted($stored)) {
                continue;
            }
            $counts[0]++;
            $fresh = $this->reencrypt($stored, 'app');
            if ($fresh === false) {
                $counts[2]++;
            } elseif ($fresh !== null) {
                if ($dry || DB::table($table)->where('key', $row->key)->where('value', $row->value)->update(['value' => json_encode($fresh)]) === 1) {
                    $counts[1]++;
                }
            }
        }

        return $counts;
    }

    /** Neuer Wert; null, wenn der Wert schon am aktuellen Schlüssel hängt; false, wenn er nicht lesbar ist. */
    private function reencrypt(#[\SensitiveParameter] string $stored, string $ref): string|false|null
    {
        [$withPrevious, $current] = $this->encrypter($ref);
        try {
            $current->decryptString($stored);

            return null;
        } catch (DecryptException) {
        }
        try {
            return $current->encryptString($withPrevious->decryptString($stored));
        } catch (DecryptException) {
            return false;
        }
    }

    private function keyFor(string $ref, \stdClass $row): string
    {
        return match ($ref) {
            'key_ref' => $row->key_ref === 'special_needs' ? 'special_needs' : 'app',
            'document' => $row->document === OnsiteSignature::SPECIAL_NEEDS_DOCUMENT ? 'special_needs' : 'app',
            default => $ref,
        };
    }

    /** @return array{0: Encrypter, 1: Encrypter} */
    private function encrypter(string $ref): array
    {
        return $this->encrypters[$ref] ??= (function () use ($ref): array {
            /** @var Encrypter $with */
            $with = match ($ref) {
                'special_needs' => SpecialNeedsEncrypted::encrypter(),
                'special_details' => SpecialDetailsEncrypted::encrypter(),
                default => app('encrypter'),
            };
            $cipher = $ref === 'app' ? (string) config('app.cipher', 'AES-256-CBC') : 'AES-256-CBC';

            return [$with, new Encrypter($with->getKey(), $cipher)];
        })();
    }

    private static function looksEncrypted(string $value): bool
    {
        $payload = json_decode((string) base64_decode($value, true), true);

        return is_array($payload) && isset($payload['iv'], $payload['value'], $payload['mac']);
    }
}
