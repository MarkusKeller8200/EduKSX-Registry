<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Auftrag für die digitale Unterschrift eines Dokuments eines Kindes (#16, U18–U23): `form` (Formular mit ZE1 und ggf.
 * ZE2; ohne Formular der Sekundarschule nur der VSA-Zuteilungsentscheid 1), `ze2` (nur ohne Formular der
 * Sekundarschule bei Nichteinigung: VSA-Zuteilungsentscheid 2 als eigenes Dokument, #124, Entscheid 08.12.2026 14:32)
 * oder `special_needs` (Rückseite K4, nur Klassenlehrperson und Eltern, U22). Ohne Personendaten; das Webhook-Token
 * nur als SHA-256-Hash. Abläufe in App\Signature\SignatureWorkflow.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document_kind
 * @property bool $includes_second_stage
 * @property string $status
 * @property string $provider
 * @property string|null $provider_document_id
 * @property string|null $webhook_token_hash
 * @property string|null $sent_sha256
 * @property string|null $signed_sha256
 * @property string $initiated_by_type
 * @property string|null $initiated_by_access_link_id
 * @property string|null $initiated_by_user_id
 * @property Carbon|null $sent_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $stored_at
 * @property Carbon|null $remote_deleted_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $round_ended_at
 * @property Carbon|null $last_polled_at
 * @property Carbon|null $next_poll_at
 * @property string|null $failure_code
 * @property int $attempts
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 * @property-read Collection<int, SignatureSignee> $signees
 * @property-read SignedDocument|null $signedDocument
 */
class SignatureRequest extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const KIND_FORM = 'form';

    /** Zuteilungsentscheid 2 als eigenes Dokument: nur ohne Formular der Sekundarschule bei Nichteinigung (#124). */
    public const KIND_SECOND_DECISION = 'ze2';

    public const KIND_SPECIAL_NEEDS = 'special_needs';

    public const KINDS = [self::KIND_FORM, self::KIND_SECOND_DECISION, self::KIND_SPECIAL_NEEDS];

    /** Stände, in denen ein Auftrag das Dokument belegt (teilweiser Index signature_requests_active_unique). */
    public const ACTIVE = ['prepared', 'sending', 'sent', 'partially_signed', 'completed', 'stored'];

    /**
     * Stände, die die Verwaltung zurückziehen kann (Unterschrift läuft noch). `sending`: der Job hat den Versand
     * übernommen und ruft den Dienst auf; ein Rückzug in dieser Zeit wird beim Speichern erkannt (SignatureWorkflow::send).
     */
    public const WITHDRAWABLE = ['prepared', 'sending', 'sent', 'partially_signed'];

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'document_kind', 'includes_second_stage', 'provider', 'initiated_by_type', 'initiated_by_access_link_id', 'initiated_by_user_id'];

    /** @var list<string> */
    protected $hidden = ['webhook_token_hash'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'prepared', 'includes_second_stage' => false, 'attempts' => 0, 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'includes_second_stage' => 'boolean',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'stored_at' => 'datetime',
            'remote_deleted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'round_ended_at' => 'datetime',
            'last_polled_at' => 'datetime',
            'next_poll_at' => 'datetime',
            'attempts' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** @return HasMany<SignatureSignee, $this> */
    public function signees(): HasMany
    {
        return $this->hasMany(SignatureSignee::class)->orderBy('signing_order')->orderBy('created_at')->orderBy('id');
    }

    /** @return HasOne<SignedDocument, $this> */
    public function signedDocument(): HasOne
    {
        return $this->hasOne(SignedDocument::class);
    }
}
