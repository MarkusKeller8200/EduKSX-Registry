<?php

namespace App\Console\Commands;

use App\Access\Ident\IdentConversion;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentRoles;
use App\Models\RoleRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use LogicException;

/**
 * Konto, das bei der ersten Anmeldung über EduKSX-Ident entstanden ist, auf Passwort und eigenen zweiten Faktor umstellen (#432,
 * Plan C2 N7), z. B. wenn die Person den Zugang bei Ident verloren hat. Nur mit schriftlichem Auftrag der Schule, die die
 * Identität geprüft hat. Erneut ausführen sendet die Einladung neu.
 */
class ConvertIdentAccountCommand extends Command
{
    protected $signature = 'registry:ident-konto-umstellen
        {email : E-Mail-Adresse des Kontos}
        {--neue-adresse= : Neue dienstliche E-Mail-Adresse, falls die bisherige nicht mehr gilt}
        {--auftrag= : Referenz des schriftlichen Auftrags (Pflicht)}
        {--person= : E-Mail-Adresse der Person der Schule, die den Auftrag erteilt (Pflicht)}';

    protected $description = 'Konto aus EduKSX-Ident auf Passwort und eigenen zweiten Faktor umstellen';

    public function handle(): int
    {
        $mandate = $this->text('auftrag');
        if (mb_strlen($mandate) < 3 || preg_match(RoleRequest::REFERENCE_PATTERN, $mandate) !== 1) {
            return $this->refuse('--auftrag mit der Geschäfts- oder Beschlussnummer angeben (Buchstaben, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.');
        }
        $user = User::query()->personal()->where('email', Str::lower(trim((string) $this->argument('email'))))->first();
        if (! $user instanceof User) {
            return $this->refuse('Kein Konto mit dieser Adresse.');
        }
        $person = IdentLinks::mandators($user)->where('email', Str::lower($this->text('person')))->first();
        if (! $person instanceof User) {
            return $this->refuse('--person mit der E-Mail-Adresse eines anderen, aktiven Kontos der Verwaltung Sek angeben: die Person, die den Auftrag erteilt. Sie gibt eine neue Verknüpfung nicht frei.');
        }
        $newEmail = Str::lower($this->text('neue-adresse'));
        if ($newEmail === $user->email) {
            $newEmail = '';
        }
        try {
            IdentConversion::run($user, $person, $newEmail !== '' ? $newEmail : null, 'registry:ident-konto-umstellen, Auftrag '.$mandate);
        } catch (LogicException $e) {
            return $this->refuse($e->getMessage());
        }
        $this->info('Umgestellt. Die Person erhält eine Einladung zum Setzen des Passworts; danach richtet sie den zweiten Faktor ein.');
        if (IdentRoles::leads()) {
            $this->warn('EduKSX-Ident führt die Schule: Bis das Konto neu verknüpft ist, hat es keine Rechte. Die Verknüpfung gibt vorher eine andere Person als die beauftragende frei.');
        }

        return self::SUCCESS;
    }

    private function text(string $option): string
    {
        $value = $this->option($option);

        return is_string($value) ? trim($value) : '';
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
