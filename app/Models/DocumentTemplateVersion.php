<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Gespeicherte Fassung einer Dokumentvorlage (#642, AD64): nur Text und Zeitpunkt, nie die Person (Auflage 1756). Die
 * neuste ist die geltende. Reihenfolge nach `id` (UUIDv7), nicht nach der sekundengenauen Zeit.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $template_key Schlüssel wie in der Adresse, z. B. «terminplan» oder «eigene-<id>»
 * @property string|null $letter_template_id nur bei eigenen Vorlagen
 * @property string $body
 * @property Carbon $created_at
 */
class DocumentTemplateVersion extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['template_key', 'letter_template_id', 'body'];
}
