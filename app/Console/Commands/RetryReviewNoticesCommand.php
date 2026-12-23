<?php

namespace App\Console\Commands;

use App\Access\AccessReviewNotice;
use Illuminate\Console\Command;

/** Mitteilungen zu überfälligen Zuweisungen nachholen, die nicht hinausgingen (#322, Auflage 1360). */
final class RetryReviewNoticesCommand extends Command
{
    protected $signature = 'registry:mitteilungen-nachholen';

    protected $description = 'Nicht eingereihte Mitteilungen zu überfälligen Zuweisungen nachholen';

    public function handle(): int
    {
        ['sent' => $sent, 'open' => $open] = AccessReviewNotice::retry();
        $this->info('Nachgeholt: '.$sent.', noch offen: '.$open.'.');

        return $open === 0 ? self::SUCCESS : self::FAILURE;
    }
}
