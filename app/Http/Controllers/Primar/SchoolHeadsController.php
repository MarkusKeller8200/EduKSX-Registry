<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Manual\ManualEntry;
use App\Transition\Manual\MunicipalityPeople;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Schulleitungen je Primarschulhaus, erfasst durch die Primar-Verwaltung auf «Schulhäuser und Klassen» (Schlusstest, erweitert
 * Auflage 1595): dieselben Angaben und Regeln wie bei der Verwaltung Sek (MunicipalityPeople), nur eigene Schulgemeinde und nur bei
 * offener Lieferung. Kein Konto, kein Zugang.
 */
class SchoolHeadsController extends Controller
{
    public function __construct(private readonly ManualEntry $entry, private readonly MunicipalityPeople $people) {}

    public function store(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);   // zuerst das Recht, dann die Eingaben
        $data = $this->person($request);
        $this->entry->write($user, $delivery, fn (MunicipalityDelivery $delivery) => $this->people
            ->createHead($user, $delivery->municipality, $round, $request->string('school_id')->toString(), $data));

        return back()->with('status', 'Schulleitung erfasst.');
    }

    public function update(Request $request, TransitionRound $round, string $head): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $this->people->assertHeadOfRound($delivery->municipality, $head, $round->id);
        $data = $this->person($request);
        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($user, $round, $head, $data, $request): void {
            $this->people->assertHeadOfRound($delivery->municipality, $head, $round->id);
            $this->people->updateHead($user, $delivery->municipality, $head, $request->string('school_id')->toString(), $data, $request->input('lock_version'));
        });

        return back()->with('status', 'Schulleitung gespeichert.');
    }

    public function destroy(Request $request, TransitionRound $round, string $head): RedirectResponse
    {
        $user = $this->user($request);
        $this->entry->write($user, ManualEntry::delivery($user, $round), function (MunicipalityDelivery $delivery) use ($user, $round, $head): void {
            $this->people->assertHeadOfRound($delivery->municipality, $head, $round->id);
            $this->people->deleteHead($user, $delivery->municipality, $head);
        });

        return back()->with('status', 'Schulleitung gelöscht.');
    }

    /** @return array{given_name: string, family_name: string, email: string} */
    private function person(Request $request): array
    {
        $request->merge(array_map(fn (mixed $v): mixed => is_string($v) ? trim($v) : $v, $request->only(['given_name', 'family_name', 'email'])));
        $data = $request->validate([
            'school_id' => ['required', 'uuid'],
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'max:254', 'email:rfc,filter'],
        ], [
            'school_id.required' => 'Bitte das Schulhaus wählen.',
            'given_name.required' => 'Bitte den Vornamen angeben.',
            'family_name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
        ]);

        return ['given_name' => (string) $data['given_name'], 'family_name' => (string) $data['family_name'], 'email' => (string) $data['email']];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
