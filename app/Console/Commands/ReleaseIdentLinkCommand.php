<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Models\RoleRequest;
use App\Models\User;
use EduKSX\Core\Access\LinkManagement;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Neue Verknüpfung mit EduKSX-Ident freigeben, für geschützte Konten (#442): Sie lassen sich in der Administration nicht
 * freigeben, wie schon das Zurücksetzen (registry:konto-anlegen). Dazu für Konten, die eine Person der Administration geändert hat (1442); der Auftrag stammt dann
 * von einer anderen Person. Immer mit Auftragsreferenz; sie steht im Protokoll.
 */
class ReleaseIdentLinkCommand extends Command
{
    protected $signature = 'registry:ident-freigeben
        {email : Dienstliche E-Mail-Adresse des Kontos}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht)}';

    protected $description = 'Neue Verknüpfung eines geschützten oder von der Administration geänderten Kontos mit EduKSX-Ident befristet freigeben';

    public function handle(): int
    {
        $mandate = trim((string) $this->option('auftrag'));
        if (mb_strlen($mandate) < 3 || preg_match(RoleRequest::REFERENCE_PATTERN, $mandate) !== 1) {
            return $this->refuse('--auftrag mit der Geschäfts- oder Beschlussnummer angeben (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.');
        }
        if (! IdentLogin::enabled()) {
            return $this->refuse('Die Anmeldung mit EduKSX-Ident ist ausgeschaltet.');
        }
        $user = User::query()->personal()->where('email', Str::lower(trim((string) $this->argument('email'))))->first();
        if (! $user instanceof User) {
            return $this->refuse('Kein Konto mit dieser Adresse.');
        }
        // Hat eine Person der Administration das Konto geändert, gibt sie nicht selbst frei (VK14). Gibt es keine zweite, bleibt dieser Weg.
        if (! $user->hasProtectedRights() && ! IdentLinks::changedByOther($user)) {
            return $this->refuse('Dieses Konto ist nicht geschützt. Bitte unter Administration › Benutzer freigeben.');
        }
        if (IdentLinks::changedByOther($user)) {
            $this->warn('Eine Person der Administration hat dieses Konto geändert. Der Auftrag muss von einer anderen Person stammen.');
        }
        if ($user->ident_held === IdentHeld::DELETE) {
            return $this->refuse('EduKSX-Ident hat dieses Konto als gelöscht gemeldet. Zuerst entscheidet die Schule in der Administration, ob es bleibt.');
        }
        if (! $user->isActive()) {
            return $this->refuse('Das Konto ist gesperrt.');
        }
        if (! IdentLinks::releaseByCommand($user, 'registry:ident-freigeben, Auftrag '.$mandate)) {
            return $this->refuse('Für dieses Konto ist nichts gesperrt.');
        }
        $this->info('Freigegeben für '.LinkManagement::RELEASE_DAYS.' Tage. Die Person ist benachrichtigt.');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
