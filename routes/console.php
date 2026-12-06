<?php

use Illuminate\Support\Facades\Schedule;

// Zwischenstand der Importe höchstens 24 Stunden (Datenschutz-Auflage 22); Zeitplan von eduksx/core siehe Core
Schedule::command('registry:import-aufraeumen')->hourly()->name('registry-import-staging-prune')->withoutOverlapping();

// Entschiedene Rollenanträge 1 Jahr nach Entscheid löschen (#43, Datenschutz-Register Nr. 98)
Schedule::command('registry:rollenantraege-aufraeumen')->dailyAt('03:17')->name('registry-role-requests-prune')->withoutOverlapping();

// Erinnerungen an Klassenlehrpersonen vor der Frist (#20, Story G2); Zeitpunkt je Einschulung
Schedule::command('registry:erinnerungen')->dailyAt('07:10')->name('registry-reminders')->withoutOverlapping();
