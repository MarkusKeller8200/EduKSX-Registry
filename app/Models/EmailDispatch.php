<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\EmailDispatchFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Versandprotokoll (Teil B): nie Inhalt, Token oder Code; gelöscht mit der Einschulung. Selbst ein Protokoll, daher ohne
 * Historie.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string|null $access_link_id
 * @property string $message_type
 * @property string $recipient_email
 * @property string $status
 * @property string|null $mailer Versandweg (#107): Mailer aus MAIL_* oder `eduksx-<id>` einer Verbindung
 * @property string|null $smtp_message_id
 * @property string|null $error_code
 * @property Carbon|null $sent_at
 */
class EmailDispatch extends Model
{
    /** @use HasFactory<EmailDispatchFactory> */
    use BelongsToOrganization, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'access_link_id', 'message_type', 'recipient_email', 'status', 'smtp_message_id', 'error_code', 'sent_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'queued'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
