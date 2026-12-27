<?php

namespace App\Retention\Categories;

use App\Documents\DocumentTemplates;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Texte der Dokumentvorlagen in der Historie der Einstellungen (#649, Auflage 1757): Einträge von vor #642 enthalten alten
 * und neuen Text. 30 Tage nach der Änderung bleibt nur «changed»; wer und wann bleibt stehen. Einstellungen gelten für die
 * ganze Installation, ihre Historie hat keine Organisation: Der Lauf jeder Schule leert dieselben Einträge, jeden einmal.
 * Gezählt: geleerte Einträge.
 */
final class TemplateHistoryCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'template_history';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $before = $asOf->subDays(RetentionDates::int('template_history_days', 30))->utc()->toDateTimeString();
        try {
            $entries = DB::table(DataChanges::table())->where('subject_type', 'settings')
                ->where('subject_id', 'like', DocumentTemplates::PREFIX.'%')->where('occurred_at', '<=', $before)
                ->select(['id', 'changes'])->lazyById(100);
            foreach ($entries as $entry) {
                $changes = json_decode((string) $entry->changes, true);
                if (! is_array($changes) || ($changes['value'] ?? 'changed') === 'changed') {
                    continue;
                }
                if ($apply) {
                    DB::table(DataChanges::table())->where('id', $entry->id)->update(['changes' => json_encode(['value' => 'changed'])]);
                }
                $count->deleted++;
            }
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }
}
