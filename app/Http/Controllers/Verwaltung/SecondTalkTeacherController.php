<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionRound;
use App\Transition\Division;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkTeachers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Lehrpersonen der Sek für Zweitgespräche (#216, U52): Liste je Einschulung, erfassen, ändern, entfernen. Recht
 * second_talk_teachers.write (Schulleitung, Administration). Ohne Anzahl zugeteilter Gespräche (Auflage 683: verriete
 * ZE2-Fälle ohne read_sensitive). Abgeschlossene Einschulung: nur lesen. Die Seite zeigt SecondTalkController.
 *
 * @phpstan-import-type TeacherData from SecondTalkTeachers
 */
class SecondTalkTeacherController extends Controller
{
    /** Frühere eigene Seite; führt zum Register «Lehrpersonen» (#702). */
    public function index(TransitionRound $round): RedirectResponse
    {
        return redirect(SecondTalkController::url($round, 'lehrpersonen'));
    }

    /** @return list<array<string, mixed>> Liste für das Register «Lehrpersonen», ohne Anzahl Gespräche (Auflage 683) */
    public static function rows(TransitionRound $round): array
    {
        return array_values(SecondTalkTeachers::of($round)->map(fn (SecondTalkTeacher $t): array => [
            'id' => $t->id,
            'name' => $t->name,
            'email' => $t->email,
            'phone' => $t->phone,
            'availability' => $t->availability,
            'house_id' => $t->secondary_school_house_id,
            'house' => $t->house?->name,
            'divisions' => $t->divisionValues(),
            'takes_first_class' => $t->takes_first_class,
            'joins_location_talks' => $t->joins_location_talks,
            'lock_version' => $t->lock_version,
        ])->all());
    }

    public function store(Request $request, TransitionRound $round, SecondTalkTeachers $teachers): RedirectResponse
    {
        $teachers->add($round, $this->validated($request));

        return back()->with('status', 'Lehrperson erfasst.');
    }

    public function update(Request $request, SecondTalkTeacher $teacher, SecondTalkTeachers $teachers): RedirectResponse
    {
        $version = $request->validate(['lock_version' => ['required', 'integer', 'min:0']])['lock_version'];
        $teachers->update($teacher, $this->validated($request), (int) $version);

        return back()->with('status', 'Lehrperson geändert.');
    }

    public function destroy(Request $request, SecondTalkTeacher $teacher, SecondTalkTeachers $teachers): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);
        $teachers->remove($teacher, (int) $data['lock_version']);

        return back()->with('status', 'Lehrperson entfernt. Bestehende Planungen bleiben unverändert.');
    }

    /** @return TeacherData */
    private function validated(Request $request): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => trim((string) $request->input('email')),
            'phone' => self::blankToNull($request->input('phone')),
            'availability' => self::blankToNull($request->input('availability')),
        ]);
        $data = $request->validate([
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
            // Angaben für die Zuteilung, optional (#702, Auflage 1912)
            'secondary_school_house_id' => ['nullable', 'uuid', Rule::in(SecondarySchoolHouse::query()->pluck('id')->all())],
            'divisions' => ['nullable', 'array'],
            'divisions.*' => [Rule::enum(Division::class)],
            'takes_first_class' => ['nullable', 'boolean'],
            // auch für Standortgespräche (#744, Auflage 2072)
            'joins_location_talks' => ['nullable', 'boolean'],
        ], [
            'secondary_school_house_id.in' => 'Bitte ein Schulhaus aus der Liste wählen.',
            'phone.regex' => 'Bitte eine Telefonnummer mit Ziffern eintragen (z. B. 044 000 00 00).',
            'name.required' => 'Bitte den Namen eintragen.',
            'email.required' => 'Bitte die E-Mail-Adresse eintragen.',
        ]);

        $divisions = array_values(array_unique($data['divisions'] ?? []));
        sort($divisions);

        return [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'availability' => $data['availability'] ?? null,
            'secondary_school_house_id' => $data['secondary_school_house_id'] ?? null,
            'divisions' => $divisions === [] ? null : implode(',', $divisions),
            'takes_first_class' => (bool) ($data['takes_first_class'] ?? false),
            'joins_location_talks' => (bool) ($data['joins_location_talks'] ?? false),
        ];
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
