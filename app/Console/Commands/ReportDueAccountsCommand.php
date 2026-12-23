<?php

namespace App\Console\Commands;

use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\RoleRequests;
use App\Mail\DueAccountsMail;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Der Schule wöchentlich melden, wie viele Konten neu gesperrt sind (#432 O2) und bei wie vielen die Löschung zu prüfen ist
 * (R12, Auflage 1313). An die Funktionsadresse der Schulleitung, nur mit Zahlen. Ein offener Antrag auf Löschung zählt nicht;
 * ein behaltenes Konto zählt, bis es jemand entsperrt oder löscht.
 */
class ReportDueAccountsCommand extends Command
{
    protected $signature = 'registry:faellige-konten-melden';

    protected $description = 'Schulleitung wöchentlich über neu gesperrte Konten und fällige Löschungen informieren';

    public function handle(): int
    {
        $locked = AccountRights::staffAccounts()->where('organization_id', Organization::id())->whereNotNull('disabled_at')->get();
        $new = $locked->filter(fn (User $user): bool => $user->disabled_at?->gt(now()->subWeek()) ?? false)->count();
        $due = $locked->filter(fn (User $user): bool => AccountErasure::isDue($user) && ! AccountErasure::isRequested($user))->count();
        if ($new + $due === 0) {
            $this->info('Keine neu gesperrten oder fälligen Konten.');

            return self::SUCCESS;
        }
        $address = RoleRequests::schoolHeadAddress();
        if ($address === null) {
            $this->error('Neu gesperrt: '.$new.', zu prüfen: '.$due.'. Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen).');

            return self::FAILURE;
        }
        Mail::to($address)->queue(new DueAccountsMail($new, $due));
        $this->info('Gemeldet: neu gesperrt '.$new.', zu prüfen '.$due);

        return self::SUCCESS;
    }
}
