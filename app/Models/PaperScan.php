<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Scan eines unterschriebenen Blatts (#231, Paket P, Auflagen 770–779): PDF verschlüsselt in der Datenbank wie
 * SignedDocument – Rückseite mit dem K4-Schlüssel (`key_ref` special_needs), sonst mit dem App-Schlüssel. Inhalt nie in
 * Listen laden ($hidden, Scope withoutContent); Lesen nur über pdf() mit Recht und Leseprotokoll im Aufrufer. Gelöscht
 * nach delete_after (Befehl registry:scans-aufraeumen) bzw. über App\Transition\Scan\PaperScans::forget.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document formular, rueckseite, ze1, ze2
 * @property string|null $document_code_id
 * @property string $key_ref app|special_needs
 * @property string $content
 * @property string $sha256
 * @property int $size_bytes
 * @property int $pages
 * @property bool $may_show_social_security_number altes Formular, auf dem die AHV-Nummer stehen kann (#446, Auflage 1350)
 * @property bool $keep_replaced nach einer Korrektur als «Ersetzt» behalten (#833); false bei Scans von vor diesem Update
 * @property string|null $uploaded_by_id
 * @property Carbon $delete_after
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class PaperScan extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** Grösse des PDF höchstens (20 Seiten zu je höchstens 1 MB plus Rahmen; im Browser rund 0,3 MB je Seite). */
    public const MAX_BYTES = 21 * 1024 * 1024;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'document', 'document_code_id', 'pages', 'may_show_social_security_number', 'keep_replaced', 'uploaded_by_id', 'delete_after'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'pages' => 'integer',
            'may_show_social_security_number' => 'boolean',
            'keep_replaced' => 'boolean',
            'delete_after' => 'datetime',
        ];
    }

    /** Schlüssel je Dokument: Rückseite (K4) mit eigenem Schlüssel (U14), sonst mit dem App-Schlüssel. */
    public static function keyRefFor(string $document): string
    {
        return $document === 'rueckseite' ? 'special_needs' : 'app';
    }

    /** PDF verschlüsselt setzen, mit Prüfsumme und Grösse. */
    public function setPdf(string $bytes): void
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Scan leer oder zu gross.');
        }
        $this->key_ref = self::keyRefFor($this->document);
        $this->content = match ($this->key_ref) {
            'app' => Crypt::encryptString($bytes),
            'special_needs' => SpecialNeedsEncrypted::encrypter()->encryptString($bytes),
            default => throw new InvalidArgumentException('Unbekannter Schlüssel.'),
        };
        $this->sha256 = hash('sha256', $bytes);
        $this->size_bytes = strlen($bytes);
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
            throw new InvalidArgumentException('Prüfsumme des Scans stimmt nicht.');
        }

        return $bytes;
    }

    /**
     * Kann auf dem Blatt die AHV-Nummer stehen (#446, Auflage 1350)? Auch der Vermerk am Dokumentcode zählt: Ein früherer Code,
     * der nach einem Rückweg kurz lief, setzt ihn am Scan nicht.
     */
    public function mayShowSocialSecurityNumber(): bool
    {
        return $this->may_show_social_security_number
            || ($this->document_code_id !== null && DocumentCode::query()->whereKey($this->document_code_id)->where('may_show_social_security_number', true)->exists());
    }

    /**
     * Ohne Inhalt laden (Listen, Stand).
     *
     * @param  Builder<PaperScan>  $query
     */
    public function scopeWithoutContent(Builder $query): void
    {
        $query->select(['id', 'organization_id', 'transition_student_id', 'document', 'document_code_id', 'key_ref', 'sha256',
            'size_bytes', 'pages', 'may_show_social_security_number', 'keep_replaced', 'uploaded_by_id', 'delete_after', 'created_at', 'updated_at']);
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
