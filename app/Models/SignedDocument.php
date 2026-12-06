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
 * Signiertes PDF (#16, Auflage 152): verschlüsselt in der Datenbank – Formular mit dem App-Schlüssel (`key_ref` app),
 * Rückseite mit dem K4-Schlüssel (`key_ref` special_needs, App\Casts\SpecialNeedsEncrypted). Inhalt nie in Listen
 * laden ($hidden, Scope withoutContent); Lesen nur über pdf() mit Recht und Leseprotokoll im Aufrufer. Gelöscht nach
 * delete_after (Auflage 154, Befehl registry:signierte-dokumente-aufraeumen).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $signature_request_id
 * @property string $key_ref app|special_needs
 * @property string $content
 * @property string $sha256
 * @property int $size_bytes
 * @property Carbon $signed_at
 * @property Carbon $delete_after
 * @property Carbon|null $transferred_at
 * @property-read SignatureRequest $request
 */
class SignedDocument extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const MAX_BYTES = 20 * 1024 * 1024;

    /** @var list<string> */
    protected $fillable = ['signature_request_id', 'signed_at', 'delete_after'];

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'signed_at' => 'datetime',
            'delete_after' => 'datetime',
            'transferred_at' => 'datetime',
        ];
    }

    /** Schlüssel je Dokumentart: Rückseite (K4) mit eigenem Schlüssel, Formular mit dem App-Schlüssel. */
    public static function keyRefFor(string $documentKind): string
    {
        return $documentKind === SignatureRequest::KIND_SPECIAL_NEEDS ? 'special_needs' : 'app';
    }

    /** PDF verschlüsselt setzen, mit Prüfsumme und Grösse. */
    public function setPdf(string $bytes, string $keyRef): void
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Signiertes PDF leer oder zu gross.');
        }
        $this->key_ref = $keyRef;
        $this->content = match ($keyRef) {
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
            throw new InvalidArgumentException('Prüfsumme des signierten PDF stimmt nicht.');
        }

        return $bytes;
    }

    /**
     * Ohne Inhalt laden (Listen, Stand).
     *
     * @param  Builder<SignedDocument>  $query
     */
    public function scopeWithoutContent(Builder $query): void
    {
        $query->select(['id', 'organization_id', 'signature_request_id', 'key_ref', 'sha256', 'size_bytes', 'signed_at', 'delete_after', 'transferred_at', 'created_at', 'updated_at']);
    }

    /** @return BelongsTo<SignatureRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }
}
