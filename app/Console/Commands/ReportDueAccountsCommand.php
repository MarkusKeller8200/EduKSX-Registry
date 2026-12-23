<?php

namespace App\Console\Commands;

use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\Ident\IdentAbsence;
use App\Access\RoleRequests;
use App\Mail\DueAccountsMail;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Der Schule wöchentlich melden, wie viele Konten neu gesperrt sind (#432 O2) und bei wie vielen die Löschung zu prüfen ist
 * (R12, Auflage 1313). An die Funktionsadresse der Schulleitung, nur mit Zahlen. Ein offener Antrag auf Löschung zählt nicht;
 * ein behaltenes Konto zählt erst wieder nach AccountErasure::KEPT_MONTHS, dann als überfällig, bis die Schule neu entscheidet. Überfällig: Konten aus Ident, 90 Tage nach dem Beginn von Ruhen oder Sperre (N14).
 */
class ReportDueAccountsCommand extends Command
{
    protected $signature = 'registry:faellige-konten-melden';

    protected $description = 'Schulleitung wöchentlich über neu gesperrte Konten und fällige Löschungen informieren';

    public function handle(): int
    {
        $locked = AccountRights::staffAccounts()->where('organization_id', Organization::id())->whereNotNull('disabled_at')->get();
        $new = $locked->filter(fn (User $user): bool => $user->disabled_at?->gt(now()->subWeek()) ?? false)->count();
        $due = $locked->filter(fn (User $user): bool => AccountErasure::isDue($user) && ! AccountErasure::isRequested($user) && ! AccountErasure::isKept($user))->count();
        $overdue = $locked->filter(AccountErasure::isOverdue(...))->count() + IdentAbsence::overdue();
        if ($new + $due + $overdue === 0) {
            $this->info('Keine neu gesperrten oder fälligen Konten.');

            return self::SUCCESS;
        }
        $address = RoleRequests::schoolHeadAddress();
        if ($address === null) {
            $this->error('Neu gesperrt: '.$new.', zu prüfen: '.$due.', überfällig: '.$overdue.'. Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen).');

            return self::FAILURE;
        }
        Mail::to($address)->queue(new DueAccountsMail($new, $due, $overdue));
        $this->info('Gemeldet: neu gesperrt '.$new.', zu prüfen '.$due.', überfällig '.$overdue);

        return self::SUCCESS;
    }
}
