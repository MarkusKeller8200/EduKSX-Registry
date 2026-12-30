<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureImage;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\DocumentCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44): die Klassenlehrperson lässt im Gespräch auf ihrem
 * Gerät unterschreiben – nur Kinder der eigenen Klasse (BOLA wie das Formular), erst nach dem Abschluss. Gesendet wird
 * erst mit «Übernehmen» (keine Zwischenspeicherung im Browser, Auflage 612). Bild nur als PNG (Data-URL), serverseitig
 * geprüft und neu kodiert (SignatureImage, Auflage 606); alternativ der eingetippte Name (WCAG 2.1.1).
 * Rückseite nur mit frischem Code wie die Rückseite selbst (TransitionSession::specialNeedsAllowed).
 */
class OnsiteSignatureController extends Controller
{
    private const DATA_URL = 'data:image/png;base64,';

    public function store(Request $request, TransitionStudent $student, OnsiteSignatures $signatures): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $data = $request->validate([
            'document' => ['required', 'string', Rule::in(array_keys(DocumentCodes::LABELS))],
            'role' => ['required', 'string', Rule::in(OnsiteSignatures::ROLES)],
            'lock_version' => ['nullable', 'integer', 'min:0'],
            // gezeigte Fassung des Formulars (#933)
            'form_version' => ['nullable', 'string', 'max:80'],
            'method' => ['required', Rule::in(['image', 'typed'])],
            // Base64 eines PNG bis SignatureImage::MAX_BYTES (4/3) mit Präfix
            'image' => ['required_if:method,image', 'nullable', 'string', 'max:'.(int) ceil(SignatureImage::MAX_BYTES * 4 / 3 + 64)],
            'typed_name' => ['required_if:method,typed', 'nullable', 'string', 'max:100'],
        ]);
        $document = (string) $data['document'];
        abort_if($document === DocumentCodes::SPECIAL_NEEDS && ! TransitionSession::access($request)->protectedData(), 404);
        if ($document === DocumentCodes::SPECIAL_NEEDS && ! TransitionSession::specialNeedsAllowed($request)) {
            throw ValidationException::withMessages(['onsite' => 'Für die Beilage «Fördermassnahmen» brauchen Sie einen neuen Code.']);
        }
        $png = null;
        $typed = null;
        if ($data['method'] === 'image') {
            $png = $this->png((string) $data['image']);
        } else {
            $typed = trim(preg_replace('/\s+/u', ' ', (string) $data['typed_name']) ?? '');
            if (mb_strlen($typed) < 2) {
                throw ValidationException::withMessages(['typed_name' => 'Bitte den Namen eintippen.']);
            }
        }
        $signatures->sign($student, TransitionSession::access($request), $document, (string) $data['role'], $png, $typed,
            isset($data['lock_version']) ? (int) $data['lock_version'] : null, $data['form_version'] ?? null);

        return back()->with('status', OnsiteSignatures::DONE);
    }

    /** Für die Rückseite einen neuen Code anfordern und danach zurück zum Kind (Step-up wie die Rückseite). */
    public function code(Request $request, TransitionStudent $student): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        abort_unless(TransitionSession::access($request)->protectedData(), 404);
        if (TransitionSession::specialNeedsSessionExpired($request)) {
            TransitionSession::end($request);

            return redirect('/uebertritt')->with('status', 'Für die Beilage «Fördermassnahmen» melden Sie sich bitte neu an (Link aus der E-Mail öffnen).');
        }
        $request->session()->put('url.intended', '/uebertritt/kinder/'.$student->id);

        return redirect('/uebertritt/code')->with('status', 'Für die Unterschrift auf der Beilage «Fördermassnahmen» brauchen Sie einen neuen Code. Bitte fordern Sie ihn an.');
    }

    /** Data-URL → geprüftes, neu kodiertes PNG; Fehler unter «image» (Bytes nie in der Meldung). */
    private function png(string $dataUrl): string
    {
        if (! str_starts_with($dataUrl, self::DATA_URL)) {
            throw ValidationException::withMessages(['image' => 'Das Unterschriftsbild ist kein PNG.']);
        }
        $bytes = base64_decode(substr($dataUrl, strlen(self::DATA_URL)), true);
        if (! is_string($bytes)) {
            throw ValidationException::withMessages(['image' => 'Das Unterschriftsbild ist beschädigt.']);
        }
        try {
            return SignatureImage::normalize($bytes)['png'];
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }
    }
}
