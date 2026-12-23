<?php

namespace App\Console\Commands;

use App\Access\AuditHoldArea;
use App\Access\RoleModel;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Erste Person für die Zuweisungen zum Halt im Sicherheitsprotokoll setzen (#415): prüft zuerst das Konto und ruft dann
 * `eduksx:erster-admin` auf. Der Befehl des Core kennt die Konten der Registry nicht; eine falsche Kennung würde die
 * Einrichtung dauerhaft blockieren.
 */
final class SetUpAuditHoldCommand extends Command
{
    protected $signature = 'registry:halt-einrichten {kennung : Kennung des Kontos (UUID)} {--auftrag= : Geschäftsnummer des schriftlichen Auftrags der Schule}';

    protected $description = 'Erste Person setzen, die die Rollen für den Halt im Sicherheitsprotokoll vergibt';

    public function handle(): int
    {
        if (($problem = RoleModel::baselineProblem()) !== null) {
            $this->error($problem);

            return self::FAILURE;
        }
        $id = (string) $this->argument('kennung');
        $user = Str::isUuid($id) ? User::query()->find(strtolower($id)) : null;
        if (! $user instanceof User || ! AuditHoldArea::eligible($user)) {
            $this->error('Zu dieser Kennung gibt es kein aktives Konto der Verwaltung.');

            return self::FAILURE;
        }

        return $this->call('eduksx:erster-admin', [
            'organisation' => Organization::id(), 'konto' => $user->id, '--auftrag' => $this->option('auftrag'),
        ]);
    }
}
