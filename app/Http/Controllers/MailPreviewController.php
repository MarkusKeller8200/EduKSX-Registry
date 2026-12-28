<?php

namespace App\Http\Controllers;

use App\Mail\Templates\MailPreview;
use App\Mail\Templates\MailTemplateCatalog;
use App\Models\User;
use App\Transition\Parents\Second\PersonInvitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Knopf «Vorschau» neben jedem Versand (#837): Betreff und Text der geltenden Vorlage. Angemeldete Verwaltung sieht alle Vorlagen, die
 * Schulverwaltung Primar und die Klassenlehrperson nur jene, die sie selbst auslösen.
 */
final class MailPreviewController extends Controller
{
    /** Mails, die eine Klassenlehrperson auslöst */
    public const TEACHER = ['eltern-bestaetigen', 'eltern-zugang', 'eltern-einladung', 'eltern-termin', 'eltern-buchung', 'eltern-standortgespraech', 'standortgespraech', 'entscheid-pdf', 'anfrage-zweitgespraech', 'zweites-gespraech'];

    /** Mails, die eine Schulverwaltung Primar auslöst */
    public const PRIMARY = ['passwort-primar'];

    /** Mails, die Eltern im Elternzugang auslösen (#846) */
    public const PARENT = ['eltern-person-einladung', 'eltern-person-code'];

    public function parent(Request $request, string $key): JsonResponse
    {
        abort_unless(PersonInvitations::enabled() && in_array($key, self::PARENT, true), 404);

        return $this->preview($request, $key, MailTemplateCatalog::STANDARD);
    }

    public function office(Request $request, string $key, string $variant = MailTemplateCatalog::STANDARD): JsonResponse
    {
        $user = $request->user();
        abort_if($user instanceof User && $user->isPrimaryOffice() && ! in_array($key, self::PRIMARY, true), 404);

        return $this->preview($request, $key, $variant);
    }

    public function teacher(Request $request, string $key, string $variant = MailTemplateCatalog::STANDARD): JsonResponse
    {
        abort_unless(in_array($key, self::TEACHER, true), 404);

        return $this->preview($request, $key, $variant);
    }

    private function preview(Request $request, string $key, string $variant): JsonResponse
    {
        $values = $request->input('values');
        $text = fn (string $field): string => is_string($request->input($field)) ? trim($request->input($field)) : '';
        $preview = MailPreview::of($key, $variant, is_array($values) ? $values : [], subject: $text('subject'), body: $text('body')) ?? abort(404);

        return response()->json($preview)->header('Cache-Control', 'no-store, private');
    }
}
