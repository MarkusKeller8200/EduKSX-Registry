<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Formulare V8 (#825, U114, Auflage 2198):
|
| - transition_rounds.form_version: Fassung der Formulare je Einschulung, 1 = bisher, 8 = V8. Neue Einschulungen erhalten 8 (Modell).
|   Bestehende wechseln nur, wenn noch kein Blatt unterwegs sein kann und keine Bemerkungen oder Angaben der Rückseite erfasst sind;
|   alle anderen behalten ihre Blätter, damit gedruckte Codes und Unterschriften gültig bleiben.
| - transition_forms.has_attachments: «Weitere Beilagen vorhanden» auf dem Zuteilungsentscheid 1.
| - document_codes.document: neu auch «personaldaten».
|
| Additiv; ein früherer Stand der Anwendung arbeitet weiter.
*/
return new class extends Migration
{
    private const OLD = '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\')';

    private const NEW = '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\', \'personaldaten\')';

    public function __construct()
    {
        // SQLite: Fremdschlüssel lassen sich nur ausserhalb einer Transaktion abschalten
        $this->withinTransaction = DB::connection()->getDriverName() !== 'sqlite';
    }

    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->smallInteger('form_version')->default(1);
        }, ['form_version' => ['transition_rounds_form_version_check', '"form_version" in (1, 8)']]);
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->boolean('has_attachments')->default(false);
        });
        $this->documents(self::OLD, self::NEW);

        $used = DB::table('transition_students as s')->where(function (Builder $q): void {
            foreach (['document_codes', 'signature_requests', 'onsite_signatures', 'paper_scans', 'transition_measures'] as $table) {
                $q->orWhereExists(fn (Builder $e) => $e->selectRaw('1')->from($table)->whereColumn($table.'.transition_student_id', 's.id'));
            }
            $q->orWhereExists(fn (Builder $e) => $e->selectRaw('1')->from('transition_forms as f')->whereColumn('f.transition_student_id', 's.id')
                ->where(fn (Builder $f) => $f->whereNotNull('f.submitted_at')->orWhereNotNull('f.remarks')->orWhere('f.special_needs_required', true)
                    ->orWhereNotNull('f.form_paper_confirmed_at')->orWhereNotNull('f.paper_signature_confirmed_at')));
        })->distinct()->pluck('s.transition_round_id')->all();
        DB::table('transition_rounds')->whereNotIn('id', $used)->whereNull('closed_at')->update(['form_version' => 8]);
    }

    public function down(): void
    {
        if (DB::table('document_codes')->where('document', 'personaldaten')->exists() || DB::table('document_codes as c')
            ->join('transition_students as s', 's.id', '=', 'c.transition_student_id')->join('transition_rounds as r', 'r.id', '=', 's.transition_round_id')
            ->where('r.form_version', 8)->exists()) {
            throw new RuntimeException('Es sind schon Formulare V8 gedruckt. Rückgängig machen würde sie ungültig machen – abgebrochen.');
        }
        $this->documents(self::NEW, self::OLD);
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn('has_attachments'));
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('alter table "transition_rounds" drop constraint if exists "transition_rounds_form_version_check"');
        }
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('form_version'));
    }

    /**
     * CHECK der Dokumentart ersetzen. StrictSchema::replaceChecks baut unter SQLite nur Tabellen neu auf, auf die nichts zeigt;
     * paper_scans verweist auf document_codes. Darum hier der Neuaufbau mit abgeschalteten Fremdschlüsseln (Ablauf nach sqlite.org).
     */
    private function documents(string $from, string $to): void
    {
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() !== 'sqlite') {
            StrictSchema::replaceChecks('document_codes', ['document_codes_document_check' => $to]);

            return;
        }
        $create = (string) $db->scalar("select sql from sqlite_master where type = 'table' and name = 'document_codes'");
        if (str_contains($create, $to)) {
            return;
        }
        if (! str_contains($create, $from)) {
            throw new RuntimeException('document_codes: Regel der Dokumentart nicht gefunden.');
        }
        $create = str_replace($from, $to, (string) preg_replace('/^create table\s+"?document_codes"?/i', 'create table "document_codes__neu"', $create));
        $indexes = $db->select("select sql from sqlite_master where type = 'index' and tbl_name = 'document_codes' and sql is not null");
        $columns = implode(', ', array_map(fn (string $c): string => "\"{$c}\"", Schema::getColumnListing('document_codes')));
        $foreignKeys = (bool) $db->scalar('pragma foreign_keys');
        $db->statement('pragma foreign_keys = off');
        try {
            // in einer Transaktion (Tests) bleiben sie an; das geht nur, solange nichts auf die Tabelle zeigt
            if ((bool) $db->scalar('pragma foreign_keys') && $db->table('paper_scans')->exists()) {
                throw new RuntimeException('document_codes: Fremdschlüssel lassen sich in einer Transaktion nicht abschalten.');
            }
            $db->transaction(function () use ($db, $create, $columns, $indexes): void {
                $db->statement($create);
                $db->statement("insert into \"document_codes__neu\" ({$columns}) select {$columns} from \"document_codes\"");
                $db->statement('drop table "document_codes"');
                $db->statement('alter table "document_codes__neu" rename to "document_codes"');
                foreach ($indexes as $index) {
                    $db->statement($index->sql);
                }
                if ($db->select('pragma foreign_key_check') !== []) {
                    throw new RuntimeException('document_codes: Verweise nach dem Neuaufbau verletzt.');
                }
            });
        } finally {
            if ($foreignKeys) {
                $db->statement('pragma foreign_keys = on');
            }
        }
    }
};
