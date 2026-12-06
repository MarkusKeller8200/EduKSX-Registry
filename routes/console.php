<?php

use Illuminate\Support\Facades\Schedule;

// Zwischenstand der Importe höchstens 24 Stunden (Datenschutz-Auflage 22); Zeitplan von eduksx/core siehe Core
Schedule::command('registry:import-aufraeumen')->hourly()->name('registry-import-staging-prune')->withoutOverlapping();

// Entschiedene Rollenanträge 1 Jahr nach Entscheid löschen (#43, Datenschutz-Register Nr. 98)
Schedule::command('registry:rollenantraege-aufraeumen')->dailyAt('03:17')->name('registry-role-requests-prune')->withoutOverlapping();

// Digitale Unterschrift (#16, U23): Abgleich als Absicherung zum Webhook; signierte PDFs nach Frist löschen (Auflage 127)
Schedule::command('registry:signaturen-abgleichen')->everyFifteenMinutes()->name('registry-signatures-sync')->withoutOverlapping();
Schedule::command('registry:signierte-dokumente-aufraeumen')->dailyAt('03:41')->name('registry-signed-documents-prune')->withoutOverlapping();
