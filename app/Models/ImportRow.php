<?php

namespace App\Models;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ImportRowFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zwischenstand einer Importzeile für Vorschau, Fehler und Dubletten. Werte verschlüsselt mit dem Schlüssel der besonderen
 * Angaben (B6, seit #896), weil eine Zeile auch Gesundheit und Konfession enthalten kann; gelöscht bei Übernahme
 * oder Verwerfen, spätestens nach 24 Stunden (registry:import-aufraeumen). Ohne Historie: kurzlebige Arbeitsdaten.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $import_run_id
 * @property int $line_number
 * @property array<int|string, string|int|null> $values
 * @property list<string>|null $error_codes
 * @property string|null $duplicate_kind
 * @property string|null $existing_student_id
 * @property list<string>|null $difference_codes
 * @property list<string>|null $warning_codes
 * @property array<string, array{kind: string, id?: string, suggestion?: string, token?: string}>|null $matches Abgleich Schulhaus/Klasse/KLP: nur Art und IDs (#159 Teil B)
 * @property string|null $resolution Entscheid zu einer Zeile mit Klärungsbedarf: skip (auslassen) oder include (als eigenes Kind importieren)
 * @property list<string>|null $corrected_fields im Assistenten korrigierte Felder, ohne Werte (#627)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ImportRow extends Model
{
    /** @use HasFactory<ImportRowFactory> */
    use BelongsToOrganization, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = ['import_run_id', 'line_number', 'values', 'error_codes', 'duplicate_kind', 'existing_student_id', 'difference_codes', 'warning_codes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'values' => SpecialDetailsEncrypted::class.':values',
            'error_codes' => 'array',
            'difference_codes' => 'array',
            'warning_codes' => 'array',
            'matches' => 'array',
            'corrected_fields' => 'array',
        ];
    }

    /** @return BelongsTo<ImportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'import_run_id');
    }

    public function hasErrors(): bool
    {
        return ($this->error_codes ?? []) !== [];
    }

    /** Klärungsbedarf: Fehler, doppelt in der Liste oder schon vorhanden mit Abweichungen (#627). */
    public function needsDecision(): bool
    {
        return $this->hasErrors() || $this->duplicate_kind === 'in_file' || ($this->duplicate_kind === 'existing' && ($this->difference_codes ?? []) !== []);
    }

    /** Wird diese Zeile als neues Kind importiert? */
    public function willImport(): bool
    {
        return ! $this->hasErrors() && ($this->duplicate_kind === null || ($this->duplicate_kind === 'in_file' && $this->resolution === 'include'));
    }
}
