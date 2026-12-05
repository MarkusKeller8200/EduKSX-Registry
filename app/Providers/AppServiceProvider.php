<?php

namespace App\Providers;

use App\Data\RegistryDataClasses;
use App\Models\User;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Data\DataClasses;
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
    }
}
