<?php

namespace App\Retention\Categories;

use App\Models\FormTemplate;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Liegen gebliebene Entwürfe der Übertrittsformulare (#933, Auflage 2339): Sie könnten versehentlich ein ausgefülltes Blatt enthalten.
 */
final class FormTemplateDraftCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'form_template_drafts';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $before = $asOf->subDays(RetentionDates::int('form_template_draft_days', 90))->utc()->toDateTimeString();
        try {
            foreach (FormTemplate::query()->whereNull('version')->where('updated_at', '<=', $before)->get(FormTemplate::COLUMNS) as $draft) {
                if ($apply) {
                    $draft->delete();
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
