<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Standards\StandardSettings;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Standard, auf dem ein angepasster Wert beruht (#960). Geschrieben nur von {@see StandardSettings}, zusammen mit
 * dem Wert, und bei Formularen von `StandardForms::keep`; ohne eigene Historie, weil die Änderung des Werts schon dort steht.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $kind
 * @property string $item_key
 * @property string|null $base_sha256 null = Grundlage unbekannt (angepasst vor #960)
 * @property string|null $base_value
 * @property string $seen_sha256
 */
class StandardBase extends Model
{
    use BelongsToOrganization, HasUuids;

    /** Einstellung von eduksx/core; `item_key` ist ihr Schlüssel */
    public const SETTING = 'setting';

    /** Übertrittsformular (#962); `item_key` ist das Dokument, vermerkt ist nur die zuletzt abgelehnte Ausgabe */
    public const FORM = 'form';

    /** @var list<string> */
    protected $fillable = ['kind', 'item_key', 'base_sha256', 'base_value', 'seen_sha256'];
}
