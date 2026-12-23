<?php

namespace App\Console\Commands;

use App\Access\AccessReviewNotice;
use App\Access\RoleSwitch;
use Illuminate\Console\Command;

/**
 * Mitteilungen zu überfälligen Zuweisungen nachholen, die nicht hinausgingen (#322, Auflage 1360), und eine Rückstellung des
 * Rollenmodells ohne Abschluss melden (Auflage 1375).
 */
final class RetryReviewNoticesCommand extends Command
{
    protected $signature = 'registry:mitteilungen-nachholen';

    protected $description = 'Nicht eingereihte Mitteilungen zu Zuweisungen nachholen, Rückstellung ohne Abschluss melden';

    public function handle(): int
    {
        ['sent' => $sent, 'open' => $open] = AccessReviewNotice::retry();
        $watched = RoleSwitch::watch();
        $this->info('Nachgeholt: '.$sent.', noch offen: '.($open + ($watched ? 0 : 1)).'.');

        return $open === 0 && $watched ? self::SUCCESS : self::FAILURE;
    }
}
