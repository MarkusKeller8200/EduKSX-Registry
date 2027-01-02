<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Gelieferter Stand eines Kindes, wie ihn die Primarschulgemeinde erfasst hat (#1031, DB-Standard RS12 b), getrennt von den geltenden
 * Angaben und nur bis zum Abschluss der Lieferung. Ohne Historie. Nur über App\Transition\Delivery\DeliveredState.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $municipality_delivery_id
 * @property string $transition_student_id
 * @property array<string, string|bool|null> $payload
 * @property array<string, string|null>|null $protected_payload AHV-Nummer, Herkunft, Sprache und besondere Angaben; im normalen Abruf nicht geladen
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DeliveredStudent extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> Inhalt nie in Ausgaben des Modells */
    protected $hidden = ['payload', 'protected_payload'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'protected_payload' => 'encrypted:array'];
    }
}
