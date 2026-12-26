<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Manual\MunicipalityPeople;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Klassenlehrpersonen und Schulleitungen auf der Seite der Schulgemeinde (#596, AD48). Rechte `organizations.write` und
 * `invitations.write` (Route, Auflagen 1595, 1596); Regeln in MunicipalityPeople.
 */
class MunicipalityPeopleController extends Controller
{
    public function __construct(private readonly MunicipalityPeople $people) {}

    public function storeTeacher(Request $request, SendingMunicipality $municipality, TransitionRound $round): RedirectResponse
    {
        $person = $this->person($request);
        $existing = $this->people->createTeacher($this->user($request), $municipality, $round, ['email' => (string) $person['email']] + $person + $this->contact($request), $this->classIds($request));

        return back()->with('status', $existing
            ? 'Eine Lehrperson mit dieser Adresse war schon erfasst. Sie wurde den Klassen zugeordnet; ihre Angaben bleiben unverändert.'
            : 'Klassenlehrperson erfasst.');
    }

    public function updateTeacher(Request $request, SendingMunicipality $municipality, string $teacher): RedirectResponse
    {
        $current = $this->people->findTeacher($municipality, $teacher);
        // Angaben anderer Schulgemeinden sind hier nicht änderbar, darum auch nicht zu prüfen
        $data = $this->people->isOwn($municipality, $current) ? $this->person($request, $current) + $this->contact($request, $current) : null;
        $this->people->updateTeacher($this->user($request), $municipality, $teacher, $data, $this->classIds($request), $request->input('lock_version'));

        return back()->with('status', 'Klassenlehrperson gespeichert.');
    }

    public function destroyTeacher(Request $request, SendingMunicipality $municipality, string $teacher): RedirectResponse
    {
        $this->people->deleteTeacher($this->user($request), $municipality, $teacher);

        return back()->with('status', 'Klassenlehrperson gelöscht.');
    }

    public function storeHead(Request $request, SendingMunicipality $municipality, TransitionRound $round): RedirectResponse
    {
        $person = $this->person($request);
        $this->people->createHead($this->user($request), $municipality, $round, $this->schoolId($request), ['email' => (string) $person['email']] + $person);

        return back()->with('status', 'Schulleitung erfasst.');
    }

    public function updateHead(Request $request, SendingMunicipality $municipality, string $head): RedirectResponse
    {
        $person = $this->person($request);
        $this->people->updateHead($this->user($request), $municipality, $head, $this->schoolId($request), ['email' => (string) $person['email']] + $person, $request->input('lock_version'));

        return back()->with('status', 'Schulleitung gespeichert.');
    }

    public function destroyHead(Request $request, SendingMunicipality $municipality, string $head): RedirectResponse
    {
        $this->people->deleteHead($this->user($request), $municipality, $head);

        return back()->with('status', 'Schulleitung gelöscht.');
    }

    /**
     * Unveränderte Werte eines Imports gelten auch dann, wenn sie der strengeren Prüfung nicht entsprechen.
     *
     * @return array{given_name: string, family_name: string, email: string|null}
     */
    private function person(Request $request, ?TransitionTeacher $current = null): array
    {
        $this->trim($request, ['given_name', 'family_name', 'email']);
        $data = $request->validate([
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['required', 'string', 'max:100'],
            'email' => [$current === null ? 'required' : 'nullable', 'string', 'max:254', Rule::when($current === null || $request->input('email') !== $current->email, ['email:rfc,filter'])],
        ], [
            'given_name.required' => 'Bitte den Vornamen angeben.',
            'family_name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
        ]);

        return ['given_name' => (string) $data['given_name'], 'family_name' => (string) $data['family_name'], 'email' => self::nullable($data['email'] ?? null)];
    }

    /** @return array{phone: string|null, note: string|null} */
    private function contact(Request $request, ?TransitionTeacher $current = null): array
    {
        $this->trim($request, ['phone', 'note']);
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40', Rule::when($current === null || $request->input('phone') !== $current->phone, ['regex:/^[0-9 +()\/.\-]{3,40}$/'])],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'phone.regex' => 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.',
            'note.max' => 'Die Notiz ist zu lang (höchstens 200 Zeichen).',
        ]);

        return ['phone' => self::nullable($data['phone'] ?? null), 'note' => self::nullable($data['note'] ?? null)];
    }

    /** @return list<string> */
    private function classIds(Request $request): array
    {
        $data = $request->validate(['class_ids' => ['present', 'array', 'max:50'], 'class_ids.*' => ['string', 'uuid']]);

        return array_values(array_unique(array_map(strval(...), (array) $data['class_ids'])));
    }

    private function schoolId(Request $request): string
    {
        $data = $request->validate(['school_id' => ['required', 'string', 'uuid']], [
            'school_id.required' => 'Bitte ein Schulhaus wählen.',
            'school_id.uuid' => 'Bitte ein Schulhaus wählen.',
        ]);

        return (string) $data['school_id'];
    }

    /** @param  list<string>  $fields */
    private function trim(Request $request, array $fields): void
    {
        $request->merge(array_map(fn (mixed $v): mixed => is_string($v) ? trim($v) : $v, $request->only($fields)));
    }

    private static function nullable(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
