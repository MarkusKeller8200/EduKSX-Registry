<?php

namespace App\Retention\Categories;

use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\Templates\MailTemplates;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Support\RegistrySettings;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Eigene Texte in der Historie (#649, #971, #983, Auflagen 1757, 2402, 2404): Einträge zu Dokumentvorlagen von vor #642, zu
 * Mailvorlagen, Einladung, Briefpapier und Mail-Signaturen von vor #971 sowie zu freien Texten der Schulangaben von vor #983
 * enthalten alten und neuen Text. 30 Tage nach der Änderung bleibt nur
 * «changed»; wer und wann bleibt stehen. Einstellungen gelten für die ganze Installation, ihre Historie hat keine Organisation: Der
 * Lauf jeder Schule leert dieselben Einträge, jeden einmal. Die Signatur einer Schulgemeinde gehört zur eigenen Organisation.
 * Gezählt: geleerte Einträge.
 */
final class TemplateHistoryCategory implements OrganizationRetentionCategory
{
    /** Einstellungen mit eigenem Text: Anfang des Schlüssels */
    private const SETTINGS = [DocumentTemplates::PREFIX, MailTemplates::PREFIX, MailTemplates::SIGNATURE_SECONDARY, RegistrySettings::INVITATION_SUBJECT, RegistrySettings::INVITATION_TEXT, Letterhead::SENDER, Letterhead::FOOTER, ...RegistrySettings::FREE_TEXTS];

    public function key(): string
    {
        return 'template_history';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $before = $asOf->subDays(RetentionDates::int('template_history_days', 30))->utc()->toDateTimeString();
        $settings = fn (Builder $query): Builder => $query->where('subject_type', 'settings')->where(function (Builder $query): void {
            foreach (self::SETTINGS as $prefix) {
                $query->orWhere('subject_id', 'like', $prefix.'%');
            }
        });
        $signatures = fn (Builder $query): Builder => $query->where('subject_type', 'sending_municipalities')->where('organization_id', Organization::id())
            ->whereRaw('CAST(changes AS TEXT) LIKE ?', ['%"mail_signature"%']);
        $this->clear($settings, 'value', $before, $apply, $count);
        $this->clear($signatures, 'mail_signature', $before, $apply, $count);

        return $count;
    }

    /** @param  Closure(Builder): Builder  $entries */
    private function clear(Closure $entries, string $field, string $before, bool $apply, RetentionCount $count): void
    {
        try {
            foreach ($entries(DB::table(DataChanges::table()))->where('occurred_at', '<=', $before)->select(['id', 'changes'])->lazyById(100) as $entry) {
                $changes = json_decode((string) $entry->changes, true);
                if (! is_array($changes) || ($changes[$field] ?? 'changed') === 'changed') {
                    continue;
                }
                if ($apply) {
                    DB::table(DataChanges::table())->where('id', $entry->id)->update(['changes' => json_encode([$field => 'changed'] + $changes)]);
                }
                $count->deleted++;
            }
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }
    }
}
