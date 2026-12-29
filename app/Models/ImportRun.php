<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Import\ImportReport;
use App\Transition\ImportStatus;
use Database\Factories\ImportRunFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Importlauf einer Schülerliste (Stories A1–A3). Ohne Dateiinhalt und ohne Dateinamen: nur Prüfsumme, Format,
 * Spaltennamen, Zuordnung und Zähler (Datenschutz-Auflage 22).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_municipality_id
 * @property string|null $started_by_id
 * @property string $file_sha256
 * @property string $source file oder escola (#896)
 * @property string $file_format
 * @property string $file_encoding
 * @property ImportStatus $status
 * @property list<string> $source_columns
 * @property list<string>|null $dropped_columns
 * @property list<string>|null $denied_groups Feldgruppen ohne Schreibrecht (ImportGroups)
 * @property array<string, int>|null $column_map
 * @property int $row_count
 * @property int $error_count
 * @property int $duplicate_count
 * @property int $created_count
 * @property int $bista_incomplete_count übernommene Kinder mit BISTA-Lücken (#159 Teil B)
 * @property int $unassigned_count übernommene Kinder ohne Klasse (#159 Teil B)
 * @property array{lines: list<array{0: int, 1: string, 2: list<string>, 3: list<string>}>}|null $report Importprotokoll ohne Namen und Werte ({@see ImportReport})
 * @property Carbon|null $applied_at
 * @property Carbon|null $discarded_at
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionRound $round
 * @property-read SendingMunicipality $municipality
 */
class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [
        'transition_round_id', 'sending_municipality_id', 'started_by_id', 'source', 'file_sha256', 'file_format', 'file_encoding',
        'status', 'source_columns', 'dropped_columns', 'denied_groups', 'column_map', 'row_count', 'error_count', 'duplicate_count', 'created_count',
        'applied_at', 'discarded_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'mapping', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'source_columns' => 'array',
            'dropped_columns' => 'array',
            'denied_groups' => 'array',
            'column_map' => 'array',
            'report' => 'array',
            'row_count' => 'integer',
            'error_count' => 'integer',
            'duplicate_count' => 'integer',
            'created_count' => 'integer',
            'bista_incomplete_count' => 'integer',
            'unassigned_count' => 'integer',
            'applied_at' => 'datetime',
            'discarded_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** Aus der Escola der Primarschule geladen statt ab Datei (#896) */
    public function fromEscola(): bool
    {
        return $this->source === 'escola';
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
