<?php

use App\Http\Controllers\Verwaltung\ScheduleSubscriptionController;
use App\Http\Controllers\Webhooks\DeepsignWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Webhooks von Fremddiensten: ohne Sitzung, Cookies und CSRF (eingebunden in bootstrap/app.php ausserhalb der Gruppe
| «web»). Deepsign (#16, U23, Auflage 151): Token im Pfad, HMAC über den Rohtext; begrenzt.
*/
Route::post('/webhooks/deepsign/{token}', DeepsignWebhookController::class)
    ->where('token', '[A-Za-z0-9]{1,128}')
    ->middleware('throttle:60,1')
    ->name('webhooks.deepsign');

/*
| Kalenderabo des Terminplans (#667): Outlook und Apple Kalender holen ihn ohne Sitzung ab. Der Token im Pfad ist der Ausweis;
| nicht in der Demo, deren Daten je Besuch getrennt sind.
*/
Route::get('/kalender/{token}.ics', [ScheduleSubscriptionController::class, 'feed'])
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware(['no-demo', 'throttle:120,1,calendar-feed'])
    ->name('terminplan.kalender');
