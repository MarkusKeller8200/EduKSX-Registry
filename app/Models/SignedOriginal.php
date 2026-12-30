<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use App\Signature\SignedOriginals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Unterschriebenes Blatt im Original (#833, U157, Auflagen 2434–2442), geschrieben nur über {@see SignedOriginals}. Verschlüsselt
 * wie PaperScan; Inhalt nie in Listen laden, Lesen nur über pdf() mit Recht und Leseprotokoll im Aufrufer.
 *
 * Ohne Datenhistorie: Der Zeitpunkt der Ablage zeigt, dass alle Anwesenden unterschrieben haben, und damit, wer am Gespräch
 * fehlte (Auflage 2244). Ersetzen, Löschen und Lesen stehen im Sicherheitsprotokoll,
 * das Löschen nach Frist nur als Anzahl.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document formular, rueckseite, ze1, ze2
 * @property string $source onsite, scan, deepsign
 * @property int $version je Kind und Dokument fortlaufend
 * @property string $key_ref app|special_needs
 * @property string $content
 * @property string $sha256
 * @property int $size_bytes
 * @property string|null $document_code_id
 * @property Carbon $signed_at bei einem Scan der Tag der Ablage
 * @property Carbon|null $superseded_at null: gilt
 * @property Carbon|null $transferred_at liegt im Escola-Dossier (nur Deepsign)
 * @property Carbon $delete_after
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read DocumentCode|null $documentCode
 */
class SignedOriginal extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'document', 'source', 'version', 'document_code_id', 'signed_at', 'superseded_at', 'transferred_at', 'delete_after'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size_bytes' => 'integer',
            'signed_at' => 'datetime',
            'superseded_at' => 'datetime',
            'transferred_at' => 'datetime',
            'delete_after' => 'datetime',
        ];
    }

    /** PDF verschlüsselt setzen, mit Prüfsumme und Grösse. */
    public function setPdf(string $bytes): void
    {
        if ($bytes === '' || strlen($bytes) > PaperScan::MAX_BYTES) {
            throw new InvalidArgumentException('Unterschriebenes Blatt leer oder zu gross.');
        }
        $this->key_ref = PaperScan::keyRefFor($this->document);
        $this->content = $this->key_ref === 'special_needs'
            ? SpecialNeedsEncrypted::encrypter()->encryptString($bytes)
            : Crypt::encryptString($bytes);
        $this->sha256 = hash('sha256', $bytes);
        $this->size_bytes = strlen($bytes);
    }

    /** Datei eines Scans oder Dokuments von Deepsign übernehmen, verschlüsselt wie sie ist. */
    public function takeOver(PaperScan|SignedDocument $file): void
    {
        $this->forceFill($file->only(['key_ref', 'content', 'sha256', 'size_bytes']));
    }

    /** PDF entschlüsselt; Prüfsumme wird geprüft. */
    public function pdf(): string
    {
        $bytes = match ($this->key_ref) {
            'app' => Crypt::decryptString($this->content),
            'special_needs' => SpecialNeedsEncrypted::encrypter()->decryptString($this->content),
            default => throw new InvalidArgumentException('Unbekannter Schlüssel.'),
        };
        if (! hash_equals($this->sha256, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Prüfsumme des unterschriebenen Blatts stimmt nicht.');
        }

        return $bytes;
    }

    /**
     * Ohne Inhalt laden (Listen, Stand).
     *
     * @param  Builder<SignedOriginal>  $query
     */
    public function scopeWithoutContent(Builder $query): void
    {
        $query->select(['id', 'organization_id', 'transition_student_id', 'document', 'source', 'version', 'key_ref', 'sha256', 'size_bytes',
            'document_code_id', 'signed_at', 'superseded_at', 'transferred_at', 'delete_after', 'created_at', 'updated_at']);
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return BelongsTo<DocumentCode, $this> */
    public function documentCode(): BelongsTo
    {
        return $this->belongsTo(DocumentCode::class);
    }
}
