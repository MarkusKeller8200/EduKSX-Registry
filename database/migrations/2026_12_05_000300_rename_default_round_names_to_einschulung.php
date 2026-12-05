<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Begriff «Runde» heisst neu «Einschulung» (Entscheid Projektverantwortliche:r, 5.12.2026).
 * Nur vom System vergebene Standardnamen «Übertritt JJJJ/JJ» werden zu «Einschulung SJ JJ/JJ»; eigene Bezeichnungen bleiben.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename(fn (int $year): string => sprintf('Übertritt %d/%02d', $year, ($year + 1) % 100), fn (int $year): string => sprintf('Einschulung SJ %02d/%02d', $year % 100, ($year + 1) % 100));
    }

    public function down(): void
    {
        $this->rename(fn (int $year): string => sprintf('Einschulung SJ %02d/%02d', $year % 100, ($year + 1) % 100), fn (int $year): string => sprintf('Übertritt %d/%02d', $year, ($year + 1) % 100));
    }

    /**
     * @param  Closure(int): string  $from
     * @param  Closure(int): string  $to
     */
    private function rename(Closure $from, Closure $to): void
    {
        DB::table('transition_rounds')->select(['id', 'school_year_start', 'name'])->orderBy('id')->each(function (object $round) use ($from, $to): void {
            $year = (int) $round->school_year_start;
            if ($round->name === $from($year)) {
                DB::table('transition_rounds')->where('id', $round->id)->update(['name' => $to($year)]);
            }
        });
    }
};
