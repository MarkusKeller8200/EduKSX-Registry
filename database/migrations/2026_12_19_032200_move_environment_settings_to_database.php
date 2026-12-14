<?php

use App\Access\AccountAdministration;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
| Umgebungsvariablen in die Oberfläche (#320, Entscheid Markus 14.12.2026: «sonst gibt das ein Durcheinander»): die
| Werte, die bisher in der Umgebung standen, gehen einmalig in Administration › Einstellungen, damit nach dem Update
| nichts verloren geht. Nur wenn die Variable gesetzt ist und die Einstellung noch nicht in der Administration
| geändert wurde; ungültige Werte überspringt die Migration. Über den Baustein Settings, also mit Eintrag in der
| Historie (data_changes). Je Variable eine Zeile im Log, ohne Wert (Auflage 1214): erst danach die Variablen aus der
| .env des Servers entfernen. Ohne Prozess-Umgebung (Konfiguration zwischengespeichert, .env nicht geladen) liest die
| Migration die Datei .env selbst.
| REGISTRY_TEACHER_EMAIL_DOMAINS galt bisher für alle Klassenlehrpersonen und die Sek-Lehrpersonen: Die Liste geht an
| die Domains der Sek-Lehrpersonen und an jede Gemeinde ohne eigene Domain (sonst erhielten deren Klassenlehrpersonen
| keine Mitteilungen mehr); die Sek räumt danach je Gemeinde auf (Verwaltung › Schulen).
| Schlüssel bewusst als Text, damit spätere Umbenennungen im Code diese Migration nicht ändern. Kein down(): die Werte
| bleiben in den Einstellungen.
*/
return new class extends Migration
{
    /** Umgebungsvariable → Einstellung */
    private const MOVES = [
        'REGISTRY_ALLOWED_EMAIL_DOMAINS' => 'accounts.allowed_domains',
        'REGISTRY_TEACHER_EMAIL_DOMAINS' => 'teacher_email.secondary_domains',
        'REGISTRY_OFFICE_EMAIL' => 'notifications.office_email',
        'REGISTRY_SCHOOL_HEAD_EMAIL' => 'notifications.school_head_email',
        'REGISTRY_SCHOOL_NAME' => 'school.name',
        'REGISTRY_SCHOOL_OFFICE' => 'school.office',
        'REGISTRY_SCHOOL_STREET' => 'school.street',
        'REGISTRY_SCHOOL_LOCALITY' => 'school.locality',
        'REGISTRY_SCHOOL_PHONE' => 'school.phone',
        'REGISTRY_SCHOOL_EMAIL' => 'school.email',
        'REGISTRY_SCHOOL_WEBSITE' => 'school.website',
        'REGISTRY_SCHOOL_FORM' => 'school_form.enabled',
        'REGISTRY_SPECIAL_NEEDS_PAGE' => 'special_needs.enabled',
    ];

    public function up(): void
    {
        $settings = app(Settings::class);
        $settings->flush();
        $file = null;
        foreach (self::MOVES as $variable => $key) {
            $value = Env::get($variable);
            if ($value === null) {
                $file ??= $this->dotenv();
                $value = $file[$variable] ?? null;
            }
            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }
            $value = is_string($value) ? trim($value) : $value;
            if ($variable === 'REGISTRY_TEACHER_EMAIL_DOMAINS') {
                $this->municipalities((string) $value);
            }
            if ($settings->source($key)->value !== 'default') {
                Log::info('Umgebungsvariable nicht übernommen, Einstellung schon gesetzt (#320).', ['variable' => $variable]);

                continue;
            }
            try {
                $settings->set([$key => $value]);
                Log::info('Umgebungsvariable in die Einstellungen übernommen (#320).', ['variable' => $variable]);
            } catch (Throwable $e) {
                Log::warning('Umgebungsvariable nicht übernommen, Wert ungültig (#320).', ['variable' => $variable, 'exception' => $e::class]);
            }
        }
    }

    /** Gemeinden ohne eigene Domain, Domain und Funktionsadresse (ohne Freemail) erhalten die bisherige Liste. */
    private function municipalities(string $list): void
    {
        $domains = array_values(array_unique(array_filter(array_map(
            fn (string $d): string => strtolower(trim($d)),
            preg_split('/[\s,;]+/', $list) ?: [],
        ), fn (string $d): bool => preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d) === 1 && ! in_array($d, AccountAdministration::FREEMAIL_DOMAINS, true))));
        if ($domains === []) {
            return;
        }
        DB::table('sending_municipalities')->whereNull('teacher_email_domains')->orderBy('id')
            ->get(['id', 'domain', 'contact_email'])
            ->each(function (object $row) use ($domains): void {
                $contact = strtolower(trim(substr(strrchr((string) $row->contact_email, '@') ?: '', 1)));
                $own = ($row->domain !== null && $row->domain !== '') || ($contact !== '' && ! in_array($contact, AccountAdministration::FREEMAIL_DOMAINS, true));
                if (! $own) {
                    DB::table('sending_municipalities')->where('id', $row->id)->update(['teacher_email_domains' => implode(',', $domains)]);
                    Log::info('Domains der Lehrpersonen aus REGISTRY_TEACHER_EMAIL_DOMAINS übernommen (#320).', ['municipality_id' => $row->id]);
                }
            });
    }

    /** @return array<string, string|null> Werte der Datei .env, wenn sie nicht geladen ist */
    private function dotenv(): array
    {
        $path = base_path('.env');
        if (! is_readable($path)) {
            return [];
        }
        try {
            return Dotenv\Dotenv::parse((string) file_get_contents($path));
        } catch (Throwable) {
            return [];
        }
    }
};
