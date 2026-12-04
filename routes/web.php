<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Verwaltung\ImportController;
use App\Http\Controllers\Verwaltung\TransitionRoundController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('start', [
    'version' => trim((string) File::get(base_path('VERSION'))),
]))->name('start');

// API-Beschreibung für den Steckbrief (manifest.urls.openapi); öffentlich, ohne Personendaten
Route::get('/openapi/registry-v1.json', fn () => response(File::get(base_path('openapi/registry-v1.json')), 200, [
    'Content-Type' => 'application/json',
]))->name('openapi');

/*
| Anmeldung der Verwaltung Sek (Entscheid U6): lokales Konto mit TOTP-Pflicht, nur mit EDUKSX_AUTH_LOCAL=true.
| Vor dem Echtbetrieb ersetzt durch OIDC mit Entra ID.
*/
if (config('eduksx.auth.local')) {
    Route::middleware('guest')->group(function (): void {
        Route::get('/anmelden', [LoginController::class, 'create'])->name('login');
        Route::post('/anmelden', [LoginController::class, 'store'])->name('login.store');
        Route::get('/anmelden/code', [TwoFactorController::class, 'challenge'])->name('login.code');
        Route::post('/anmelden/code', [TwoFactorController::class, 'verify'])->name('login.code.verify');
        Route::post('/anmelden/code/abbrechen', [TwoFactorController::class, 'cancel'])->name('login.code.cancel');
        Route::get('/anmelden/zwei-faktor', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('/anmelden/zwei-faktor', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    });
}

Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/anmelden/zwei-faktor/codes', [TwoFactorController::class, 'codes'])->name('two-factor.codes');

    /*
    | Verwaltung Übertritt (Stories B1, A1–A3). Rechte nach config/eduksx.php (access); geprüft wird das Recht.
    */
    Route::prefix('verwaltung')->name('verwaltung.')->group(function (): void {
        Route::redirect('/', '/verwaltung/runden');

        Route::get('/runden', [TransitionRoundController::class, 'index'])->middleware('can:transition_rounds.read')->name('runden.index');
        Route::post('/runden', [TransitionRoundController::class, 'store'])->middleware('can:transition_rounds.write')->name('runden.store');
        Route::get('/runden/{round}', [TransitionRoundController::class, 'show'])->middleware('can:transition_rounds.read')->name('runden.show');
        Route::put('/runden/{round}', [TransitionRoundController::class, 'update'])->middleware('can:transition_rounds.write')->name('runden.update');

        Route::middleware('can:imports.write')->group(function (): void {
            Route::get('/runden/{round}/import', [ImportController::class, 'create'])->name('import.create');
            Route::post('/runden/{round}/import', [ImportController::class, 'store'])->name('import.store');
            Route::get('/importe/{run}/zuordnung', [ImportController::class, 'mapping'])->name('import.mapping');
            Route::post('/importe/{run}/zuordnung', [ImportController::class, 'saveMapping'])->name('import.mapping.save');
            Route::get('/importe/{run}/vorschau', [ImportController::class, 'preview'])->name('import.preview');
            Route::get('/importe/{run}/fehler.csv', [ImportController::class, 'errors'])->name('import.errors');
            Route::post('/importe/{run}/uebernehmen', [ImportController::class, 'apply'])->name('import.apply');
            Route::post('/importe/{run}/verwerfen', [ImportController::class, 'discard'])->name('import.discard');
        });
    });
});
