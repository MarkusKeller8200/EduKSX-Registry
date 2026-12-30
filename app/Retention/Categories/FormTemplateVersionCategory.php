<?php

namespace App\Retention\Categories;

use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\FormTemplates;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Alte Fassungen der Übertrittsformulare, auf die kein Blatt mehr verweist (#956, Auflage 2341). Beim Freigeben räumt FormTemplates sie
 * ebenfalls auf; die Verweise fallen aber erst später mit den Dokumentcodes weg.
 */
final class FormTemplateVersionCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'form_template_versions';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        try {
            foreach (array_keys(FormCatalog::TITLES) as $document) {
                foreach (FormTemplates::expired($document) as $version) {
                    if (! $apply || FormTemplates::deleted($version)) {
                        $count->deleted++;
                    }
                }
            }
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }
}
