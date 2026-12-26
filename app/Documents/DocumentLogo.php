<?php

namespace App\Documents;

use App\Models\SchoolLogo;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Logo der Schule (#578) für Dokumente und Mails (#579): Bilddaten und Masse; ohne Logo oder unlesbar null. */
final class DocumentLogo
{
    /** @return array{bytes: string, mime: string, width: int, height: int}|null */
    public static function current(): ?array
    {
        try {
            $logo = SchoolLogo::current();
        } catch (Throwable $e) {
            // ohne Logo steht der Name der Schule; ein Dokument oder eine Mail scheitert daran nie
            Log::warning('Logo der Schule nicht lesbar.', ['exception' => $e::class]);

            return null;
        }
        $bytes = $logo?->bytes() ?? '';

        return $logo === null || $bytes === '' ? null : ['bytes' => $bytes, 'mime' => $logo->mime, 'width' => $logo->width, 'height' => $logo->height];
    }
}
