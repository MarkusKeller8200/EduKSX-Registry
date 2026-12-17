<?php

namespace App\Models\Concerns;

use App\Support\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Jede Zeile gehört einer Organisation (DB-Standard, Mandantentrennung): beim Anlegen gesetzt, beim Lesen gefiltert.
 * Zusätzlich verhindern die zusammengesetzten Fremdschlüssel (organization_id, <eltern>_id) Verweise über die Grenze.
 *
 * Ausserhalb der laufenden Organisation (Aufträge, Webhooks, Aufräumbefehle) gibt es genau zwei benannte Wege:
 * inOrganization() und acrossOrganizations(). Ein direktes withoutGlobalScope('organization') ist nicht erlaubt
 * (Test OrganizationScopeTest).
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', /** @param Builder<Model> $query */ function (Builder $query): void {
            $query->where($query->qualifyColumn('organization_id'), Organization::id());
        });
        static::creating(function (Model $model): void {
            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', Organization::id());
            }
        });
    }

    /**
     * Ausdrücklich diese Organisation statt der laufenden (Aufträge kennen sie aus ihren eigenen Angaben). Der Filter
     * der laufenden Organisation wird durch den Filter auf $organizationId ersetzt, nie ersatzlos entfernt.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInOrganization(Builder $query, string $organizationId): void
    {
        $query->withoutGlobalScope('organization')->where($query->qualifyColumn('organization_id'), $organizationId);
    }

    /**
     * Alle Organisationen: nur für Systemläufe ohne Bezug zu einer Schule (Aufräumen nach Frist) und für die Suche nach
     * einem geheimen, eindeutigen Merkmal, aus dem die Organisation erst hervorgeht (Webhook-Token). Jede Stelle steht
     * mit Begründung in OrganizationScopeTest::ACROSS; neue Stellen brauchen dort einen Eintrag.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAcrossOrganizations(Builder $query): void
    {
        $query->withoutGlobalScope('organization');
    }
}
