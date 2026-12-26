<?php

namespace Tests\Concerns;

use App\Models\TransitionRound;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\RoundSchedule;
use EduKSX\Core\Mail\MailConnection;
use Illuminate\Support\Carbon;

/** Planung vollständig erfassen und bestätigen (#571), damit sich eine Einschulung eröffnen lässt. Erfundene Angaben. */
trait ConfirmsPlanning
{
    protected function verifiedMailConnection(): MailConnection
    {
        $connection = MailConnection::query()->where('is_default', true)->first()
            ?? MailConnection::query()->forceCreate(['name' => 'Schulserver', 'provider' => 'log', 'from_address' => 'absender@schule.example', 'is_default' => true]);
        $connection->forceFill(['verified_at' => Carbon::now()])->save();

        return $connection;
    }

    /** Alle nötigen Termine, beide Personen und eine geprüfte Mail-Verbindung; ohne zu bestätigen. */
    protected function preparePlanning(TransitionRound $round): User
    {
        $person = User::factory()->role('admin')->withTwoFactor()->create();
        $defaults = RegistrySettings::roundDefaults($round->school_year_start);
        $values = ['administration_contact_id' => $person->id, 'technology_contact_id' => $person->id];
        $position = 0;
        foreach ([...RoundSchedule::FIELDS, ...RoundSchedule::DEADLINES] as $field => $label) {
            if (! in_array($field, RoundSchedule::OPTIONAL, true) && $round->getAttribute($field) === null) {
                $values[$field] = $defaults[$field] ?? Carbon::create($round->school_year_start, 1, 5)->addDays($position++)->toDateString();
            }
        }
        $round->forceFill($values)->save();
        $this->verifiedMailConnection();

        return $person;
    }

    protected function confirmPlanning(TransitionRound $round): User
    {
        $person = $this->preparePlanning($round);
        foreach (PlanningChecklist::evaluate($round) as $point) {
            PlanningChecklist::confirm($round, $point['key'], $person, (string) $point['fingerprint']);
        }

        return $person;
    }
}
