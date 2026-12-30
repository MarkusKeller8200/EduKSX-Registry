<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fassung eines Übertrittsformulars (#933, U146): Hintergrund (bereinigtes PDF, App\Transition\Form\Templates\FormBackground) und
 * Stellen der Felder (FormLayout). Ohne `version` ein Entwurf. Geschrieben wird nur über FormTemplates; eine freigegebene Fassung ändert
 * sich nicht mehr, sie lässt sich nur zurückziehen (Inhalt weg, Zeile bleibt für die Dokumentcodes).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $document personaldaten, ze1, ze2, rueckseite
 * @property int|null $version leer = Entwurf; es gilt die höchste
 * @property Carbon|null $released_at
 * @property Carbon|null $withdrawn_at
 * @property string|null $content Base64; leer = mitgelieferter Hintergrund
 * @property string|null $sha256
 * @property array{fields: array<string, array{page: int, x: float, y: float, w: float, h: float}>, signatures: array<string, array{page: int, x: float, y: float, w: float, h: float}>, code: array<int, array{x: float, y: float}>, omitted: list<string>, labels?: list<array{for: string, page: int, x: float, y: float, w: float, h: float}>}|null $layout leer = Standard
 * @property int|null $edition Ausgabe von EduKSX, aus der die Fassung stammt (#962)
 * @property bool $adapted Schule hat Felder dieser Ausgabe verändert
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FormTemplate extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Spalten ohne das PDF, für Listen und die Wahl der Fassung */
    public const COLUMNS = ['id', 'organization_id', 'document', 'version', 'released_at', 'withdrawn_at', 'sha256', 'layout', 'edition', 'adapted', 'lock_version', 'created_at', 'updated_at'];

    /** @var list<string> */
    protected $fillable = ['document', 'version', 'released_at', 'withdrawn_at', 'content', 'sha256', 'layout', 'edition', 'adapted'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'adapted' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'edition' => 'integer', 'adapted' => 'boolean', 'lock_version' => 'integer', 'layout' => 'array', 'released_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** Eigener Hintergrund (auch ohne geladenes PDF beantwortbar)? */
    public function ownBackground(): bool
    {
        return $this->sha256 !== null;
    }

    /** PDF des Hintergrunds; lädt es nach, wenn die Zeile ohne `content` gelesen wurde. */
    public function background(): string
    {
        $content = array_key_exists('content', $this->attributes) ? $this->content : self::query()->whereKey($this->id)->value('content');
        $bytes = base64_decode((string) $content, true);
        // Prüfsumme wie bei den mitgelieferten Vorlagen: nie ein anderes Blatt als freigegeben
        abort_unless(is_string($bytes) && $this->sha256 !== null && hash_equals($this->sha256, hash('sha256', $bytes)), 500, 'Die Vorlage des Formulars ist beschädigt.');

        return $bytes;
    }
}
