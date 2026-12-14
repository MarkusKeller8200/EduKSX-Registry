<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gespeicherter Einladungstext Primar (#157) mit dem bisherigen Schluss «Freundliche Grüsse / {schule}» endet neu mit
 * {signatur} (#315); sonst hängt Registry die Signatur zusätzlich an (doppelter Schluss). Nur Daten, keine Struktur.
 */
return new class extends Migration
{
    private const KEY = 'invitation.primary_text';

    public function up(): void
    {
        $this->swap("Freundliche Grüsse\n{schule}", "Freundliche Grüsse\n{signatur}");
    }

    public function down(): void
    {
        $this->swap("Freundliche Grüsse\n{signatur}", "Freundliche Grüsse\n{schule}");
    }

    private function swap(string $from, string $to): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $row = DB::table('settings')->where('key', self::KEY)->first();
        $text = $row === null ? null : json_decode((string) $row->value, true);
        if (! is_string($text) || ! str_ends_with(rtrim(str_replace(["\r\n", "\r"], "\n", $text)), $from)) {
            return;
        }
        $text = rtrim(str_replace(["\r\n", "\r"], "\n", $text));
        DB::table('settings')->where('key', self::KEY)->update([
            'value' => json_encode(substr($text, 0, -strlen($from)).$to),
            'updated_at' => now(),
        ]);
    }
};
