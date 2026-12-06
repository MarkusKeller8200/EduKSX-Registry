<?php

namespace App\Providers;

use App\Data\RegistryDataClasses;
use App\Models\User;
use App\Testing\TestMode;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Data\DataClasses;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Datenklasse je Spalte (DB-Standard B2): Historie, Export und Löschung
        DataClasses::define(RegistryDataClasses::map());

        // Rechte aus config/eduksx.php (access); Rollen der lokalen Konten aus der Spalte users.role
        Abilities::registerGates(fn (mixed $user): array => $user instanceof User ? $user->roleNames() : []);

        // Testmodus (KONZEPT-ADMIN AD23, nur dev): nie in Produktion (Auflage 115); Mails nur an die reservierte
        // Domain und mit «[Test]» im Betreff (Auflage 114) – schon mit gesetztem Schalter, auch ohne Markierung der
        // Datenbank als Testinstanz (Auflage 116; beim Start ohne Datenbankzugriff)
        TestMode::assertNotInProduction();
        if (TestMode::configured()) {
            Mail::alwaysTo('postfach@'.TestMode::PERSONA_DOMAIN);
            Event::listen(function (MessageSending $event): void {
                $subject = (string) $event->message->getSubject();
                if (! str_starts_with($subject, '[Test] ')) {
                    $event->message->subject('[Test] '.$subject);
                }
            });
        }
    }
}
