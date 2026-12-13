<?php

namespace App\Retention\Categories;

use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Nutzlast der Warteschlange (Tabelle jobs, Auflagen 172, 966): Aufträge, die seit 30 Tagen fällig sind und nicht
 * ausgeführt wurden (ohne Reservation bzw. Reservation älter als 30 Tage), samt Nutzlast löschen. Nie: laufende
 * Aufträge (Reservation jünger) und später fällige Aufträge (available_at in der Zukunft). Mit mehreren Schulen in
 * einer Datenbank nur Aufträge mit der eigenen Organisation im Payload (JobOrganization). Fehlgeschlagene Aufträge
 * (failed_jobs) bereinigt weiterhin queue:prune-failed (Auflage 907). Gezählt: Aufträge.
 */
final class QueueCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'queue';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $table = (string) config('queue.connections.database.table', 'jobs');
        if (! Schema::hasTable($table)) {
            return $count;
        }
        $before = $asOf->subDays(RetentionDates::int('queue_days', 30))->getTimestamp();
        $query = DB::table($table)->where('available_at', '<=', $before)
            ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<=', $before));
        if (Organization::multiTenant()) {
            $query->where('payload', 'like', '%"organization_id":"'.Organization::id().'"%');
        }
        try {
            $count->deleted = $apply ? $query->delete() : $query->count();
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }
}
