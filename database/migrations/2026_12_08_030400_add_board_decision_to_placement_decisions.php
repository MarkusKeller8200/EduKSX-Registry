<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Schulpflege der Sekundarstufe und Rekurs (#66, U29, U38, Plan P1/P2): Stufe 3 in placement_decisions mit
| - referred_on (überwiesen), notified_on (eröffnet), decided_on und division (bestehen; division verschlüsselt)
| - decision_reference: Geschäftsnummer, verschlüsselt (Datenschutz-Auflage 195, «ohne Namen»)
| - Rekurs an derselben Zeile: appeal_filed_on, appeal_decided_on, appeal_outcome (confirmed/changed) und
|   appeal_division (beide verschlüsselt, Auflage 196, Prüfung im Code), appeal_reference (verschlüsselt, Auflage 195)
| Ohne Anhörung, Begründung und Akten. Verschlüsselte Spalten haben keinen CHECK.
|
| CHECK im Klartext: stage in (1, 2, 3); Spalten der Stufe 3 nur bei stage = 3; Reihenfolge der Daten (SQLite über
| date(...), damit derselbe Tag unabhängig von der Schreibweise gleich ist).
| PostgreSQL: Constraints austauschen bzw. hinzufügen. SQLite kennt kein ALTER CONSTRAINT: die Tabelle wird aus ihrer
| eigenen Definition in sqlite_master neu aufgebaut (keine fest codierte CREATE-Anweisung: Spalten aus anderen
| Migrationen bleiben erhalten), STRICT und Indizes inklusive. Auf placement_decisions verweist kein Fremdschlüssel.
|
| down() bricht ab, sobald Zeilen der Stufe 3 bestehen (sonst gingen Entscheide der Schulpflege verloren).
*/
return new class extends Migration
{
    private const TABLE = 'placement_decisions';

    private const STAGE_OLD = 'check ("stage" in (1, 2))';

    private const STAGE_NEW = 'check ("stage" in (1, 2, 3))';

    /** neue Spalten der Stufe 3 */
    private const COLUMNS = [
        'referred_on', 'notified_on', 'decision_reference',
        'appeal_filed_on', 'appeal_decided_on', 'appeal_outcome', 'appeal_division', 'appeal_reference',
    ];

    /**
     * SQLite speichert Daten als Text, Eloquent (date-Cast) «Y-m-d H:i:s», der Query Builder oft «Y-m-d»: Vergleiche
     * dort über date(...), sonst wäre derselbe Tag je nach Schreibweise «früher». PostgreSQL vergleicht date-Spalten.
     *
     * @return array<string, string> Name → Ausdruck (nur Klartext-Spalten)
     */
    private function checks(): array
    {
        $onlyBoard = implode(' and ', array_map(fn (string $c): string => "\"{$c}\" is null", self::COLUMNS));
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        $d = fn (string $c): string => $sqlite ? "date(\"{$c}\")" : "\"{$c}\"";

        return [
            'placement_decisions_board_columns_check' => '"stage" = 3 or ('.$onlyBoard.')',
            'placement_decisions_board_decided_check' => '"stage" <> 3 or "referred_on" is null or "decided_on" is null or '.$d('decided_on').' >= '.$d('referred_on'),
            'placement_decisions_board_notified_check' => '"notified_on" is null or ("decided_on" is not null and '.$d('notified_on').' >= '.$d('decided_on').')',
            'placement_decisions_appeal_filed_check' => '"appeal_filed_on" is null or ("decided_on" is not null and '.$d('appeal_filed_on').' >= '.$d('decided_on').')',
            'placement_decisions_appeal_decided_check' => '"appeal_decided_on" is null or ("appeal_filed_on" is not null and '.$d('appeal_decided_on').' >= '.$d('appeal_filed_on').')',
        ];
    }

    public function up(): void
    {
        StrictSchema::addColumns(self::TABLE, function (Blueprint $t): void {
            $t->date('referred_on')->nullable();
            $t->date('notified_on')->nullable();
            $t->text('decision_reference')->nullable();
            $t->date('appeal_filed_on')->nullable();
            $t->date('appeal_decided_on')->nullable();
            $t->text('appeal_outcome')->nullable();
            $t->text('appeal_division')->nullable();
            $t->text('appeal_reference')->nullable();
        });

        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            $db->statement('alter table "placement_decisions" drop constraint "placement_decisions_stage_check"');
            $db->statement('alter table "placement_decisions" add constraint "placement_decisions_stage_check" '.self::STAGE_NEW);
            foreach ($this->checks() as $name => $expression) {
                $db->statement("alter table \"placement_decisions\" add constraint \"{$name}\" check ({$expression})");
            }

            return;
        }
        $this->rebuildSqlite($db, function (string $sql): string {
            $sql = $this->replaceOnce($sql, self::STAGE_OLD, self::STAGE_NEW);
            $extra = '';
            foreach ($this->checks() as $name => $expression) {
                $extra .= ", constraint \"{$name}\" check ({$expression})";
            }
            $end = (int) strrpos($sql, ')');

            return substr($sql, 0, $end).$extra.substr($sql, $end);
        });
    }

    public function down(): void
    {
        if (DB::table(self::TABLE)->where('stage', 3)->exists()) {
            throw new RuntimeException('Es bestehen Entscheide der Schulpflege (Stufe 3). Rückgängig machen würde sie löschen – abgebrochen.');
        }
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            foreach (array_keys($this->checks()) as $name) {
                $db->statement("alter table \"placement_decisions\" drop constraint if exists \"{$name}\"");
            }
            $db->statement('alter table "placement_decisions" drop constraint "placement_decisions_stage_check"');
            $db->statement('alter table "placement_decisions" add constraint "placement_decisions_stage_check" '.self::STAGE_OLD);
        } else {
            $this->rebuildSqlite($db, function (string $sql): string {
                $sql = $this->replaceOnce($sql, self::STAGE_NEW, self::STAGE_OLD);
                foreach ($this->checks() as $name => $expression) {
                    $sql = $this->replaceOnce($sql, ", constraint \"{$name}\" check ({$expression})", '');
                }

                return $sql;
            });
        }
        Schema::table(self::TABLE, function (Blueprint $t): void {
            $t->dropColumn(self::COLUMNS);
        });
    }

    /**
     * SQLite: Tabelle mit geänderter Definition neu aufbauen (umbenennen, neu anlegen, Daten kopieren, alte löschen,
     * Indizes wieder anlegen). Spaltenreihenfolge bleibt gleich, weil die Definition aus sqlite_master stammt.
     *
     * @param  Closure(string): string  $transform
     */
    private function rebuildSqlite(Connection $db, Closure $transform): void
    {
        $create = (string) $db->scalar("select sql from sqlite_master where type = 'table' and name = ?", [self::TABLE]);
        /** @var list<object{sql: string}> $indexes */
        $indexes = $db->select("select sql from sqlite_master where type = 'index' and tbl_name = ? and sql is not null", [self::TABLE]);
        $sql = $transform($create);
        $old = self::TABLE.'__alt';
        $db->statement('alter table "'.self::TABLE.'" rename to "'.$old.'"');
        $db->statement($sql);
        $db->statement('insert into "'.self::TABLE.'" select * from "'.$old.'"');
        $db->statement('drop table "'.$old.'"');
        foreach ($indexes as $index) {
            $db->statement($index->sql);
        }
    }

    private function replaceOnce(string $sql, string $search, string $replace): string
    {
        if (substr_count($sql, $search) !== 1) {
            throw new RuntimeException('Unerwartete Tabellendefinition von placement_decisions: «'.$search.'» nicht genau einmal gefunden.');
        }

        return str_replace($search, $replace, $sql);
    }
};
