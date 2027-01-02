<?php

namespace App\Retention\Categories;

use App\Documents\OperatingContractDocument;
use App\Documents\OperatingContractFields;
use App\Models\OperatingContractPerson;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Throwable;

/** Unterzeichnende und Kontakte im Betriebsvertrag (#1061, Auflage 2663): 30 Tage nach dem Vertragsende,
 * zusammen mit Name und Adresse der Firma (bei einer Einzelfirma eine Person). Danach ist auch das Ende leer, damit es für einen neuen Vertrag nicht
 * weiter gilt. Ohne Ende keine Löschung. */
final class ContractPeopleCategory implements OrganizationRetentionCategory
{
    public function key(): string
    {
        return 'contract_people';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        try {
            $contract = OperatingContractDocument::contract();
            $ends = $contract->ends_on?->toDateString();
            $last = $asOf->timezone('Europe/Zurich')->subDays(RetentionDates::int('contract_people_days', 30))->toDateString();
            if ($ends === null || $ends >= $last) {
                return $count;
            }
            foreach (OperatingContractPerson::query()->get() as $person) {
                if ($apply) {
                    $person->delete();
                }
                $count->deleted++;
            }
            if ($apply) {
                $contract->fill(['details' => array_diff_key($contract->details ?? [], array_flip(OperatingContractFields::COMPANY)), 'ends_on' => null])->save();
            }
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }
}
