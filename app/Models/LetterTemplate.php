<?php

namespace App\Models;

use App\Documents\DocumentTemplates;
use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Eigene Korrespondenzvorlage der Schule (#640, AD62): Bezeichnung, Empfänger und Text mit denselben Platzhaltern wie die
 * mitgelieferten Briefe, keine Angaben zu Kindern oder Eltern. Nach aussen heisst sie `eigene-<id>`. Freitext: Die Historie
 * hält nur «changed» fest (Auflage 1754). Schreiben nur über `App\Documents\TemplateStore`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $label
 * @property string $recipients
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LetterTemplate extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const PREFIX = 'eigene-';

    public const MAX_LABEL = 100;

    public const MAX_RECIPIENTS = 120;

    /** @var list<string> */
    protected $fillable = ['label', 'recipients', 'body'];

    public function key(): string
    {
        return self::PREFIX.$this->id;
    }

    public static function findByKey(string $key): ?self
    {
        $id = Str::after($key, self::PREFIX);

        return str_starts_with($key, self::PREFIX) && Str::isUuid($id) ? self::query()->find($id) : null;
    }

    /** Name und Empfänger prüfen wie beim Anlegen von Hand; null = in Ordnung. */
    public static function problem(string $label, string $recipients): ?string
    {
        return match (true) {
            $label === '' => 'Der Name fehlt.',
            mb_strlen($label) > self::MAX_LABEL => 'Name: höchstens '.self::MAX_LABEL.' Zeichen.',
            preg_match('/[{}\[\]\r\n]/', $label) === 1 => 'Name: ohne Klammern und Zeilenumbruch.',
            mb_strlen($recipients) > self::MAX_RECIPIENTS => 'Empfänger: höchstens '.self::MAX_RECIPIENTS.' Zeichen.',
            preg_match('/[\r\n]/', $recipients) === 1 => 'Empfänger: ohne Zeilenumbruch.',
            default => null,
        };
    }

    /** Dateiname ohne Endung; nur einfache Zeichen, damit er in jeden Kopf der Antwort passt. */
    public function fileName(): string
    {
        return Str::limit(Str::slug($this->label, '-', 'de'), 60, '') ?: 'Brief';
    }

    /** Offene Stellen «[OFFEN: …]» im Text. */
    public function openCount(): int
    {
        return count(DocumentTemplates::openPoints($this->body));
    }
}
