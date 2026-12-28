<?php

namespace App\Transition\Form;

use App\Support\RegistrySettings;
use Illuminate\Http\Request;

/**
 * Art der Ausgabe eines Formulars: das Dokument selbst, die Vorschau (Vermerk auf jeder Seite, kein neuer Dokumentcode,
 * Auflage 2199) oder die Datei zum Hochladen bei DeepSign von Hand mit unsichtbaren Platzhaltern (Auflage 2196).
 */
enum Output: string
{
    case Document = 'document';
    case Preview = 'preview';
    case Upload = 'upload';

    /**
     * Aus der Adresse: `?vorschau=1` bzw. `?ausgabe=deepsign`. Die Datei zum Hochladen gibt es nur bei V8 ($upload) und nur mit
     * eingeschalteten Platzhaltern, sonst 404 (Auflage 2196).
     */
    public static function fromRequest(Request $request, bool $upload = false): self
    {
        if ($request->boolean('vorschau')) {
            return self::Preview;
        }
        if ($request->query('ausgabe') === 'deepsign') {
            abort_unless($upload && RegistrySettings::signaturePlaceholders(), 404);

            return self::Upload;
        }

        return self::Document;
    }
}
