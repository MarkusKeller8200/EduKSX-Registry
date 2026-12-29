<?php

namespace App\Http\Controllers\Concerns;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Eigenes Bild ausliefern und annehmen (Schulgemeinde #621, Schulhaus #720, Titelbild #932). Wer es sehen darf, prüft der Controller. */
trait HandlesOwnPicture
{
    /** Lange zwischenspeichern nur unter der Adresse mit dem aktuellen Stand, nie in gemeinsamen Zwischenspeichern. */
    private static function picture(Request $request, string $version, string $mime, string $bytes): Response
    {
        $current = $request->query('v') === $version;

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $current ? 'private, max-age=86400' : 'private, no-cache',
        ]);
    }

    /** @param  Closure(string): mixed  $store  prüft und speichert den Inhalt der Datei */
    private static function storePicture(Request $request, int $maxKilobytes, Closure $store): void
    {
        $tooBig = 'das Bild darf höchstens '.intdiv($maxKilobytes, 1024).' MB gross sein.';
        $request->validate(['image' => ['required', 'file', 'max:'.$maxKilobytes]], [
            'image.required' => 'Bitte ein Bild wählen.',
            'image.file' => 'Bitte ein Bild wählen.',
            'image.uploaded' => 'Das Hochladen ist fehlgeschlagen; '.$tooBig,
            'image.max' => ucfirst($tooBig),
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('image');
        try {
            $store((string) $file->get());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }
    }
}
