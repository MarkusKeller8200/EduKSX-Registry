<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Unterzeichnende und Kontakte im Betriebsvertrag (#1061, Entscheid 02.01.2027, Auflagen 2661–2663): je Aufgabe eine Person, Name und
 * Telefon verschlüsselt. Kein Konto, kein Zugang, kein Versand.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $task
 * @property string $name verschlüsselt
 * @property string|null $phone verschlüsselt
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OperatingContractPerson extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    public const PRESIDENT = 'president';

    public const OFFICE_HEAD = 'office_head';

    public const OFFICE_DEPUTY = 'office_deputy';

    public const COMPANY = 'company';

    public const COMPANY_DEPUTY = 'company_deputy';

    /** Aufgabe → [Bezeichnung, Hinweis, mit Telefon?] */
    public const TASKS = [
        self::PRESIDENT => ['Präsidium der Behörde', 'Unterschreibt für die Schule.', false],
        self::OFFICE_HEAD => ['Leitung der Schulverwaltung', 'Unterschreibt für die Schule und ist ihr Kontakt bei Vorfällen.', true],
        self::OFFICE_DEPUTY => ['Vertretung der Schule', 'Kontakt bei Vorfällen, wenn die Leitung fehlt.', true],
        self::COMPANY => ['Kontakt der Firma', 'Unterschreibt für die Firma und ist ihr Kontakt bei Vorfällen.', true],
        self::COMPANY_DEPUTY => ['Vertretung der Firma bei Notfällen', 'Unterschreibt vor dem ersten Zugriff eine Geheimhaltungserklärung.', true],
    ];

    protected $table = 'operating_contract_people';

    /** @var list<string> */
    protected $fillable = ['task', 'name', 'phone'];

    /** @var list<string> */
    protected $hidden = ['name', 'phone'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted'];
    }
}
