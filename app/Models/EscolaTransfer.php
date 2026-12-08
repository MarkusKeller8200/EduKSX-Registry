<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Protokoll der Übertragung ins Escola-Dossier (#17, Auflage 160): je Dokument und Versuch (Probelauf oder echt) ein
 * Eintrag mit Stand und festem Fehlercode, ohne Namen, Inhalte oder Fremdtexte. Abläufe in App\Escola\EscolaTransfers.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $transition_student_id
 * @property string|null $signed_document_id
 * @property string $document_kind form|ze2|special_needs
 * @property int $escola_student_id
 * @property int|null $escola_file_id
 * @property bool $dry_run
 * @property string $status succeeded|failed|undone
 * @property string|null $error_code
 * @property string|null $performed_by_id
 * @property Carbon $performed_at
 * @property Carbon|null $undone_at
 * @property string|null $undone_by_id
 * @property string|null $batch_id Sammellauf je Einschulung (#116), sonst null
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent|null $student
 * @property-read SignedDocument|null $signedDocument
 */
class EscolaTransfer extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const STATUS_LABELS = [
        'succeeded' => 'übertragen',
        'failed' => 'fehlgeschlagen',
        'undone' => 'rückgängig gemacht',
    ];

    /** @var list<string> */
    protected $fillable = [
        'transition_student_id', 'signed_document_id', 'document_kind', 'escola_student_id', 'escola_file_id', 'dry_run',
        'status', 'error_code', 'performed_by_id', 'performed_at', 'batch_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'escola_student_id' => 'integer',
            'escola_file_id' => 'integer',
            'dry_run' => 'boolean',
            'performed_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    /** Echte, gelungene Übertragung, die sich rückgängig machen lässt. */
    public function isUndoable(): bool
    {
        return ! $this->dry_run && $this->status === 'succeeded' && $this->escola_file_id !== null;
    }

    /**
     * Datei liegt (vermutlich) noch in Escola und lässt sich dort entfernen: echte, gelungene Übertragung oder eine
     * Übertragung, deren Vermerk scheiterte (not_recorded, mit Datei-ID). Für «Escola-Entfernung offen» (#67, Auflage 193).
     */
    public function isRemovable(): bool
    {
        if ($this->dry_run || $this->escola_file_id === null) {
            return false;
        }

        return $this->status === 'succeeded' || ($this->status === 'failed' && $this->error_code === 'not_recorded');
    }

    /**
     * Abfrage wie isRemovable() (#67, Auflage 193).
     *
     * @param  Builder<EscolaTransfer>  $query
     */
    public function scopeRemovable(Builder $query): void
    {
        $query->where('dry_run', false)->whereNotNull('escola_file_id')
            ->where(fn (Builder $q) => $q->where('status', 'succeeded')
                ->orWhere(fn (Builder $f) => $f->where('status', 'failed')->where('error_code', 'not_recorded')));
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<SignedDocument, $this> */
    public function signedDocument(): BelongsTo
    {
        return $this->belongsTo(SignedDocument::class, 'signed_document_id');
    }
}
