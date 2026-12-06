<?php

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
