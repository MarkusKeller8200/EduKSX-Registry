<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Zuteilungsentscheid 2 als eigenes Dokument der digitalen Unterschrift (#124, M6, Entscheid 08.12.2026 14:32): Ohne
| Formular der Sekundarschule gehen bei Nichteinigung ZE1 («form») und ZE2 («ze2») als zwei Deepsign-Aufträge. Erweitert
| nur die erlaubten Werte von document_kind in signature_requests und escola_transfers um «ze2»; keine neuen Spalten,
| keine Personendaten. signature_requests_second_stage_check: includes_second_stage bei «form» (Formular der
| Sekundarschule mit ZE2) oder «ze2», und «ze2» immer mit includes_second_stage.
|
| PostgreSQL: CHECK löschen und neu anlegen. SQLite (Tests, lokal): Ausdruck im gespeicherten Schema ersetzen
| (writable_schema) und Schemaversion erhöhen, wie 2026_12_09_030300_add_second_talk_notice_to_email_dispatches – kein
| Neuaufbau, weil signature_signees, signed_documents und escola_transfers per Fremdschlüssel auf signature_requests
| verweisen. Findet die Migration einen Ausdruck nicht genau einmal, bricht sie ab. down() bricht ab, solange Aufträge
| oder Übertragungen der Art «ze2» bestehen.
*/
return new class extends Migration
{
    /** @return array<string, array{0: string, 1: string, 2: string}> Name → [Tabelle, vorher, nachher] */
    private function checks(): array
    {
        return [
            'signature_requests_kind_check' => [
                'signature_requests',
                '"document_kind" in (\'form\', \'special_needs\')',
                '"document_kind" in (\'form\', \'ze2\', \'special_needs\')',
            ],
            'signature_requests_second_stage_check' => [
                'signature_requests',
                'not "includes_second_stage" or "document_kind" = \'form\'',
                '(not "includes_second_stage" or "document_kind" in (\'form\', \'ze2\')) and ("document_kind" <> \'ze2\' or "includes_second_stage")',
            ],
            'escola_transfers_kind_check' => [
                'escola_transfers',
                '"document_kind" in (\'form\', \'special_needs\')',
                '"document_kind" in (\'form\', \'ze2\', \'special_needs\')',
            ],
        ];
    }

    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        foreach (['signature_requests', 'escola_transfers'] as $table) {
            if (DB::table($table)->where('document_kind', 'ze2')->exists()) {
                throw new RuntimeException('Es bestehen Einträge der Art «ze2» in '.$table.'; Rückgängig machen würde sie ungültig machen – abgebrochen.');
            }
        }
        $this->apply(true);
    }

    private function apply(bool $reverse): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            foreach ($this->checks() as $name => [$table, $before, $after]) {
                DB::statement(sprintf('alter table "%s" drop constraint "%s"', $table, $name));
                DB::statement(sprintf('alter table "%s" add constraint "%s" check (%s)', $table, $name, $reverse ? $before : $after));
            }

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            foreach ($this->checks() as $name => [$table, $before, $after]) {
                $from = sprintf('constraint "%s" check (%s)', $name, $reverse ? $after : $before);
                $to = sprintf('constraint "%s" check (%s)', $name, $reverse ? $before : $after);
                $sql = (string) DB::scalar('select sql from sqlite_master where type = \'table\' and name = ?', [$table]);
                if (substr_count($sql, $from) !== 1) {
                    throw new RuntimeException('CHECK '.$name.' nicht genau einmal gefunden.');
                }
                DB::update('update sqlite_master set sql = ? where type = \'table\' and name = ?', [str_replace($from, $to, $sql), $table]);
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern der CHECK-Regeln für «ze2» nicht in Ordnung.');
        }
    }
};
