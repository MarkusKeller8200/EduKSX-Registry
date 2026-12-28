<?php

namespace App\Models\Concerns;

use App\Documents\LogoPlacement;
use App\Documents\LogoPurpose;
use Closure;
use InvalidArgumentException;

/**
 * Logo eines Absenders (#812): Sekundarschule (`SchoolLogo`) oder Primarschulgemeinde (`SendingMunicipalityLogo`), je Zweck
 * höchstens eines. Der Platz gilt nur auf Briefen. Geprüft und neu geschrieben wie jedes eigene Bild; ein SVG wandelt der
 * Browser vorher in ein PNG um, der Server nimmt keines an.
 *
 * @property LogoPurpose $purpose
 * @property LogoPlacement $placement
 */
trait SenderLogo
{
    use OwnPicture;

    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'purpose' => LogoPurpose::class, 'placement' => LogoPlacement::class];
    }

    /** @return array{bytes: string, mime: string, width: int, height: int, placement: string} */
    public function picture(): array
    {
        return ['bytes' => $this->bytes(), 'mime' => $this->mime, 'width' => $this->width, 'height' => $this->height, 'placement' => $this->placement->value];
    }

    /**
     * Logos je Zweck für die Oberfläche, ohne die Bilder zu laden; fehlt eines, null.
     *
     * @param  array<string, string>  $owner
     * @param  Closure(LogoPurpose): string  $url
     * @return array<string, array{url: string, width: int, height: int, placement: string}|null>
     */
    private static function describeFor(array $owner, Closure $url): array
    {
        $stored = self::query()->where($owner)->get(['id', 'purpose', 'placement', 'width', 'height', 'sha256']);
        $logos = [];
        foreach (LogoPurpose::cases() as $purpose) {
            $logo = $stored->first(fn (self $logo): bool => $logo->purpose === $purpose);
            $logos[$purpose->value] = $logo === null ? null : [
                'url' => $url($purpose).'?v='.self::version($logo->sha256), 'width' => $logo->width, 'height' => $logo->height, 'placement' => $logo->placement->value,
            ];
        }

        return $logos;
    }

    /**
     * @param  array<string, string>  $owner
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    private static function storeLogo(array $owner, LogoPurpose $purpose, string $upload, ?LogoPlacement $placement): self
    {
        return self::storeFor($owner + ['purpose' => $purpose->value], $upload, $placement === null ? [] : ['placement' => $placement->value]);
    }
}
