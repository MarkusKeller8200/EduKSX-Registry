<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionRound;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkTeachers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lehrpersonen der Sek für Zweitgespräche (#216, U52): Liste je Einschulung, erfassen, ändern, entfernen. Recht
 * second_talk_teachers.write (Schulleitung, Administration). Ohne Anzahl zugeteilter Gespräche (Auflage 683: verriete
 * ZE2-Fälle ohne read_sensitive). Abgeschlossene Einschulung: nur lesen.
 */
class SecondTalkTeacherController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        return Inertia::render('verwaltung/runden/ze2-lehrpersonen', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'teachers' => SecondTalkTeachers::of($round)->map(fn (SecondTalkTeacher $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'email' => $t->email,
                'phone' => $t->phone,
                'availability' => $t->availability,
                'lock_version' => $t->lock_version,
            ])->values()->all(),
            'allowed_domains' => SecondTalkPlanning::allowedDomains(),
        ]);
    }

    public function store(Request $request, TransitionRound $round, SecondTalkTeachers $teachers): RedirectResponse
    {
        $data = $this->validated($request, false);
        $teachers->add($round, $data['name'], $data['email'], $data['phone'], $data['availability']);

        return back()->with('status', 'Lehrperson erfasst.');
    }

    public function update(Request $request, SecondTalkTeacher $teacher, SecondTalkTeachers $teachers): RedirectResponse
    {
        $data = $this->validated($request, true);
        $teachers->update($teacher, $data['name'], $data['email'], (int) ($data['lock_version'] ?? 0), $data['phone'], $data['availability']);

        return back()->with('status', 'Lehrperson geändert.');
    }

    public function destroy(Request $request, SecondTalkTeacher $teacher, SecondTalkTeachers $teachers): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $teachers->remove($teacher, (int) $data['lock_version']);

        return back()->with('status', 'Lehrperson entfernt. Bestehende Planungen bleiben unverändert.');
    }

    /** @return array{name: string, email: string, phone: string|null, availability: string|null, lock_version?: int} */
    private function validated(Request $request, bool $withVersion): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => trim((string) $request->input('email')),
            'phone' => self::blankToNull($request->input('phone')),
            'availability' => self::blankToNull($request->input('availability')),
        ]);
        /** @var array{name: string, email: string, phone: string|null, availability: string|null, lock_version?: int} $data */
        $data = $request->validate([
            'lock_version' => $withVersion ? ['required', 'integer', 'min:0'] : ['prohibited'],
            'name' => ['required', 'string', 'max:200'],
            'email' => [
                'required', 'string', 'email', 'max:254',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! SecondTalkPlanning::allowsSecondaryEmail((string) $value)) {
                        $allowed = SecondTalkPlanning::allowedDomains();
                        $fail($allowed === []
                            ? 'Für Lehrpersonen ist noch keine Domain freigegeben. Bitte die Administration informieren.'
                            : 'Nur Adressen der Schule. Erlaubt: '.implode(', ', $allowed).'.');
                    }
                },
            ],
            // dienstliche Telefonnummer, optional (#222): mindestens 6 Ziffern; Leerzeichen, +, Klammern, Bindestrich, Schrägstrich
            'phone' => ['nullable', 'string', 'max:'.SecondTalkTeacher::MAX_PHONE, 'regex:/^\+?(?:[ ()\/-]*\d){6,}[ ()\/-]*$/'],
            // Erreichbarkeit als Freitext, optional (#222, Auflage 705)
            'availability' => ['nullable', 'string', 'max:'.SecondTalkTeacher::MAX_AVAILABILITY],
        ], [
            'phone.regex' => 'Bitte eine Telefonnummer mit Ziffern eintragen (z. B. 044 000 00 00).',
            'name.required' => 'Bitte den Namen eintragen.',
            'email.required' => 'Bitte die E-Mail-Adresse eintragen.',
        ]);

        $data['phone'] ??= null;
        $data['availability'] ??= null;

        return $data;
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
