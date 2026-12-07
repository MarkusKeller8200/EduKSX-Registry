<?php

use Illuminate\Support\Facades\Schedule;

// Zwischenstand der Importe höchstens 24 Stunden (Datenschutz-Auflage 22); Zeitplan von eduksx/core siehe Core
Schedule::command('registry:import-aufraeumen')->hourly()->name('registry-import-staging-prune')->withoutOverlapping();

// Entschiedene Rollenanträge 1 Jahr nach Entscheid löschen (#43, Datenschutz-Register Nr. 98)
Schedule::command('registry:rollenantraege-aufraeumen')->dailyAt('03:17')->name('registry-role-requests-prune')->withoutOverlapping();

// Digitale Unterschrift (#16, U23): Abgleich als Absicherung zum Webhook; signierte PDFs nach Frist löschen (Auflage 154)
Schedule::command('registry:signaturen-abgleichen')->everyFifteenMinutes()->name('registry-signatures-sync')->withoutOverlapping();
Schedule::command('registry:signierte-dokumente-aufraeumen')->dailyAt('03:41')->name('registry-signed-documents-prune')->withoutOverlapping();

// Escola (#17): abgelaufene Anmeldungen bei Escola abmelden (Auflage 156); Protokoll nach Frist löschen (vorläufig)
Schedule::command('registry:escola-abmelden')->everyMinute()->name('registry-escola-logout')->withoutOverlapping();
Schedule::command('registry:escola-protokoll-aufraeumen')->dailyAt('03:53')->name('registry-escola-transfers-prune')->withoutOverlapping();
// Erinnerungen an Klassenlehrpersonen vor der Frist (#20, Story G2); Zeitpunkt je Einschulung
Schedule::command('registry:erinnerungen')->dailyAt('07:10')->name('registry-reminders')->withoutOverlapping();

// Ereignisse registry.* an connect (#82): Zustellung jede Minute, Outbox nach Frist löschen
Schedule::command('registry:ereignisse-zustellen')->everyMinute()->name('registry-outbox-deliver')->withoutOverlapping()->onOneServer();
Schedule::command('registry:ereignisse-aufraeumen')->dailyAt('04:07')->name('registry-outbox-prune')->withoutOverlapping();
