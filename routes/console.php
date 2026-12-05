<?php

use Illuminate\Support\Facades\Schedule;

// Zwischenstand der Importe höchstens 24 Stunden (Datenschutz-Auflage 22); Zeitplan von eduksx/core siehe Core
Schedule::command('registry:import-aufraeumen')->hourly()->name('registry-import-staging-prune')->withoutOverlapping();
