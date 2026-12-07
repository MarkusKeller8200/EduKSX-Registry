<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Ausgehendes Ereignis registry.* (#82, Konzept registry §2 Abgleich): in derselben Transaktion wie die Änderung
 * geschrieben, nur IDs (Auflage 216), Zustellung an connect über `registry:ereignisse-zustellen`. Bewusst ohne
 * Organisations-Scope: die Zustellung liest über alle Organisationen der Instanz; Schreiben nur über App\Outbox\Outbox.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $type
 * @property string $subject_id
 * @property string $payload
 * @property Carbon $occurred_at
 * @property int $attempts
 * @property Carbon $next_attempt_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $failed_at
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OutboxEvent extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['id', 'organization_id', 'type', 'subject_id', 'payload', 'occurred_at', 'next_attempt_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['attempts' => 0];

    /** UUID v7 wie die CloudEvent-ID. */
    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($this->payload, true, 4, JSON_THROW_ON_ERROR);

        return $data;
    }
}
