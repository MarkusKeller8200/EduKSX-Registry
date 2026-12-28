<?php

namespace App\Models;

use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\SenderLogo;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Logos der Sekundarschule (#578, #812): je Organisation eines für Briefe und PDF und eines für die Signatur der Mails.
 * Keine Personendaten; öffentlich lesbar ist nur das für Briefe. Die Historie hält beim Bild nur «changed» fest.
 *
 * @property string $id
 * @property string $organization_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SchoolLogo extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges, SenderLogo;

    /** @var list<string> */
    protected $fillable = ['purpose', 'placement', 'mime', 'width', 'height', 'sha256', 'content'];

    /** Logo der laufenden Organisation, ohne Logo null. */
    public static function current(LogoPurpose $purpose = LogoPurpose::Document): ?self
    {
        return self::query()->where('purpose', $purpose->value)->first();
    }

    /** @return array<string, array{url: string, width: int, height: int, placement: string}|null> je Zweck, für die Einstellungen */
    public static function describe(): array
    {
        return self::describeFor([], fn (LogoPurpose $purpose): string => route('admin.einstellungen.logo.show', $purpose, false));
    }

    /** Öffentliche Adresse des Logos für Briefe mit Stand des Bildes, ohne Logo null. Lädt das Bild nicht. */
    public static function url(): ?string
    {
        $hash = self::query()->where('purpose', LogoPurpose::Document->value)->value('sha256');

        return is_string($hash) ? route('school-logo', ['v' => self::version($hash)], false) : null;
    }

    /** Platz auf dem Brief; ohne Logo rechts oben. */
    public static function placement(): LogoPlacement
    {
        $placement = self::query()->where('purpose', LogoPurpose::Document->value)->value('placement');

        return $placement instanceof LogoPlacement ? $placement : LogoPlacement::Right;
    }

    /**
     * Hochgeladenes Bild prüfen, neu schreiben und als Logo speichern (ersetzt ein bestehendes).
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function store(string $upload, LogoPurpose $purpose = LogoPurpose::Document, ?LogoPlacement $placement = null): self
    {
        return self::storeLogo([], $purpose, $upload, $placement);
    }
}
