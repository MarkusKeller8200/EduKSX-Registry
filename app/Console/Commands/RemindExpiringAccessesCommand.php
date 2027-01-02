<?php

namespace App\Console\Commands;

use App\Mail\ExpiringAccessesMail;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionHandovers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Vierzehn Tage vor dem Ende eines Zugangs ohne Organisation die Schulverwaltung erinnern (#1045, KONZEPT-IDENT UT17): einmal je Zugang, an die
 * Funktionsadresse, nur mit der Anzahl. Nicht, wenn der Übertritt am selben Tag ohnehin endet.
 */
class RemindExpiringAccessesCommand extends Command
{
    public const DAYS = 14;

    protected $signature = 'registry:uebertritt-zugaenge-erinnern';

    protected $description = 'Schulverwaltung an bald endende Zugänge im Übertritt erinnern';

    public function handle(): int
    {
        $office = RegistrySettings::officeEmail();
        $count = DB::transaction(function () use ($office): int {
            $due = [];
            foreach (TransitionScope::query()->where('state', TransitionScope::OPEN)->with('round')->orderBy('id')->get() as $scope) {
                $round = $scope->round;
                if (! $round instanceof TransitionRound) {
                    continue;
                }
                $before = min(today()->addDays(self::DAYS + 1)->toDateString(), TransitionHandovers::lastDay($round));
                foreach ([
                    TransitionLeadBinding::query()->whereIn('transition_scope_municipality_id', TransitionScopeMunicipality::query()->where('transition_scope_id', $scope->id)->select('id')),
                    TransitionAssignmentBinding::query()->whereIn('transition_scope_class_id', TransitionScopeClass::query()->where('transition_scope_id', $scope->id)->select('id')),
                ] as $query) {
                    array_push($due, ...$query->where('anchored', false)->whereNull('renewal_reminded_at')->where('ends_on', '>=', today()->toDateString())->where('ends_on', '<', $before)->orderBy('id')->lockForUpdate()->get()->all());
                }
            }
            if ($due !== [] && $office !== '') {
                foreach ($due as $binding) {
                    $binding->forceFill(['renewal_reminded_at' => now()])->save();
                }
                Mail::to($office)->queue((new ExpiringAccessesMail(count($due), route('verwaltung.uebertritt-zugaenge.index')))->afterCommit());
            }

            return count($due);
        });
        if ($count > 0 && $office === '') {
            $this->error("Zugänge, die bald enden: {$count}. Die Funktionsadresse der Schulverwaltung fehlt (Administration › Einstellungen).");

            return self::FAILURE;
        }
        $this->info("Zugänge, die bald enden: {$count}");

        return self::SUCCESS;
    }
}
