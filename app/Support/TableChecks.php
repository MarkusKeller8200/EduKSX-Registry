<?php

namespace App\Support;

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * {@see StrictSchema::replaceChecks} für Migrationen, die wiederholt hin und zurück laufen: Auf SQLite kann eine Regel nach dem Rückweg
 * und erneutem Hinweg mehrfach unter demselben Namen stehen, der Core ersetzt je Aufruf nur die erste. Hier gilt am Ende überall die neue.
 */
final class TableChecks
{
    /** @param array<string, string> $checks */
    public static function replace(string $table, array $checks): void
    {
        $times = 1;
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $create = (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
            foreach (array_keys($checks) as $name) {
                $times = max($times, substr_count($create, $name));
            }
        }
        for ($i = 0; $i < $times; $i++) {
            StrictSchema::replaceChecks($table, $checks);
        }
    }
}
