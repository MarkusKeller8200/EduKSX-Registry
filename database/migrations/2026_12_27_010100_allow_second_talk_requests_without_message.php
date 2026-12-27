<?php

use App\Support\SqliteSchemaEdit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Automatische Anfrage bei Uneinigkeit im ZE1 (#703, Auflage 1915): Die Nachricht ist freiwillig, `message` wird nullable.
| Rückwärtskompatibel, keine Daten geändert; down() bricht ab, solange Anfragen ohne Nachricht bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        $this->nullable(true);
    }

    public function down(): void
    {
        if (DB::table('second_talk_requests')->whereNull('message')->exists()) {
            throw new RuntimeException('Es bestehen Anfragen ohne Nachricht. Rückgängig machen ginge nur mit Löschen – abgebrochen.');
        }
        $this->nullable(false);
    }

    private function nullable(bool $nullable): void
    {
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            $db->statement('alter table "second_talk_requests" alter column "message" '.($nullable ? 'drop' : 'set').' not null');

            return;
        }
        [$from, $to] = ['"message" TEXT not null', '"message" TEXT'];
        SqliteSchemaEdit::edit('second_talk_requests', fn (string $sql): string => $nullable
            ? SqliteSchemaEdit::replaceOnce($sql, $from, $to)
            : SqliteSchemaEdit::replaceOnce($sql, $to, $from));
    }
};
