<?php

use Illuminate\Support\Facades\Route;

/*
| API des Moduls registry: nur /api/v1/… (API-Standard A1). Vertrag zuerst: neue Endpunkte erst in
| openapi/registry-v1.json beschreiben, dann hier anlegen (Modulvorlage, Schritt 5). Steckbrief
| (/.well-known/eduksx-module.json) und /health kommen aus eduksx/core.
*/

Route::prefix('v1')->group(function (): void {
    // Fachliche Endpunkte folgen mit den Issues Klasseneinteilung und Schullaufbahn.
});
